<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportRunner;

use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\KReports\ReportFilter\FilterSet;
use SpiceCRM\modules\KReports\ReportFilter\InteractionKeys;
use SpiceCRM\modules\KReports\ReportFormatter\FieldTypeResolver;
use SpiceCRM\modules\KReports\KReport;
use SpiceCRM\modules\KReports\ReportQueryBuilder\ReportQueryBuilder;

/**
 * one run of a report: builds its query, reads its raw rows and holds the state of the run; the report bean holds the definition; formatting is the job of the frontend, or of ResultFormatter for an output without frontend
 */
class ReportRunner
{
    /**
     * the where conditions that replace the stored ones for this run, e.g. the values a user entered in the viewer
     */
    public ?array $whereOverride = null;

    /**
     * the query builder of the last built query
     */
    public ?ReportQueryBuilder $queryBuilder = null;

    /**
     * the field map of the last built query by field id
     */
    public ?array $fieldNameMap = null;

    /**
     * the totals of the fields whose value relates to the total, read with the last run
     */
    public array|false|string $totalResult = '';

    /**
     * the formulas compiled by the last run
     */
    private ?ReportFormulas $formulas = null;

    /**
     * decides renderer and alignment of the fields of this run
     */
    private ?FieldTypeResolver $fieldTypes = null;

    /**
     * prepares a run of the report, whose definition the bean holds
     * @param KReport $report
     */
    public function __construct(public readonly KReport $report)
    {
    }

    /**
     * the renderer and alignment decisions for the fields of this run
     * @return FieldTypeResolver
     */
    public function fieldTypes(): FieldTypeResolver
    {
        return $this->fieldTypes ??= new FieldTypeResolver($this);
    }

    /**
     * builds the SQL of the report for this run
     * @param bool|string $evalSQLFunctions whether the sql functions of the columns are applied
     * @param array|string $additionalFilter values per fieldid the rows must have, e.g. of a tree node
     * @param array $additionalGroupBy fieldids grouped by in addition
     * @param array $parameters the parameters of the run, e.g. the parent bean or exclusiveGrouping
     * @return string
     * @throws \Exception when a date interval condition cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function buildSql($evalSQLFunctions = true, $additionalFilter = '', $additionalGroupBy = [], array $parameters = []): string
    {
        $paramsArray = [];
        $reportOptions = $this->report->getReportOptions();

        if (isset($reportOptions ['authCheck']))
            $paramsArray ['authChecklevel'] = $reportOptions ['authCheck'];
        if (isset($reportOptions ['showDeleted']))
            $paramsArray ['showDeleted'] = $reportOptions ['showDeleted'];

        // pass along the context of the report query for additional filtering of selection criteria
        if (isset($parameters ['context']))
            $paramsArray ['context'] = $parameters ['context'];
        if (isset($parameters ['parentbean']))
            $paramsArray ['parentbean'] = $parameters ['parentbean'];

        if (isset($parameters ['sortseq']))
            $paramsArray ['sortseq'] = $parameters ['sortseq'];
        if (isset($parameters ['sortid']))
            $paramsArray ['sortid'] = $parameters ['sortid'];
        if (isset($parameters ['sorts']))
            $paramsArray ['sorts'] = $parameters ['sorts'];

        if (isset($parameters ['exclusiveGrouping']))
            $paramsArray ['exclusiveGrouping'] = $parameters ['exclusiveGrouping'];

        if (isset($parameters['start']) && isset($parameters['limit'])) {
            $paramsArray['start'] = $parameters['start'] ?: 0;
            $paramsArray['limit'] = $parameters['limit'] ?: 0;
        }

        $this->queryBuilder = new ReportQueryBuilder($this->report->report_module, [
            'whereOverride' => $this->whereOverride,
            'unionModules' => $this->report->union_modules,
            'evalSQLFunctions' => $evalSQLFunctions,
            'listFields' => $this->report->getListFields(),
            'unionListFields' => $this->report->getUnionListFields(),
            'whereFields' => $this->report->getWhereConditions(),
            'additionalFilter' => $additionalFilter,
            'whereGroupFields' => $this->report->getWhereGroups(),
            'additionalGroupBy' => $additionalGroupBy,
            'filterSet' => ($parameters['filterSet'] ?? null) instanceof FilterSet ? $parameters['filterSet'] : null,
        ], $paramsArray);
        $sqlString = $this->queryBuilder->buildQueryStrings();
        $this->fieldNameMap = $this->queryBuilder->fieldNameMap;

        return $sqlString;
    }

    /**
     * the type of a report field, building the query first when it was not built yet
     * @param string $fieldID
     * @return string|null
     * @throws \Exception when a date interval condition cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function getFieldTypeById($fieldID): ?string
    {
        if ($this->fieldNameMap == null)
            $this->buildSql('', true, '');
        return $this->fieldNameMap[$fieldID]['type'] ?? null;
    }

    /**
     * the module of a report field, building the query first when it was not built yet
     * @param string $fieldID
     * @return string|null
     * @throws \Exception when a date interval condition cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function getFieldModuleById($fieldID): ?string
    {
        if ($this->fieldNameMap == null)
            $this->buildSql('', true, '');
        return $this->fieldNameMap[$fieldID]['module'] ?? null;
    }

    /**
     * the field name of a report field, building the query first when it was not built yet
     * @param string $fieldID
     * @return string|null
     * @throws \Exception when a date interval condition cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function getFieldNameById($fieldID): ?string
    {
        if ($this->fieldNameMap == null)
            $this->buildSql('', true, '');
        return $this->fieldNameMap[$fieldID]['fieldname'] ?? null;
    }

    /**
     * the translated options of an enum field, merged over all union modules, or an empty string when it has none
     * @param string $fieldId
     * @return array|string
     */
    public function getEnumValues($fieldId): array|string
    {
        // fix 2010-10-25 .. enums not found for charts
        // fix 2011-03-07 ... in a union scenario we might have different enums and need to merge them
        $retArray = [];
        foreach ($this->queryBuilder->queryArray as $unionkQuery) {
            $fieldDef = $unionkQuery['kQuery']->fieldNameMap[$fieldId]['fields_name_map_entry'] ?? [];
            # date fields such as Opportunities.date_closed can have options too
            if (empty($fieldDef['options']) || !preg_match('/enum/i', $fieldDef['type'])) continue;

            $retArray = array_replace($retArray, SpiceLanguageManager::getDomainValidationValues($fieldDef['options']));
        }

        if (count($retArray) > 0)
            return $retArray;
        else
            return '';
    }

