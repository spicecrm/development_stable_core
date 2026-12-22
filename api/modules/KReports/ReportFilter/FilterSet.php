<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFilter;

use InvalidArgumentException;
use SpiceCRM\modules\KReports\KReportConfiguration;

/**
 * the runtime filters of one report run, in the fixed order of their sources, resolved into where conditions on the list fields of the report
 */
class FilterSet
{
    /**
     * the sources of filters in the order they are applied
     */
    public const SOURCES = ['definition', 'override', 'saved', 'interaction', 'context'];

    /**
     * the filters of the set
     * @var FilterCondition[]
     */
    private array $conditions = [];

    /**
     * a set of the filters of a request body, all from the given source
     * @param array<int, array{path?: string, fieldid?: string, operator: string, value?: mixed, valueto?: mixed, optional?: bool}> $filters
     * @param string $source
     * @return FilterSet
     * @throws InvalidArgumentException when a filter has no operator or names no field, or the source is unknown
     */
    public static function fromArray(array $filters, string $source = 'interaction'): FilterSet
    {
        $filterSet = new FilterSet();
        foreach ($filters as $filter) {
            if (!is_array($filter) || empty($filter['operator']) || (empty($filter['path']) && empty($filter['fieldid']))) {
                throw new InvalidArgumentException('A filter needs an operator and a field path or field id.');
            }
            $filterSet->add(new FilterCondition($source, $filter));
        }
        return $filterSet;
    }

    /**
     * adds a filter
     * @param FilterCondition $condition
     * @return void
     * @throws InvalidArgumentException when the source of the filter is unknown
     */
    public function add(FilterCondition $condition): void
    {
        if (!in_array($condition->source, self::SOURCES, true)) {
            throw new InvalidArgumentException("Unknown filter source {$condition->source}.");
        }
        $this->conditions[] = $condition;
    }

    /**
     * the filters as where conditions on the list fields of a report, ordered by their source; a filter names its field by path first, by field id otherwise; an optional filter on a field the report does not list is left out
     * @param array $listFields the list fields of the report
     * @return array<int, array{fieldid: string, path: string, operator: string, value: mixed, valuekey: mixed, valueto: mixed, valuetokey: mixed}>
     * @throws InvalidArgumentException when a filter that is not optional names a field the report does not list, or a filter uses an operator that is not allowed
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function resolve(array $listFields): array
    {
        $conditions = array_filter($this->conditions, fn(FilterCondition $condition): bool => !$condition->optional || $this->findListField($condition, $listFields) !== null);
        usort($conditions, fn(FilterCondition $a, FilterCondition $b): int => array_search($a->source, self::SOURCES, true) <=> array_search($b->source, self::SOURCES, true));

        return array_map(fn(FilterCondition $condition): array => $this->resolveCondition($condition, $listFields), $conditions);
    }

    /**
     * one filter as a where condition on its list field
     * @param FilterCondition $condition
     * @param array $listFields
     * @return array{fieldid: string, path: string, operator: string, value: mixed, valuekey: mixed, valueto: mixed, valuetokey: mixed}
     * @throws InvalidArgumentException when the report does not list the field or the operator is not maintained in syskreportwhereoperators
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    private function resolveCondition(FilterCondition $condition, array $listFields): array
    {
        # an operator is allowed when it is maintained in syskreportwhereoperators with a handler class
        if (!KReportConfiguration::getWhereOperator($condition->operator)) {
            throw new InvalidArgumentException("The operator {$condition->operator} is not allowed in a filter.");
        }

        $listField = $this->findListField($condition, $listFields);
        if (!$listField) {
            throw new InvalidArgumentException('A filter names a field the report does not list: ' . ($condition->path ?? $condition->fieldid));
        }

        # the values are raw database values, so they are handed over as keys, which skip the conversion from the user format
        return [
            'fieldid' => (string)$listField['fieldid'], 'path' => (string)$listField['path'], 'operator' => $condition->operator,
            'value' => $condition->value, 'valuekey' => $condition->value, 'valueto' => $condition->valueto, 'valuetokey' => $condition->valueto,
        ];
    }

    /**
     * the list field a filter names, by path first and by field id otherwise; fields without a path, e.g. fixed values, cannot be filtered
     * @param FilterCondition $condition
     * @param array $listFields
     * @return array|null
     */
    private function findListField(FilterCondition $condition, array $listFields): ?array
    {
        foreach ($listFields as $listField) {
            if (!empty($condition->path) && ($listField['path'] ?? null) === $condition->path) return $listField;
        }
        foreach ($listFields as $listField) {
            if (empty($condition->path) && !empty($condition->fieldid) && !empty($listField['path']) && (string)($listField['fieldid'] ?? '') === $condition->fieldid) return $listField;
        }
        return null;
    }
}
