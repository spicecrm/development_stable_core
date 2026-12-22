<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\modules\KReports\KReportConfiguration;
use SpiceCRM\modules\KReports\ReportFormula\CustomFunction\PrebuiltFunctionExpression;
use SpiceCRM\modules\KReports\ReportQueryBuilder\Operators\WhereOperatorContext;

/**
 * builds the WHERE and HAVING clauses of a report query from its where groups, conditions and additional filters
 */
class WhereBuilder
{
    /**
     * the query this builder works on
     */
    private ReportQuery $query;

    /**
     * keeps the query to build
     * @param ReportQuery $query
     */
    public function __construct(ReportQuery $query)
    {
        $this->query = $query;
    }

    /**
     * builds the where clause of the conditions, the additional filter and the deleted check, and the having clause of filters on calculated fields
     * @return void
     * @throws \Exception when a DateInterval for a month, quarter or year operator cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function build(): void
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
$db = DBManagerFactory::getInstance();

        /*
         * Block to build the Where Clause
         */
        # see if we need to ovveride
        # initialize
        $arrayWhereGroupsIndexed = [];
        foreach ($this->query->whereGroupsArray as $whereGroupIndex => $thisWhereGroup) {
            $thisWhereString = '';
            # reset the Where fields and loop over all fields to see if any is in our group
            reset($this->query->whereArray);
            foreach ($this->query->whereArray as $thisWhere) {
                #2012-11-24 cater for a potential empty where string
                $tempWhereString = '';
                # check if this is for the current group
                # 2011--01-24 add ignore filter
                if (($thisWhere['groupid'] == $thisWhereGroup['groupid'] || $thisWhere['groupid'] == $thisWhereGroup['id']) && $thisWhere['operator'] != 'ignore') {

                    # process the Field and link with the joinalias
                    $fieldName = substr($thisWhere['path'], strrpos($thisWhere['path'], "::") + 2, strlen($thisWhere['path']));
                    $pathName = substr($thisWhere['path'], 0, strrpos($thisWhere['path'], "::"));
                    $fieldArray = explode(':', $fieldName);

                    if ($thisWhere['jointype'] != 'notexisting') {
                        if (!empty($thisWhere['fixedvalue']))
                            $tempWhereString = $this->buildCondition(['operator' => $thisWhere['operator'], 'fieldname' => $fieldArray[1], 'fieldid' => DBManagerFactory::getInstance()->quoted($thisWhere['fixedvalue']), 'path' => $pathName, 'value' => $thisWhere['value'], 'valuekey' => $thisWhere['valuekey'], 'valueto' => $thisWhere['valueto'], 'valuetokey' => $thisWhere['valuetokey'], 'jointype' => $thisWhere['jointype']]);
                        elseif (!empty($pathName))
                            $tempWhereString = $this->buildCondition(['operator' => $thisWhere['operator'], 'fieldname' => $fieldArray[1], 'fieldid' => $thisWhere['fieldid'], 'path' => $pathName, 'value' => $thisWhere['value'], 'valuekey' => $thisWhere['valuekey'], 'valueto' => $thisWhere['valueto'], 'valuetokey' => $thisWhere['valuetokey'], 'jointype' => $thisWhere['jointype'], 'customSql' => $this->getConditionCustomSql($thisWhere, $fieldArray[1])]);
                    } else {
                        # we have a not esists clause
                        $tempWhereString .= 'not exists(';

                        # get the last enrty and the one before and the relevant arrays
                        $rightPath = substr($pathName, strrpos($pathName, "::") + 2, strlen($pathName));
                        $leftPath = substr($pathName, 0, strrpos($pathName, "::"));

                        # explode into the relevant arrays
                        $rightArray = explode(':', $rightPath);
                        $leftArray = explode(':', $leftPath);

                        # set aliases for left and right .. will be processed properly anyway in the build of the link
                        # ... funny enough so
                        $join_params = array(
                            'right_join_table_alias' => $this->query->joinSegments[$leftPath]['alias'],
                            'left_join_table_alias' => $this->query->joinSegments[$leftPath]['alias'],
                            'join_table_link_alias' => ReportQuery::randomAlias(),
                            'join_table_alias' => $this->query->joinSegments[$pathName]['alias']
                        );

                        $tempWhereString .= $this->query->joinSegments[$leftPath]['object']->{$rightArray[2]}->getWhereExistsStatement($join_params); //$rightArray[2]

                        $tempWhereString .= 'AND ' . $this->buildCondition(['operator' => $thisWhere['operator'], 'fieldname' => $fieldArray[1], 'fieldid' => $thisWhere['fieldid'], 'path' => $pathName, 'value' => $thisWhere['value'], 'valuekey' => $thisWhere['valuekey'], 'valueto' => $thisWhere['valueto'], 'valuetokey' => $thisWhere['valuetokey']]);

                        # close the select clause
                        $tempWhereString .= ')';
                    }

                    #2012-11-24 moved to cehck if the where string returned something at all
                    if ($tempWhereString != '') {
                        if ($thisWhereString != '')
                            $thisWhereString .= ' ' . $thisWhereGroup['type'] . ' (';
                        else
                            $thisWhereString .= '(';

                        $thisWhereString .= $tempWhereString;

                        # close this condition
                        $thisWhereString .= ')';
                    }
                }
            }
            $thisWhereGroup['whereClause'] = $thisWhereString;

            # write into an array with the id as index in the array (will need that tobuild the hierarchy
            $arrayWhereGroupsIndexed[$thisWhereGroup['group'] ?: $thisWhereGroup['groupid']] = $thisWhereGroup;
        }