    /**
     * the module and id column of every field that links to its record, per union module
     * @param array $fieldArray the fields by field id
     * @return array<string, array<string, array{module: string, idfield: string}>>
     */
    public function buildLinkArray($fieldArray): array
    {
        $linkArray = [];

        foreach ($fieldArray as $fieldId => $fieldName) {
            if (isset($this->fieldNameMap [$fieldId]) && $this->fieldNameMap [$fieldId] ['islink']) {
                $linkFieldArray = [];

                foreach ($this->queryBuilder->queryArray as $unionid => $unionQuery) {
                    $linkFieldArray[$unionid] = [
                        'module' => $unionQuery['kQuery']->fieldNameMap[$fieldId]['module'],
                        // 2013-08-21 BUG #491 .. check if custom field and trake root path alias
                        'idfield' => ($unionQuery['kQuery']->fieldNameMap[$fieldId]['fields_name_map_entry']['source'] == 'custom_fields' ? $unionQuery['kQuery']->fieldNameMap[$fieldId]['pathalias'] : $unionQuery['kQuery']->fieldNameMap[$fieldId]['tablealias']) . 'id'
                    ];
                }

                $linkArray[$fieldId] = $linkFieldArray;
            }
        }
        return $linkArray;
    }

    /**
     * runs the query of the report on the database, or on the clone database when one is configured, and returns its raw rows; the selection limit of the report caps the rows
     * @param array $parameters start, limit, additionalFilter, additionalGroupBy, interactionDimensions and the parameters of buildSql
     * @return array<int, array<string, mixed>>
     * @throws DatabaseException when the database refuses the query of the report
     * @throws \Exception when a date interval condition cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function getRows(array $parameters = []): array
    {
        # the empty periods are added to all rows, so the page is cut after they are filled in
        if ($this->hasEmptyPeriodFill()) {
            $start = (int)($parameters['start'] ?? 0);
            $limit = (int)($parameters['limit'] ?? 0);
            unset($parameters['start'], $parameters['limit']);
            $rows = $this->fillEmptyPeriods($this->queryRows($parameters));
            return $limit > 0 ? array_slice($rows, $start, $limit) : $rows;
        }
        return $this->queryRows($parameters);
    }

    /**
     * runs the query of the report and returns its raw rows, see getRows
     * @param array $parameters
     * @return array<int, array<string, mixed>>
     * @throws DatabaseException when the database refuses the query of the report
     * @throws \Exception when a date interval condition cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    private function queryRows(array $parameters): array
    {
        $db = $this->getDatabase();
        $additionalFilter = $parameters['additionalFilter'] ?? '';
        $additionalGroupBy = $parameters['additionalGroupBy'] ?? [];

        $selectionLimit = $this->getSelectionLimit($db, $parameters);
        if ($selectionLimit !== null) {
            if (!empty($parameters['limit']) && $parameters['limit'] < $selectionLimit) $selectionLimit = $parameters['limit'];
            $parameters['start'] = ($parameters['start'] ?? null) ?: 0;
            $parameters['limit'] = $selectionLimit;
        }
        # no paging without a limit, a LIMIT 0,0 would return nothing
        if (empty($parameters['limit'])) unset($parameters['start'], $parameters['limit']);

        # the report is trusted when it runs; a statement the database refuses, e.g. custom SQL on a missing table, ends the run, the database error is logged but not returned since it holds the SQL
        $queryResults = $db->query($this->buildSql(true, $additionalFilter, $additionalGroupBy, $parameters), false, "The query of report {$this->report->id} failed");
        if (!$queryResults) {
            throw new DatabaseException('The query of the report could not be run.');
        }

        # the totals the values relative to the totals are calculated from
        if ($this->queryBuilder->totalSelectString != '') {
            $this->totalResult = $db->fetchByAssoc($db->query($this->queryBuilder->totalSelectString));
        }

        $this->formulas = new ReportFormulas($this->report, (string)$this->report->id);

        # the running sums of the cumulated fields
        $cumulatedArray = [];

        $rows = [];
        while ($row = $db->fetchByAssoc($queryResults)) {
            $this->processFormulas($row);
            # the key holds the values as read, before they are related to the totals
            if (!empty($parameters['interactionDimensions'])) $row['interactionkey'] = InteractionKeys::getKey($parameters['interactionDimensions'], $row);
            if ($this->totalResult != '') $row = $this->calculateValuesOfTotal($row, $cumulatedArray);
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * the number of rows the query of the report returns, capped by the selection limit of the report; a string when the count query of the report delivers it
     * @param array $parameters additionalFilter, additionalGroupBy and the parameters of buildSql; start and limit are ignored
     * @return int|string
     * @throws \Exception when a date interval condition cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function getRowCount(array $parameters = []): int|string
    {
        unset($parameters['start'], $parameters['limit']);
        if ($this->hasEmptyPeriodFill()) return count($this->getRows($parameters));

        $db = $this->getDatabase();
        $query = $this->buildSql(false, $parameters['additionalFilter'] ?? '', $parameters['additionalGroupBy'] ?? [], $parameters);

        $selectionLimit = $this->getSelectionLimit($db, $parameters);
        if ($this->queryBuilder->countSelectString != '') {
            $countQuery = $this->queryBuilder->countSelectString;
            $result = $db->fetchByAssoc($selectionLimit === null ? $db->query($countQuery) : $db->limitQuery($countQuery, 0, $selectionLimit));
            return $result['totalCount'];
        }
        return $db->getRowCount($selectionLimit === null ? $db->query($query) : $db->limitQuery($query, 0, $selectionLimit));
    }

    /**
     * whether a column of the report groups by a prebuilt custom function and fills the periods without data
     * @return bool
     */
    private function hasEmptyPeriodFill(): bool
    {
        foreach ($this->report->getListFields() as $listField) {
            if (!empty($listField['customfunction']) && ($listField['fillemptyperiods'] ?? '') === 'yes' && ($listField['groupby'] ?? '') === 'yes') return true;
        }
        return false;
    }

