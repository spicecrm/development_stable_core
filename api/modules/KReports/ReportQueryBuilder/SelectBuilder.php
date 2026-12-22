<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * builds the SELECT clause of a report query, the count select and the select over a union
 */
class SelectBuilder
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
     * builds the select, count select and union select strings and the field array of the query
     * @param array|string $unionJoinSegments the join segments of all queries of a union, empty for a single query
     * @return void
     */
    public function build(array|string $unionJoinSegments = ''): void
    {
$db = DBManagerFactory::getInstance();
        /*
         * Block to build the selct clause with all fields selected
         */
        # reset the Fiels Array
        $this->query->fieldArray = [];

        #handle additional currency field in union (at least one of unioned modules uses a currency field)
        #this creates an additional field dor select and crashes union query
        $atLeast1CurrencyInSelect = false;

        # build select
        # 2016-11-23 added count select stzring into the swicth for mssql and oci8
        if ($this->query->isGrouped && !SpiceConfig::getInstance()->config['KReports']['olderMySqlVersion'] /* && (\SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory::getInstance()->dbType == 'mssql' || \SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory::getInstance()->dbType == 'oci8')*/) {
            $this->query->selectString = 'SELECT MIN(' . $this->query->rootGuid . '.id) as spicerecordid';
            $this->query->countSelectString = 'SELECT MIN(' . $this->query->rootGuid . '.id) as spicerecordid';
        }
        else {
            $this->query->selectString = 'SELECT ' . $this->query->rootGuid . '.id as spicerecordid';
            $this->query->countSelectString = 'SELECT ' . $this->query->rootGuid . '.id as spicerecordid';
        }

        # kept lower case and unquoted so an enclosing query can reference it on every backend:
        # postgres, oracle and mssql fold an unquoted identifier, mysql cannot reference a quoted one
        $this->query->unionSelectString = 'SELECT ' . $this->unionColumnReference('spicerecordid');

        $this->query->fieldArray['spicerecordid'] = 'spicerecordid';

        # add rootmodule for this record
        $this->query->selectString .= ", '" . $this->query->root_module . "' as spicerecordmodule ";
        $this->query->unionSelectString .= ', ' . $this->unionColumnReference('spicerecordmodule');

        $this->query->fieldArray['spicerecordmodule'] = 'spicerecordmodule';

        # see if we are in a union statement then we select the unionid as well
        if ($this->query->unionId != '') {
            $this->query->selectString .= ', \'' . $this->query->unionId . '\' as "unionid"';
            $this->query->unionSelectString .= ', ' . $this->unionColumnReference('unionid');

            $this->query->fieldArray['unionid'] = 'unionid';

            #check if one of the fields is currency. In that case add '-99' to select on line
            foreach($this->query->listArray as $idx => $fielddef)
                if($fielddef['type'] == 'currency' || $fielddef['overridetype'] == 'currency')
                    $atLeast1CurrencyInSelect = true;
        }

        # select the ids for the various linked tables
        # check if we have joins for a union passed in ...
        if ($unionJoinSegments != '' && is_array($unionJoinSegments)) {
            $this->query->unionJoinSegments = $unionJoinSegments;

            foreach ($unionJoinSegments as $thisAlias => $thisJoinIdData) {
                if ($thisJoinIdData['unionid'] == $this->query->unionId) {
                    # this is for this join ... so we select the id
                    if ($this->query->isGrouped && !SpiceConfig::getInstance()->config['KReports']['olderMySqlVersion'] /*&& (\SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory::getInstance()->dbType == 'mssql' || \SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory::getInstance()->dbType == 'oci8')*/)
                        $this->query->selectString .= ', MIN(' . $thisAlias . '.id) as ' . $thisAlias . 'id';
                    else
                    $this->query->selectString .= ', ' . $thisAlias . '.id as "' . $thisAlias . 'id"';

                    $this->query->selectString .= ', \'' . $thisJoinIdData['path'] . '\' as "' . $thisAlias . 'path"';
                } else {
                    # this is for another join ... so we select an empty field
                    $this->query->selectString .= ', \'\' as "' . $thisAlias . 'id"';
                    $this->query->selectString .= ', \'\'  as "' . $thisAlias . 'path"';
                }

                $this->query->unionSelectString .= ', ' . $this->unionColumnReference($thisAlias . 'id');
                $this->query->unionSelectString .= ', ' . $this->unionColumnReference($thisAlias . 'path');

                $this->query->fieldArray[$thisAlias . 'id'] = $thisAlias . 'id';
                $this->query->fieldArray[$thisAlias . 'path'] = $thisAlias . 'path';
            }
        } else {
            # standard processing ... we simply loop through the joinsegments
            foreach ($this->query->joinSegments as $joinpath => $joinsegment) {
                # postgres enforces full GROUP BY like mssql and oci8, so the id has to be aggregated too
                if ($this->query->isGrouped && $this->enforcesFullGroupBy())
                    $this->query->selectString .= ', MIN(' . $joinsegment['alias'] . '.id) as ' . $joinsegment['alias'] . 'id';
                else
                    $this->query->selectString .= ', ' . $joinsegment['alias'] . '.id as "' . $joinsegment['alias'] . 'id"';
                $this->query->selectString .= ', \'' . $joinpath . '\' as "' . $joinsegment['alias'] . 'path"';
                $this->query->unionSelectString .= ', ' . $joinsegment['alias'] . 'id';
                $this->query->unionSelectString .= ', ' . $joinsegment['alias'] . 'path';

                $this->query->fieldArray[$joinsegment['alias'] . 'id'] = $joinsegment['alias'] . 'id';
                $this->query->fieldArray[$joinsegment['alias'] . 'path'] = $joinsegment['alias'] . 'path';
            }
        }

        if (is_array($this->query->listArray)) {
            foreach ($this->query->listArray as $thisListEntry) {
                $fieldName = substr($thisListEntry['path'], strrpos($thisListEntry['path'], "::") + 2, strlen($thisListEntry['path']));
                $pathName = substr($thisListEntry['path'], 0, strrpos($thisListEntry['path'], "::"));

                $fieldArray = explode(':', $fieldName);

                if ($thisListEntry['path'] == '' || (isset($thisListEntry['fixedvalue']) && $thisListEntry['fixedvalue'] != '')) {
                    $this->query->selectString .= ", '" . $thisListEntry['fixedvalue'] . "' as \"" . $thisListEntry['fieldid'] . "\"";

                    # required handling foir sql function also needed for
                    if ($thisListEntry['sqlfunction'] != '-' && $this->query->evalSQLFunctions && ($this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['type'] != 'kreporter' || ($this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['type'] == 'kreporter' && $this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['evalSQLFunction'] == 'X'))) {
                        if ($thisListEntry['sqlfunction'] == 'GROUP_CONCAT') {
                            $this->query->unionSelectString .= ', ' . $this->buildGroupConcat($thisListEntry['fieldid']);
                        } //2013-03-01 Sort function for Group Concat
                        elseif ($thisListEntry['sqlfunction'] == 'GROUP_CONASC') {
                            $this->query->unionSelectString .= ', ' . $this->buildGroupConcat($thisListEntry['fieldid'], 'ASC');
                        } elseif ($thisListEntry['sqlfunction'] == 'GROUP_CONDSC') {
                            $this->query->unionSelectString .= ', ' . $this->buildGroupConcat($thisListEntry['fieldid'], 'DESC');
                        }
                        else {
                            #2011-05-31 if function is count - sum in union
                            #2013-04-22 also for Count Distinct ... Bug #469
                            $this->query->unionSelectString .= ', ' . ($thisListEntry['sqlfunction'] == 'COUNT' || $thisListEntry['sqlfunction'] == 'COUNT_DISTINCT' ? 'SUM' : $thisListEntry['sqlfunction']) . '(' . $thisListEntry['fieldid'] . ')';
                        }
                        $this->query->unionSelectString .= ' as "' . $thisListEntry['fieldid'] . '"';
                    } else
                        $this->query->unionSelectString .= ', ' . (($thisListEntry['groupby'] ?? 'no') == 'no'
                            ? $this->unionColumnReference($thisListEntry['fieldid'])
                            : $thisListEntry['fieldid']);

                    # add this to the fieldName Map in case we link a fixed
                    $this->query->fieldNameMap[$thisListEntry['fieldid']] = array(
                        'fieldname' => '',
                        'path' => '',
                        'islink' => ($thisListEntry['link'] == 'yes') ? true : false,
                        'sqlFunction' => '',
                        'tablealias' => $this->query->rootGuid,
                        'fields_name_map_entry' => '',
                        'type' => /* 'fixedvalue' */
                            (isset($this->query->joinSegments[$pathName]) ?  $this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['kreporttype'] ?: $this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['type'] : 'fixedvalue'),
                        #BEGIN ticket 0000926 maretval: pass overridetype needed later on for proper sorting
                        'overridetype' => $thisListEntry['overridetype'],
                        #END
                        'module' => $this->query->root_module,
                        'fields_name_map_entry' => (isset($this->query->joinSegments[$pathName]) ? $this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]] : array()));
                } else {
                    if ($thisListEntry['sqlfunction'] != '-' && $this->query->evalSQLFunctions && ($this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['type'] != 'kreporter' || ($this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['type'] == 'kreporter' && (array_key_exists('evalSQLFunction', $this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]) && $this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['evalSQLFunction'] == 'X')))) {
                        if ($thisListEntry['sqlfunction'] == 'GROUP_CONCAT') {
                            $this->query->selectString .= ', ' . $this->buildGroupConcat($this->query->getFieldExpression($pathName, $fieldArray[1], $thisListEntry['fieldid'], ($thisListEntry['link'] == 'yes') ? true : false, $thisListEntry['sqlfunction']));
                            $this->query->unionSelectString .= ', ' . $this->buildGroupConcat($thisListEntry['fieldid']);
                        } //2013-03-01 Sort function for Group Concat
                        elseif ($thisListEntry['sqlfunction'] == 'GROUP_CONASC') {
                            $this->query->selectString .= ', ' . $this->buildGroupConcat($this->query->getFieldExpression($pathName, $fieldArray[1], $thisListEntry['fieldid'], ($thisListEntry['link'] == 'yes') ? true : false, $thisListEntry['sqlfunction']), 'ASC');
                            $this->query->unionSelectString .= ', ' . $this->buildGroupConcat($thisListEntry['fieldid'], 'ASC');
                        } elseif ($thisListEntry['sqlfunction'] == 'GROUP_CONDSC') {
                            $this->query->selectString .= ', ' . $this->buildGroupConcat($this->query->getFieldExpression($pathName, $fieldArray[1], $thisListEntry['fieldid'], ($thisListEntry['link'] == 'yes') ? true : false, $thisListEntry['sqlfunction']), 'ASC');
                            $this->query->unionSelectString .= ', ' . $this->buildGroupConcat($thisListEntry['fieldid'], 'DESC');
                        } // 2012-10-11 add count distinct
                        elseif ($thisListEntry['sqlfunction'] == 'COUNT_DISTINCT') {
                            $this->query->selectString .= ', COUNT(DISTINCT ' . $this->query->getFieldExpression($pathName, $fieldArray[1], $thisListEntry['fieldid'], ($thisListEntry['link'] == 'yes') ? true : false, $thisListEntry['sqlfunction']) . ')';
                            $this->query->unionSelectString .= ', SUM(' . $thisListEntry['fieldid'] . ')';
                        } else {
                            $this->query->selectString .= ', ' . $thisListEntry['sqlfunction'] . '(' . $this->query->getFieldExpression($pathName, $fieldArray[1], $thisListEntry['fieldid'], ($thisListEntry['link'] == 'yes') ? true : false, $thisListEntry['sqlfunction']) . ')';
                            # 2011-05-31 if function is count - sum in union
                            $this->query->unionSelectString .= ', ' . ($thisListEntry['sqlfunction'] == 'COUNT' ? 'SUM' : $thisListEntry['sqlfunction']) . '(' . $thisListEntry['fieldid'] . ')';
                        }
                    } else {
                        # count queries are built with evalSQLFunctions off, so check_groupby() never assigns
                        # an aggregate here, which a strict GROUP BY backend rejects
                        $fieldExpression = $this->query->getFieldExpression($pathName, $fieldArray[1], $thisListEntry['fieldid'], ($thisListEntry['link'] == 'yes') ? true : false);
                        if (($thisListEntry['groupby'] ?? 'no') == 'no') {
                            $fieldExpression = $this->aggregateWhenGrouped($fieldExpression);
                        }
                        $this->query->selectString .= ', ' . $fieldExpression;
                        $this->query->unionSelectString .= ', ' . (($thisListEntry['groupby'] ?? 'no') == 'no'
                            ? $this->aggregateWhenGrouped($thisListEntry['fieldid'])
                            : $thisListEntry['fieldid']);
                    }

                    if (isset($thisListEntry['fieldid']) && $thisListEntry['fieldid'] != '') {
                        $this->query->selectString .= " as \"" . $thisListEntry['fieldid'] . "\"";
                        $this->query->unionSelectString .= " as \"" . $thisListEntry['fieldid'] . "\"";
                    }

                    #2011-03-05 moved to the query array so we can also handle unions
                }

                $this->query->fieldArray[$thisListEntry['fieldid']] = $thisListEntry['fieldid'];

                # 2010-12-18 handle currencies if value is set in vardefs
                # 2011-03-28 handle curencies in any case
                # 2012-11-04 also check the rootfieldNameMap
                # 2017-06-20 handle currencies in union if value is set in vardefs: see $atLeast1CurrencyInSelect
                if (isset($this->query->joinSegments[$pathName]) && ($this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['type'] == 'currency' || (isset($this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['kreporttype']) && $this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['kreporttype'] == 'currency')) || $this->query->rootfieldNameMap[$thisListEntry['fieldid']]['type'] == 'currency' || $atLeast1CurrencyInSelect) {
                    if (isset($this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['currency_id']) && ($thisListEntry['sqlfunction'] == '-' || strtoupper($thisListEntry['sqlfunction']) == 'SUM')){
                        # the currency companion column is not a list field, so check_groupby() never aggregates it
                        $this->query->selectString .= ", " . $this->aggregateWhenGrouped($this->query->joinSegments[$pathName]['alias'] . "." . $this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['currency_id']) . " as \"" . $thisListEntry['fieldid'] . "_curid\"";
                    }
                    # BEGIN currency id value for kreporter field: field contains a currency conversion.
                    # Currency symbol will not be from record but from conversion
                    # Use new property kreportcurrency_id and enter currency id in kreporter field vardefs
                    elseif ($this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['type'] == 'kreporter' && isset($this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['kreportcurrency_id'])) {
                        $this->query->selectString .= ", '" . $this->query->joinSegments[$pathName]['object']->field_defs[$fieldArray[1]]['kreportcurrency_id'] . "' as \"" . $thisListEntry['fieldid'] . "_curid\"";
                    }
                    # END
                    # BEGIN CR1000035 currency field might not be linked to amount field.
                    elseif (isset($this->query->joinSegments[$pathName]['object']->field_defs['currency_id']) ) {
                        $this->query->selectString .= ", " . $this->aggregateWhenGrouped($this->query->joinSegments[$pathName]['alias'] . ".currency_id") . " as \"" . $thisListEntry['fieldid'] . "_curid\"";
                    }// END
                    else {
                        $this->query->selectString .= ", '-99' as \"" . $thisListEntry['fieldid'] . "_curid\"";
                    }
                    $this->query->unionSelectString .= ', ' . $this->unionColumnReference($thisListEntry['fieldid'] . '_curid');

                    $this->query->fieldArray[$thisListEntry['fieldid'] . "_curid"] = $thisListEntry['fieldid'] . "_curid";
                }

                # whatever we need this for?
                # TODO: check if we still need this and if what for
                #$selectFields[] = trim($thisListEntry['name'], ':');
            }
        } else {
            $this->query->selectString .= '*';
        }
    }

    /**
     * a column of the union subselect, aggregated and aliased again when the enclosing statement is grouped
     * @param string $column
     * @return string
     */
    private function unionColumnReference(string $column): string
    {
        $aggregated = $this->aggregateWhenGrouped($column);

        return $aggregated === $column ? $column : "{$aggregated} as {$column}";
    }

    /**
     * whether the database enforces full GROUP BY, so every ungrouped select column has to be aggregated
     * @return bool
     */
    private function enforcesFullGroupBy(): bool
    {
        return in_array(DBManagerFactory::getInstance()->dbType, ['mssql', 'oci8', 'pgsql']);
    }

    /**
     * the column in MIN() when the statement is grouped and the database enforces full GROUP BY
     * @param string $column
     * @return string
     */
    private function aggregateWhenGrouped(string $column): string
    {
        return ($this->query->isGrouped && $this->enforcesFullGroupBy()) ? "MIN({$column})" : $column;
    }

    /**
     * a distinct, comma separated string aggregation over an expression
     * @param string $expression column or expression to aggregate
     * @param string $direction sort direction, empty for unsorted
     * @return string
     */
    private function buildGroupConcat(string $expression, string $direction = ''): string
    {
        # postgres has no GROUP_CONCAT, and with DISTINCT its ORDER BY has to repeat the aggregated expression verbatim
        if (DBManagerFactory::getInstance()->dbType == 'pgsql') {
            $cast = "CAST({$expression} AS varchar)";
            $orderBy = $direction ? " ORDER BY {$cast} {$direction}" : '';
            return "string_agg(DISTINCT {$cast}, ', '{$orderBy})";
        }

        $orderBy = $direction ? " ORDER BY {$expression} {$direction}" : '';
        return "GROUP_CONCAT(DISTINCT {$expression}{$orderBy} SEPARATOR ', ')";
    }
}
