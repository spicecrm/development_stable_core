<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\modules\KReports\ReportFilter\FilterSet;

/**
 * builds the SQL statement of a report: resolves its where conditions, builds the query of the root module and of every union and combines them with paging, count and total statements
 */
class ReportQueryBuilder
{
    /**
     * the module of the report
     */
    public ?string $root_module = null;

    /**
     * the unions of the report as JSON, empty when it has none
     */
    public ?string $union_modules = null;

    /**
     * the list fields of the report
     */
    public ?array $listArray = null;

    /**
     * the where conditions of the report, resolved before the queries are built
     */
    public ?array $whereArray = null;

    /**
     * additional filters by field id, e.g. the node of a tree
     */
    public array|string|null $whereAddtionalFilter = null;

    /**
     * the where groups of the report
     */
    public ?array $whereGroupsArray = null;

    /**
     * additional fields to group by
     */
    public array|string|null $additionalGroupBy = null;

    /**
     * whether the SQL functions of the list fields are applied
     */
    public bool $evalSQLFunctions = true;

    /**
     * where conditions of the request replacing those of the report by field id
     */
    public ?array $whereOverrideArray = null;

    /**
     * the list fields of the unions
     */
    public ?array $unionListArray = null;

    /**
     * the fields of the root query by field id
     */
    public ?array $fieldNameMap = null;

    /**
     * the SELECT part of a report without unions
     */
    public ?string $selectString = null;

    /**
     * the statement counting the records of the report
     */
    public ?string $countSelectString = null;

    /**
     * the statement of the totals of the list fields with a value type
     */
    public ?string $totalSelectString = null;

    /**
     * the statement of the summary functions of the list fields
     */
    public ?string $summarySelectString = null;

    /**
     * the FROM part of a report without unions
     */
    public ?string $fromString = null;

    /**
     * the WHERE part of a report without unions
     */
    public ?string $whereString = null;

    /**
     * the GROUP BY part of a report without unions
     */
    public ?string $groupbyString = null;

    /**
     * the HAVING part of a report without unions
     */
    public ?string $havingString = null;

    /**
     * the ORDER BY part of a report without unions
     */
    public ?string $orderbyString = null;

    /**
     * the contexts of the request, which keep the conditions of a context
     */
    public array $queryContext = [];

    /**
     * the parameters of the request: ACL level, deleted records, sort, paging, parent bean, context
     */
    public ?array $addParams = null;

    /**
     * the query of the root and of every union by union id, with its where conditions and groups
     */
    public ?array $queryArray = null;

    /**
     * whether the conditions come from dynamic options, which keeps unresolved references
     */
    public bool $dynamicoptions = false;

    /**
     * the runtime filters of the run, applied to the root query
     */
    public ?FilterSet $filterSet = null;

    /**
     * keeps the report definition, the request overrides and the parameters of the request
     * @param string|null $rootModule
     * @param array{whereOverride?: array|null, unionModules?: string|null, evalSQLFunctions?: bool, listFields?: array|null, unionListFields?: array|null, whereFields?: array|null, additionalFilter?: array|string|null, whereGroupFields?: array|null, additionalGroupBy?: array|string|null, dynamicoptions?: bool, filterSet?: FilterSet|null} $definition
     * @param array $addParams authChecklevel, showDeleted, sortid, sortseq, exclusiveGrouping, start, limit, context, parentbean
     */
    public function __construct(?string $rootModule, array $definition, array $addParams = [])
    {
        $this->root_module = $rootModule;
        $unionModules = $definition['unionModules'] ?? '';
        $this->union_modules = $unionModules == '{}' ? '' : $unionModules;
        $this->listArray = $definition['listFields'] ?? [];
        $this->unionListArray = $definition['unionListFields'] ?? [];
        $this->whereArray = $definition['whereFields'] ?? [];
        $this->whereAddtionalFilter = $definition['additionalFilter'] ?? '';
        $this->whereGroupsArray = $definition['whereGroupFields'] ?? [];
        $this->additionalGroupBy = $definition['additionalGroupBy'] ?? [];
        $this->evalSQLFunctions = $definition['evalSQLFunctions'] ?? true;
        $this->dynamicoptions = $definition['dynamicoptions'] ?? false;
        $this->filterSet = $definition['filterSet'] ?? null;

        $this->addParams = $addParams;
        # start and limit come from the request and end up in LIMIT/TOP/ROWNUM clauses
        foreach (['start', 'limit'] as $pagingParam) {
            if (isset($this->addParams[$pagingParam])) $this->addParams[$pagingParam] = (int)$this->addParams[$pagingParam];
        }

        if (isset($this->addParams['context']) && $this->addParams['context'] != '') {
            $this->queryContext = $this->contextToArray($this->addParams['context']);
        }

        if (!empty($definition['whereOverride'])) $this->whereOverrideArray = $definition['whereOverride'];
    }