    /**
     * the rows with a row for every period without data added, see EmptyPeriodFiller
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     * @throws \Exception when a DateInterval for a month, quarter or year operator cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    private function fillEmptyPeriods(array $rows): array
    {
        $filler = new EmptyPeriodFiller($this->queryBuilder->queryArray['root']['kQuery']);
        $fillField = $filler->getFillField();
        return $fillField === null ? $rows : $filler->fill($rows, $fillField);
    }

    /**
     * the database the report runs on: the clone database when one is configured, the database of the system otherwise
     * @return DBManager
     */
    private function getDatabase(): DBManager
    {
        $cloneConfig = SpiceConfig::getInstance()->config['k_dbconfig_clone'] ?? null;
        if (empty($cloneConfig)) {
            $db = DBManagerFactory::getInstance();
        } else {
            $db = new $cloneConfig['db_manager']();
            $db->connect($cloneConfig);
        }
        $db->relaxGroupByMode();
        return $db;
    }

    /**
     * the number of rows the selection limit of the report allows, null without one; a percentage (e.g. 10p) is taken of all rows of the query
     * @param DBManager $db
     * @param array $parameters the parameters of the run, to count all rows for a percentage
     * @return int|null
     * @throws \Exception when a date interval condition cannot be built
     */
    private function getSelectionLimit(DBManager $db, array $parameters): ?int
    {
        $selectionLimit = trim((string)$this->report->selectionlimit);
        if ($selectionLimit == '') return null;
        if (strpos($selectionLimit, 'p') === false) return (int)trim(str_replace('r', '', $selectionLimit));

        unset($parameters['start'], $parameters['limit']);
        $query = $this->buildSql(false, $parameters['additionalFilter'] ?? '', $parameters['additionalGroupBy'] ?? [], $parameters);
        return (int)round($db->getRowCount($db->query($query)) / 100 * (float)trim(str_replace('p', '', $selectionLimit)));
    }

