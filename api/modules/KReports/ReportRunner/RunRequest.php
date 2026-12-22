<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportRunner;

use InvalidArgumentException;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\KReports\ReportFilter\FilterSet;

/**
 * applies the parameters of a viewer request to a run: paging, sorting, the conditions of the viewer, dynamic options, a saved filter, the parent record, the runtime filters and whether interaction keys are returned
 */
class RunRequest
{
    /**
     * applies the conditions of the request to the run and returns the parameters of its selection
     * @param ReportRunner $reportRunner
     * @param array $requestParams the query or body parameters of the request; start and limit are set to their defaults when missing
     * @param int $defaultLimit the row limit when the request gives none
     * @return array{start: int|string, limit: int|string, sortid?: string, sortseq?: string, sorts?: array<int, array{sortid: string, sortseq: string}>, parentbean?: SpiceBean, filterSet?: FilterSet, interactionKeys?: bool}
     * @throws BadRequestException when the runtime filters cannot be read or name a field or operator the report does not allow
     */
    public static function apply(ReportRunner $reportRunner, array &$requestParams, int $defaultLimit): array
    {
        $requestParams['start'] = $requestParams['start'] ?? null ?: 0;
        $requestParams['limit'] = $requestParams['limit'] ?? null ?: $defaultLimit;

        $reportParams = array_merge(['start' => $requestParams['start'], 'limit' => $requestParams['limit']], self::getSort($requestParams));

        if (!empty($requestParams['whereConditions'])) {
            $reportRunner->whereOverride = json_decode(html_entity_decode($requestParams['whereConditions'], ENT_QUOTES), true);
        }
        $reportRunner->whereOverride = array_merge(is_array($reportRunner->whereOverride) ? $reportRunner->whereOverride : [], self::getUrlConditions($reportRunner, $requestParams));

        if (!empty($requestParams['filter'])) {
            $db = DBManagerFactory::getInstance();
            $filter = $db->fetchByAssoc($db->query("SELECT selectedfilters FROM kreportsavedfilters WHERE id = " . $db->quoted($requestParams['filter'])));
            $reportRunner->whereOverride = json_decode(html_entity_decode($filter['selectedfilters']), true);
        }

        $parentBean = self::getParentBean($requestParams);
        if ($parentBean) $reportParams['parentbean'] = $parentBean;

        self::applyDynamicOptions($reportRunner, $requestParams);

        $filterSet = self::getFilterSet($reportRunner, $requestParams);
        if ($filterSet) $reportParams['filterSet'] = $filterSet;
        if (filter_var($requestParams['interactionkeys'] ?? false, FILTER_VALIDATE_BOOLEAN)) $reportParams['interactionKeys'] = true;

        return $reportParams;
    }

    /**
     * the runtime filters of the request, a list or its JSON; null when there are none
     * @param ReportRunner $reportRunner
     * @param array $requestParams
     * @return FilterSet|null
     * @throws BadRequestException when the filters cannot be read or name a field or operator the report does not allow
     */
    private static function getFilterSet(ReportRunner $reportRunner, array $requestParams): ?FilterSet
    {
        $filters = $requestParams['filters'] ?? [];
        if (is_string($filters)) $filters = $filters === '' ? [] : json_decode(html_entity_decode($filters, ENT_QUOTES), true);
        if (!is_array($filters)) {
            throw new BadRequestException('The filters must be a list of filters.');
        }
        if (empty($filters)) return null;

        try {
            $filterSet = FilterSet::fromArray(array_values($filters));
            $filterSet->resolve($reportRunner->report->getListFields());
        } catch (InvalidArgumentException $exception) {
            throw new BadRequestException($exception->getMessage());
        }
        return $filterSet;
    }

    /**
     * the sort of the request, either as sort and dir or as a JSON list of property and direction; the list replaces the configured sorts, an empty list sorts by nothing
     * @param array $requestParams
     * @return array{sortid?: string, sortseq?: string, sorts?: array<int, array{sortid: string, sortseq: string}>}
     */
    private static function getSort(array $requestParams): array
    {
        if (!isset($requestParams['sort'])) return [];

        if (isset($requestParams['dir'])) {
            $sort = ['sortid' => $requestParams['sort']];
            if ($requestParams['dir'] == 'asc' || $requestParams['dir'] == 'desc') $sort['sortseq'] = $requestParams['dir'];
            return $sort;
        }

        $sortParams = json_decode(html_entity_decode($requestParams['sort']), true);
        if (!is_array($sortParams)) return [];

        $sorts = [];
        foreach ($sortParams as $sortParam) {
            if (!is_array($sortParam) || !is_scalar($sortParam['property'] ?? null) || !is_string($sortParam['direction'] ?? null)) continue;
            $sorts[] = ['sortid' => (string)$sortParam['property'], 'sortseq' => $sortParam['direction']];
        }
        return ['sorts' => $sorts];
    }

    /**
     * the where conditions of the report changed by the dynamic options of the url, each matched by field id or reference
     * @param ReportRunner $reportRunner
     * @param array $requestParams
     * @return array[]
     */
    private static function getUrlConditions(ReportRunner $reportRunner, array $requestParams): array
    {
        if (empty($requestParams['dynamicoptionsfromurl'])) return [];

        $dynamicOptions = json_decode(html_entity_decode(base64_decode($requestParams['dynamicoptionsfromurl'])), true) ?: [];
        $conditions = [];
        foreach ($reportRunner->report->getWhereConditions() as $condition) {
            foreach ($dynamicOptions as $dynamicOption) {
                if ((empty($dynamicOption['fieldid']) || $dynamicOption['fieldid'] != $condition['fieldid']) &&
                    (empty($dynamicOption['reference']) || $dynamicOption['reference'] != $condition['reference'])) {
                    continue;
                }
                $condition['operator'] = $dynamicOption['operator'];
                foreach (['value', 'valuekey', 'valueto', 'valuetokey'] as $key) {
                    if (isset($dynamicOption[$key])) $condition[$key] = $dynamicOption[$key];
                }
                $conditions[] = $condition;
            }
        }
        return $conditions;
    }

    /**
     * the record the report is shown for, when the request names one that exists
     * @param array $requestParams
     * @return SpiceBean|null
     */
    private static function getParentBean(array $requestParams): ?SpiceBean
    {
        if (!isset($requestParams['parentbeanId']) || !isset($requestParams['parentbeanModule'])) return null;

        $parentBean = BeanFactory::getBean($requestParams['parentbeanModule'], $requestParams['parentbeanId']);
        return $parentBean && $parentBean->id ? $parentBean : null;
    }

    /**
     * replaces the conditions of the run by the dynamic options the drilldown sends on its first load, matched by field id or reference
     * @param ReportRunner $reportRunner
     * @param array $requestParams
     * @return void
     */
    private static function applyDynamicOptions(ReportRunner $reportRunner, array $requestParams): void
    {
        if (empty($requestParams['dynamicoptions']) || !empty($requestParams['blockDynamicoptions'])) return;

        $dynamicOptions = json_decode(html_entity_decode($requestParams['dynamicoptions']), true) ?: [];
        if (empty($reportRunner->whereOverride)) {
            $reportRunner->whereOverride = $dynamicOptions;
            return;
        }

        foreach ($reportRunner->whereOverride as $index => $whereOverride) {
            foreach ($dynamicOptions as $dynamicOption) {
                if ($dynamicOption['fieldid'] == $whereOverride['fieldid'] || (isset($whereOverride['reference']) && $dynamicOption['reference'] == $whereOverride['reference'])) {
                    $reportRunner->whereOverride[$index] = $dynamicOption;
                }
            }
        }
    }
}