    /**
     * the contexts of a comma separated list
     * @param string $contextString
     * @return string[]
     */
    public function contextToArray(string $contextString): array
    {
        $inputString = preg_replace('/ /', '', $contextString);
        $contextArray = explode(',', $inputString);
        return $contextArray;
    }

    /**
     * the root query of the report, with the runtime filters of the run
     * @param array|null $whereArray
     * @param array|null $whereGroupsArray
     * @return ReportQuery
     * @throws \InvalidArgumentException when a filter names a field the report does not list or uses an operator that is not allowed
     */
    public function createRootQuery(?array $whereArray, ?array $whereGroupsArray): ReportQuery
    {
        $query = $this->createQuery($this->root_module, $this->listArray, $whereArray, $whereGroupsArray);
        if ($this->filterSet) $query->adHocConditions = $this->filterSet->resolve($this->listArray ?? []);

        return $query;
    }

    /**
     * a query of the report for one module
     * @param string|null $module
     * @param array|null $listArray
     * @param array|null $whereArray
     * @param array|null $whereGroupsArray
     * @return ReportQuery
     */
    public function createQuery(?string $module, ?array $listArray, ?array $whereArray, ?array $whereGroupsArray): ReportQuery
    {
        return new ReportQuery($module, [
            'evalSQLFunctions' => $this->evalSQLFunctions,
            'listFields' => $listArray,
            'whereFields' => $whereArray,
            'additionalFilter' => $this->whereAddtionalFilter,
            'whereGroupFields' => $whereGroupsArray,
            'additionalGroupBy' => $this->additionalGroupBy,
        ], $this->addParams ?? []);
    }