    /**
     * calculates the list fields whose value type relates them to the total: the share in percent (P), the difference (D) or the cumulated value (C); a percentage switches the field type to float
     * @param array $fieldArray the row by field id
     * @param array $cumulatedArray the cumulated values so far by field id, updated for the next row
     * @return array
     */
    private function calculateValuesOfTotal(array $fieldArray, array &$cumulatedArray): array
    {
        // set the returnarray
        $returnArray = $fieldArray;

        // this is ugly .. whould bring this to the front
        foreach ($this->queryBuilder->queryArray ['root'] ['kQuery']->listArray as $thisFieldData) {
            if ($thisFieldData ['valuetype'] != '' && $thisFieldData ['valuetype'] != '-' && isset($this->totalResult[$thisFieldData['fieldid'] . '_total']) && $this->totalResult[$thisFieldData['fieldid'] . '_total'] > 0) {
                $valuetypeArray = explode('OF', $thisFieldData ['valuetype']);
                switch ($valuetypeArray [0]) {
                    case 'P' :
                        // calculate the value
                        $returnArray [$thisFieldData['fieldid']] = round((float)$returnArray [$thisFieldData['fieldid']] / (float)$this->totalResult[$thisFieldData['fieldid'] . '_total'] * 100, 2);

                        // set the format to float so we interpret this as number
                        $this->fieldNameMap [$thisFieldData['fieldid']] ['type'] = 'float';
                        $this->fieldNameMap [$thisFieldData['fieldid']] ['format_suffix'] = '%';
                        break;
                    case 'D' :
                        // calculate the value
                        $returnArray[$thisFieldData ['fieldid']] = round((float)$returnArray[$thisFieldData['fieldid']] - (float)$this->totalResult[$thisFieldData['fieldid'] . '_total'], 2);
                        break;
                    case 'C':
                        if (!empty($cumulatedArray[$thisFieldData ['fieldid']])) {
                            $returnArray[$thisFieldData['fieldid']] += $cumulatedArray[$thisFieldData['fieldid']];
                            $cumulatedArray[$thisFieldData['fieldid']] += $fieldArray[$thisFieldData['fieldid']];
                        } else
                            $cumulatedArray[$thisFieldData['fieldid']] = $fieldArray[$thisFieldData['fieldid']];
                        break;
                }
            }
        }

        return $returnArray;
    }

    /**
     * calculates the formulas of the report for one row, e.g. the totals row, with the formulas compiled by the last run
     * @param array $row the row values by report field id, the formula cells are written into it
     * @return void
     */
    public function processFormulas(array &$row): void
    {
        $this->formulas?->apply($row);
    }
}