        # 2013-01-16 check if we have a where string already from the auth check
        # 2013-02-22 moved into the adding of the where clause ...
        #if ($this->query->whereString != '')
        #    $this->query->whereString .= ' AND ';
        # process now topDown
        if (isset($arrayWhereGroupsIndexed['root'])) {
            $levelWhere = $this->buildWhereClauseForLevel($arrayWhereGroupsIndexed['root'], $arrayWhereGroupsIndexed);
            if ($levelWhere != '') {
                if ($this->query->whereString != '')
                    $this->query->whereString .= ' AND ';
                $this->query->whereString .= $levelWhere;
            }
        }
        # 2010-07-18 additonal Filter mainly for the treeview
        if (is_array($this->query->whereAddtionalFilter)) {
            foreach ($this->query->whereAddtionalFilter as $filterFieldId => $filterFieldValue) {
                #special treatment for fied values where we do not have a path
                if ($this->query->getFieldNameByFieldId($filterFieldId) == '') {
                    # the field id becomes a column alias in the HAVING clause, so it must be one of the report's own fields
                    if (!in_array((string)$filterFieldId, array_map('strval', array_column($this->query->listArray, 'fieldid')), true)) continue;
                    ($this->query->havingString == '') ? $this->query->havingString = 'HAVING ' : $this->query->havingString .= ' AND ';
                    $this->query->havingString .= $filterFieldId . " = " . DBManagerFactory::getInstance()->quoted(is_array($filterFieldValue) ? reset($filterFieldValue) : $filterFieldValue);
                } else {
                    $whereOperatorWhere = $this->buildCondition(['operator' => 'equals', 'fieldname' => $this->query->getFieldNameByFieldId($filterFieldId), 'fieldid' => $filterFieldId, 'path' => $this->query->getFieldPathByFieldId($filterFieldId), 'value' => $filterFieldValue, 'valuekey' => '', 'valueto' => '', 'valuetokey' => '']);
                    if ($whereOperatorWhere != '') {
                        if ($this->query->whereString != '')
                            $this->query->whereString .= ' AND ';
                        $this->query->whereString .= $whereOperatorWhere;
                    }
                }
            }
        }

        $this->addAdHocConditions();