    /**
     * builds the statement of the report, over its unions when it has any, and its count and total statements
     * @return string
     * @throws \InvalidArgumentException when a runtime filter is not allowed
     * @throws \Exception when a DateInterval for a month, quarter or year operator cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function buildQueryStrings(): string
    {
        # manage special handling of where conditions
        (new WhereConditionResolver($this))->resolve();

        $buildUnion = false;
        $unionArrayNew = json_decode(html_entity_decode($this->union_modules, ENT_QUOTES, 'UTF-8'), true);
        if(is_array($unionArrayNew) && !empty($unionArrayNew[0])){
            $buildUnion = true;
        }
        if ($buildUnion) return (new UnionBuilder($this))->build($unionArrayNew);

        return $this->buildSingleQuery();
    }

    /**
     * builds the statement of a report without unions
     * @return string
     * @throws \InvalidArgumentException when a runtime filter is not allowed
     * @throws \Exception when a DateInterval for a month, quarter or year operator cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    private function buildSingleQuery(): string
    {
        # handle root module
        # filter the array to only have root
        $i = 0;
        while ($i < count($this->whereArray)) {
            if ($this->whereArray[$i]['unionid'] == 'root')
                $this->queryArray['root']['whereArray'][] = $this->whereArray[$i];
            $i++;
        }

        $i = 0;
        while ($i < count($this->whereGroupsArray)) {
            if ($this->whereGroupsArray[$i]['unionid'] == 'root')
                $this->queryArray['root']['whereGroupsArray'][] = $this->whereGroupsArray[$i];
            $i++;
        }

        $this->queryArray['root']['kQuery'] = $this->createRootQuery($this->queryArray['root']['whereArray'], $this->queryArray['root']['whereGroupsArray']);
        #temp see if this works

        $this->queryArray['root']['kQuery']->buildQueryStrings();
        $this->fieldNameMap = $this->queryArray['root']['kQuery']->fieldNameMap;

        $this->selectString = $this->queryArray['root']['kQuery']->selectString;
        $this->fromString = $this->queryArray['root']['kQuery']->fromString;
        $this->whereString = $this->queryArray['root']['kQuery']->whereString;
        $this->groupbyString = $this->queryArray['root']['kQuery']->groupbyString;
        $this->havingString = $this->queryArray['root']['kQuery']->havingString;
        $this->orderbyString = $this->queryArray['root']['kQuery']->orderbyString;

        $this->buildTotalSelectString($this->selectString . ' ' . $this->fromString . ' ' . $this->whereString . ' ' . $this->groupbyString . ' ' . $this->havingString);

        if ($this->queryArray['root']['kQuery']->countSelectString != '') {
            switch (DBManagerFactory::getInstance()->dbType) {
                case 'oci8':
                    $this->countSelectString = 'SELECT COUNT(*) as "totalCount" from (' . $this->queryArray['root']['kQuery']->countSelectString . ' ' . $this->fromString . ' ' . $this->whereString . ' ' . $this->groupbyString . ')';
                    break;case 'oci8':
                case 'mssql':
                    $this->countSelectString = 'SELECT COUNT(*) as "totalCount" from (' . $this->queryArray['root']['kQuery']->countSelectString . ' ' . $this->fromString . ' ' . $this->whereString . ' ' . $this->groupbyString . ') as origCountSQL';
                    break;
                default:
                    $this->countSelectString = 'SELECT COUNT(spicerecordid) as totalCount from (' . $this->queryArray['root']['kQuery']->countSelectString . ' ' . $this->fromString . ' ' . $this->whereString . ' ' . $this->groupbyString . ') as origCountSQL';
                    # quickfix Stueber
                    $this->countSelectString = '';
                    break;
            }
        }
        # changes for MSSQL Support see if we need to limit the query
        if (isset($this->addParams['start']) && isset($this->addParams['limit'])) {
            switch (DBManagerFactory::getInstance()->dbType) {
                case 'mssql':
                    $limitSelect = preg_replace('/SELECT/', 'SELECT row_number() OVER(' . $this->orderbyString . ') AS row_number, ', $this->selectString);
                    return 'SELECT TOP(' . $this->addParams['limit'] . ') * FROM (' . $limitSelect . ' ' . $this->fromString . ' ' . $this->whereString . ' ' . $this->groupbyString . ') AS topSelect WHERE row_number > ' . $this->addParams['start'];
                    break;
                case 'oci8':
                    return "SELECT * FROM (
				SELECT  sorted_tmp.*, ROWNUM AS rnum FROM (" . $this->selectString . ' ' . $this->fromString . ' ' . $this->whereString . ' ' . $this->groupbyString . ' ' . $this->havingString . ' ' . $this->orderbyString . ") sorted_tmp 
				WHERE ROWNUM <= " . ($this->addParams['start'] + $this->addParams['limit'] - 1) . ") 
				WHERE rnum >= " . $this->addParams['start'];

                    break;
                case 'pgsql':
                    return $this->selectString . ' ' . $this->fromString . ' ' . $this->whereString . ' ' . $this->groupbyString . ' ' . $this->havingString . ' ' . $this->orderbyString . ' LIMIT ' . $this->addParams['limit'] . ' OFFSET ' . $this->addParams['start'];
                case 'mysql':
                    return $this->selectString . ' ' . $this->fromString . ' ' . $this->whereString . ' ' . $this->groupbyString . ' ' . $this->havingString . ' ' . $this->orderbyString . ' LIMIT ' . $this->addParams['start'] . ',' . $this->addParams['limit'];
                    break;
            }
        } else
            return $this->selectString . ' ' . $this->fromString . ' ' . $this->whereString . ' ' . $this->groupbyString . ' ' . $this->havingString . ' ' . $this->orderbyString;
    }

    /**
     * the where conditions marked for the PDF export, with their translated operator and their value
     * @return array<int, array{name: string, operator: string, value: string}>
     */
    public function getWhereArray(): array
    {
        $returnArray = [];

        $modStrings = LanguageManager::loadDatabaseLanguage('en_us');

        foreach ($this->whereArray as $thisWhereCondition) {
            # 2011-06-05 do not pass over conditions with Operator ignore
            if ($thisWhereCondition['exportpdf'] == 'yes' && $thisWhereCondition['operator'] != 'ignore') {
                #build the string we shoot
                $valueString = '';
                #determine value string
                if ($thisWhereCondition['value'] != '' && $thisWhereCondition['value'] != '---') {
                    if ($thisWhereCondition['valueto'] != '' && $thisWhereCondition['valueto'] != '---')
                        $valueString = $thisWhereCondition['value'] . ' - ' . $thisWhereCondition['valueto'];
                    else
                        $valueString = $thisWhereCondition['value'];
                }

                # add to the array
                $returnArray[] = [
                    'name' => $thisWhereCondition['name'],
                    'operator' => $modStrings['LBL_OP_' . strtoupper($thisWhereCondition['operator'])]['default'],
                    'value' => $valueString
                ];
            }
        }

        return $returnArray;
    }

    /**
     * builds the total and summary statements over the given statement
     * @param string $fullQuery
     * @param string $valueBase
     * @return void
     */
    public function buildTotalSelectString(string $fullQuery, string $valueBase = 'valuetype'): void
    {

        #2014-06-27 support for Oracle
        $fromArray = [];
        $toArray = [];

        $this->totalSelectString = '';
        $this->summarySelectString = '';
        foreach ($this->listArray as $thisListEntry) {
            if ($valueBase == 'valuetype') {
                if (isset($thisListEntry['valuetype']) && $thisListEntry['valuetype'] != '' && $thisListEntry['valuetype'] != '-') {
                    $funcArray = explode('OF', $thisListEntry['valuetype']);
                    if ($this->totalSelectString == '')
                        $this->totalSelectString = 'SELECT ';
                    else
                        $this->totalSelectString .= ', ';

                    #2014-06-27 support for Oracle with " instead of '
                    $this->totalSelectString .= ' ' . $funcArray[1] . '(' . $thisListEntry['fieldid'] . ")  as \"" . $thisListEntry['fieldid'] . "_total\"";

                    #2014-06-27 support for Oracle
                    $fromArray[] = $thisListEntry['fieldid'];
                    $toArray[] = strtoupper($thisListEntry['fieldid']);
                }

                if (isset($thisListEntry['summaryfunction']) && $thisListEntry['summaryfunction'] != '' && $thisListEntry['summaryfunction'] != '-') {

                    if ($this->summarySelectString == '')
                        $this->summarySelectString = 'SELECT ';
                    else
                        $this->summarySelectString .= ', ';
                    #2014-06-27 support for Oracle with " instead of '
                    $this->summarySelectString .= ' ' . $thisListEntry['summaryfunction'] . '(' . $thisListEntry['fieldid'] . ")  as \"" . $thisListEntry['fieldid'] . "\"";

                    #2014-06-27 support for Oracle
                    $fromArray[] = $thisListEntry['fieldid'];
                    $toArray[] = strtoupper($thisListEntry['fieldid']);
                }
            }
        }

        # check if we have any fgield we found
        if ($this->totalSelectString != '') {
            $this->totalSelectString .= ' FROM (' . $fullQuery . ') fullSelect';
        }

        if ($this->summarySelectString != '') {
            $this->summarySelectString .= ' FROM (' . $fullQuery . ') fullSelect';
        }

        #2014-06-27 support for Oracle
        if (DBManagerFactory::getInstance()->dbType == 'oci8') {
            $this->summarySelectString = str_replace($fromArray, $toArray, $this->summarySelectString);
        }
    }
}