        # bugfix 2010-06-14 exclude deleted items
        # add feature fcheck if we shod show deleted records
        if (!$this->query->showDeleted) {
            if ($this->query->whereString != '')
                $this->query->whereString = 'WHERE ' . $this->query->rootGuid . '.deleted = \'0\' AND ' . $this->query->whereString;
            else
                $this->query->whereString = 'WHERE ' . $this->query->rootGuid . '.deleted = \'0\'';
        } else {
            if ($this->query->whereString != '')
                $this->query->whereString = 'WHERE ' . $this->query->whereString;
            else
                $this->query->whereString = '';
        }

        # bugfix 2010-08-19, respect ACL access for owner required
        # check for Role based access on root module
        # 2013-02-22 ... added anyway for each segment ... no need to add here again ...
    }

    /**
     * the base64 encoded SQL that replaces the field of the condition: its own custom SQL, else the SQL of its prebuilt custom function with {t} left for the table alias; null for none
     * @param array $condition
     * @param string $field
     * @return string|null
     */
    private function getConditionCustomSql(array $condition, string $field): ?string
    {
        if (!empty($condition['customSqlQuery'])) return $condition['customSqlQuery'];
        $function = KReportConfiguration::getCustomFunctions()[(string)($condition['customfunction'] ?? '')] ?? null;
        if ($function === null) return null;
        return base64_encode(PrebuiltFunctionExpression::build($function, '{t}', $field, (string)($condition['customfunctionparameter'] ?? '')));
    }

    /**
     * adds the runtime filters of the query to the where clause, each with AND
     * @return void
     * @throws \Exception when a DateInterval for a month, quarter or year operator cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    private function addAdHocConditions(): void
    {
        foreach ($this->query->adHocConditions as $condition) {
            $fieldPart = substr($condition['path'], strrpos($condition['path'], '::') + 2);
            $adHocWhere = $this->buildCondition(array_merge($condition, [
                'fieldname' => explode(':', $fieldPart)[1] ?? '',
                'path' => substr($condition['path'], 0, strrpos($condition['path'], '::')),
            ]));
            if ($adHocWhere == '') continue;

            if ($this->query->whereString != '') $this->query->whereString .= ' AND ';
            $this->query->whereString .= '(' . $adHocWhere . ')';
        }
    }

    /**
     * the clause of a where group and all groups below it
     * @param array $thisLevel the where group
     * @param array $completeArray all where groups by id
     * @return string
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    private function buildWhereClauseForLevel(array $thisLevel, array $completeArray = []): string
    {
        $whereClause = '';

        #find Children
        foreach ($completeArray as $currentEntry) {
            if ($currentEntry['parent'] == $thisLevel['id']) {
                $thisLevel['children'][$currentEntry['id']] = $currentEntry;
            }
        }

        if (isset($thisLevel['children']) && is_array($thisLevel['children']))
            $whereClauseChildren = $this->buildWhereClauseForChildren($thisLevel['children'], $thisLevel['type'], $completeArray);
        else
            $whereClauseChildren = '';

        # build the combined Whereclause
        if (isset($thisLevel['whereClause']) && $thisLevel['whereClause'] != '') {
            $whereClause = $thisLevel['whereClause'];
        }

        # add the Children Where Clauses if there is any
        if ($whereClauseChildren != '') {
            if ($whereClause != '')
                $whereClause .= ' ' . $thisLevel['type'] . ' ' . $whereClauseChildren;
            else
                $whereClause = $whereClauseChildren;
        }

        if ($whereClause != '')
            $whereClause = '(' . $whereClause . ')';

        return $whereClause;
    }

    /**
     * the clauses of the child groups of a where group, combined with its operator
     * @param array $thisChildren
     * @param string $thisOperator AND or OR
     * @param array $completeArray all where groups by id
     * @return string
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    private function buildWhereClauseForChildren(array $thisChildren, string $thisOperator, array $completeArray): string
    {
        $whereClause = '';
        foreach ($thisChildren as $thisChild) {
            # recursively build the clause for this level and if we have
            # children we get called again ... loop top down ...
            $childWhereClause = $this->buildWhereClauseForLevel($thisChild, $completeArray);

            # check if there is something to add
            if ($childWhereClause != '') {
                if ($whereClause != '')
                    $whereClause .= ' ' . $thisOperator . ' ' . $childWhereClause;
                else
                    $whereClause = $childWhereClause;
            }
        }

        # check if we have a where Clause at all and if encapsulate
        return $whereClause;
    }

    /**
     * the SQL condition of one where condition, escaping or casting every value; empty for an operator nobody builds
     * @param array{operator: mixed, fieldname: string|null, fieldid: string|null, path: string|null, value: mixed, valuekey: mixed, valueto: mixed, valuetokey?: mixed, jointype?: string|null, customSql?: string|null} $condition
     * @return string
     * @throws \Exception when a DateInterval for a month, quarter or year operator cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function buildCondition(array $condition): string
    {
        ['operator' => $operator, 'fieldname' => $fieldname, 'fieldid' => $fieldid, 'path' => $path, 'value' => $value, 'valuekey' => $valuekey, 'valueto' => $valueto] = $condition;
        $valuetokey = $condition['valuetokey'] ?? '';
        $jointype = $condition['jointype'] ?? '';
        $customSql = $condition['customSql'] ?? '';

        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        # initialize
        $thisWhereString = '';

        # add ignore Operator 2011-01-24
        # in this case we simply jump back out returning an empty string.
        if ($operator == 'ignore' || !is_string($operator))
            return '';

        #change if valuekey is set
        #ticket 0000914 bug fix 2018-04-18 maretval: value might be 0, check on value type!
        if (isset($valuekey) && ( (is_string($valuekey) && $valuekey !== '' && $valuekey != 'undefined') || is_numeric($valuekey)))
            $value = $valuekey;
        if (isset($valuetokey) && ( (is_string($valuetokey) && $valuetokey !== '' && $valuetokey != 'undefined') || is_numeric($valuetokey)))
            $valueto = $valuetokey;

        # replace the current _user_id if that one is set
        # bugfix 2010-09-28 since id was asisgned and not user name ..  no properly evaluates active user
        if (is_string($value) && $value == 'current_user_id') { //ticket 0000914 bug fix 2018-04-18 maretval: check on string!
            $value = $current_user->user_name;
        }
        if (is_array($value) && $value[0] == 'current_user_id') {
            $value = $current_user->user_name;
        }

        # 2011-07-15 manage Date & DateTime Fields
        if (
            $operator != 'ndaysago' &&
            $operator != 'lessthanndays' &&
            $operator != 'lastndays' &&
            $operator != 'lastnfdays' &&
            $operator != 'lastnweeks' &&
            $operator != 'notlastnweeks' &&
            $operator != 'lastnfweeks' &&
            $operator != 'nextndays' &&
            $operator != 'nextnweeks' &&
            $operator != 'notnextnweeks' &&
            $operator != 'betwndays' &&
            ($operator != 'lastnddays' && !is_numeric($value)) &&
            ($operator != 'nextnddays' && !is_numeric($value)) &&
            ($operator != 'betwnddays' && !is_numeric($value))
        ) {
            if ($this->query->fieldNameMap[$fieldid]['type'] == 'date') {
                if ($valuekey != '')
                    $value = str_replace('T', ' ', $valuekey);
                else
                    $value = TimeDate::getInstance()->to_db_date(str_replace('T', ' ' ,$value), false);

                if ($valuetokey != '')
                    $valueto = str_replace('T', ' ' ,$valuetokey);
                else
                    $valueto = TimeDate::getInstance()->to_db_date(str_replace('T', ' ' ,$valueto), false);
            }
            if ($this->query->fieldNameMap[$fieldid]['type'] == 'datetime' || $this->query->fieldNameMap[$fieldid]['type'] == 'datetimecombo') {
                #2011-07-17 .. db formated dtae stroed in key field
                if ($valuekey != '')
                    $value = str_replace('T', ' ', $valuekey);
                else {
                    # legacy handling ... try to interpret date
                    $timeArray = explode(' ', str_replace('T', ' ', $value));
                    $value = TimeDate::getInstance()->to_db_date($timeArray[0], false) . ' ' . $timeArray[1];
                }

                if ($valueto != '' || $valuetokey != '') {
                    if ($valuetokey != '')
                        $valueto = str_replace('T', ' ' ,$valuetokey);
                    else {
                        # legacy handling ... try to interpret date
                        $timeArray = explode(' ', str_replace('T', ' ', $valueto));
                        $valueto = TimeDate::getInstance()->to_db_date($timeArray[0], false) . ' ' . $timeArray[1];
                    }
                }
            }
        }

        # values can come from the request (whereOverride, dynamic options, saved filters): numbers are cast, everything
        # else is escaped once here; the raw values are kept for the grouping lookups and the varchar between increment
        $rawValue = $value;
        $rawValueto = $valueto;
        $numericOperators = ['lastndays', 'lessthanndays', 'ndaysago', 'lastnfdays', 'lastnweeks', 'notlastnweeks', 'lastnfweeks', 'nextndays', 'nextnweeks', 'notnextnweeks', 'betwndays'];
        $intervalOperators = ['lastnmonthDaily', 'lastnfmonth', 'nthdayofmonth', 'nextnmonth', 'nextnmonthDaily', 'lastnfquarter', 'nextnfquarter', 'lastnyear', 'lastnyearDaily', 'nextnyear', 'nextnyearDaily'];
        if (in_array($operator, $numericOperators)) {
            $value = is_numeric($value) ? $value + 0 : 0;
            $valueto = is_numeric($valueto) ? $valueto + 0 : 0;
        } elseif (in_array($operator, $intervalOperators)) {
            $value = max(0, (int)(is_numeric($value) ? $value : 0));
        } elseif (in_array($operator, ['lastnddays', 'nextnddays', 'betwnddays']) && is_numeric($value)) {
            $value = $value + 0;
            $valueto = is_numeric($valueto) ? $valueto + 0 : 0;
        } else {
            $value = $this->query->escapeWhereValue($value);
            $valueto = $this->query->escapeWhereValue($valueto);
        }

        # 2012-11-24 special handling for kreporttype fields that have a select eval set
        if (($this->query->joinSegments[$path]['object']->field_defs[$fieldname]['type'] == 'kreporter') && is_array($this->query->joinSegments[$path]['object']->field_defs[$fieldname]['eval'])) {
            #2013-01-22 added {tc}replacement with custom join
            $selString = str_replace(['{t}', '{tc}', '{p1}', '{p2}'], [$this->query->joinSegments[$path]['alias'], $this->query->joinSegments[$path]['customjoin'], is_array($value) ? implode(',', $value) : $value, is_array($valueto) ? implode(',', $valueto) : $valueto], (string)$this->query->joinSegments[$path]['object']->field_defs[$fieldname]['eval']['selection'][$operator]);
            return $selString;
        }

        switch ($operator) {
            case 'autocomplete':
                $thisWhereString .= $this->query->joinSegments[$path]['alias'] . '.id';
                break;
            default:
                $thisWhereString .= $this->query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql);
                break;
        }
        # the operator classes of core, more and custom declare the operators they build; for an unknown operator there is no condition
        $whereOperator = KReportConfiguration::getWhereOperator($operator);
        if (!$whereOperator) return '';

        $thisWhereString .= $whereOperator->buildCondition(new WhereOperatorContext($this->query, ['operator' => $operator, 'fieldname' => $fieldname, 'fieldid' => $fieldid, 'path' => $path, 'value' => $value, 'valueto' => $valueto, 'rawValue' => $rawValue, 'rawValueto' => $rawValueto, 'customSql' => $customSql]));

        #2011-07-20 handle jointype
        if ($jointype == 'optional' && $operator != 'isnull') {
            $thisWhereString = '( ' . $thisWhereString . ' ) OR ' . $this->query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' IS NULL';
        }

        return $thisWhereString;
    }
}
