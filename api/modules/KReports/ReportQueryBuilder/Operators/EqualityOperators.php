<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder\Operators;

use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\KReports\interfaces\WhereOperatorInterface;

/**
 * the operators that compare a field with one value: autocomplete, equals, equals grouped, sounds like, not equal
 */
class EqualityOperators implements WhereOperatorInterface
{
    /**
     * the condition of the operator of the context, to append to the field expression
     * @param WhereOperatorContext $context
     * @return string
     */
    public function buildCondition(WhereOperatorContext $context): string
    {
        return match ($context->operator) {
            'autocomplete' => $this->buildAutocomplete($context),
            'equals', 'eqgrouped' => $this->buildEquals($context),
            'soundslike' => $this->buildSoundslike($context),
            'notequal' => $this->buildNotequal($context),
        };
    }

    /**
     * the condition of the operator autocomplete
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildAutocomplete(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        $thisWhereString .= ' = \'' . $value . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operators equals, eqgrouped
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildEquals(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $rawValue = $context->rawValue;
        $customSql = $context->customSql;
        $thisWhereString = '';
        # bug 2011-03-07 .. handle multienums
        # bug 2011-03-10 .. fixed date handling
        # bug 2011-03-21 fixed custom sql function
        # bug 2011-03-25 ... date handling no managed in client

        # 2017/08/14 reset iof we have an array .. might be for multiple values
        if(is_array($value)){
            $value = reset($value);
            $rawValue = is_array($rawValue) ? reset($rawValue) : $rawValue;
        }

        if ($query->fieldNameMap[$fieldid]['customFunction'] == '' && $query->fieldNameMap[$fieldid]['sqlFunction'] == '') {
            switch ($query->fieldNameMap[$fieldid]['type']) {
                case 'multienum':
                    $thisWhereString .= ' LIKE \'%^' . $value . '^%\'';
                    $thisWhereString .= ' OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql);
                    $thisWhereString .= ' LIKE \'' . $value . '^%\'';
                    $thisWhereString .= ' OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql);
                    $thisWhereString .= ' LIKE \'%^' . $value . '\'';
                    $thisWhereString .= ' OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql);
                    $thisWhereString .= ' = \'' . $value . '\'';
                    break;
                default:
                    #BEGIN ticket 0001025 maretval 2019-11-26 implement grouping in where clause
                    if (isset($query->fieldNameMap[$fieldid]['grouping']) && !empty($query->fieldNameMap[$fieldid]['grouping'])) {
                        $groupingValues = $query->getGroupingValues($query->fieldNameMap[$fieldid]['grouping']);
                        if(count($value) > 1 || (count($value) == 1 && !in_array('other', $value))) {
                            $thisWhereString .= ' IN (\'' . implode("','", $groupingValues) . '\')';
                        }
                        $groupingValuesOther = $query->getGroupingOtherValues($query->fieldNameMap[$fieldid]['grouping'], $rawValue);
                        if(!empty($groupingValuesOther)){
                            $thisWhereString .= ' NOT IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $groupingValuesOther) : $value)) . '\')';
                        }
                    }
                    # handling date equals
                    else if (in_array($query->fieldNameMap[$fieldid]['type'], ['date', 'datetime', 'datetimecombo'])) {
                        $fieldName = $query->getFieldExpression($path, $fieldname, $fieldid, false, '', $customSql);
                        $date = $query->escapeWhereValue(TimeDate::getInstance()->to_db_date($value));
                        $thisWhereString .= " >= '$date 00:00:00' AND $fieldName <= '$date 23:59:59'";
                    } else {
                        $thisWhereString .= ' = \'' . $value . '\'';
                    }
                    break;
            }
        } else{
            #BEGIN ticket 0001025 maretval 2019-11-26 implement grouping in where clause
            if (isset($query->fieldNameMap[$fieldid]['grouping']) && !empty($query->fieldNameMap[$fieldid]['grouping'])) {
                $groupingValues = $query->getGroupingValues($query->fieldNameMap[$fieldid]['grouping']);
                if(count($value) > 1 || (count($value) == 1 && !in_array('other', $value))) {
                    $thisWhereString .= ' IN (\'' . implode("','", $groupingValues) . '\')';
                }
                $groupingValuesOther = $query->getGroupingOtherValues($query->fieldNameMap[$fieldid]['grouping'], $rawValue);
                if(!empty($groupingValuesOther)){
                    $thisWhereString .= ' NOT IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $groupingValuesOther) : $value)) . '\')';
                }

            }
            else
                #END
                $thisWhereString .= ' = \'' . $value . '\'';
        }

        return $thisWhereString;
    }

    /**
     * the condition of the operator soundslike
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildSoundslike(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        $thisWhereString .= ' SOUNDS LIKE \'' . $value . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator notequal
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNotequal(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $rawValue = $context->rawValue;
        $customSql = $context->customSql;
        $thisWhereString = '';
        # 2017/08/14 reset iof we have an array .. might be for multiple values
        if(is_array($value)){
            $value = reset($value);
            $rawValue = is_array($rawValue) ? reset($rawValue) : $rawValue;
        }
        #BEGIN ticket 0001025 maretval 2019-11-26 implement grouping in where clause
        if (isset($query->fieldNameMap[$fieldid]['grouping']) && !empty($query->fieldNameMap[$fieldid]['grouping'])) {
            $groupingValues = $query->getGroupingValues($query->fieldNameMap[$fieldid]['grouping'], $rawValue);
            if(count($value) > 1 || (count($value) == 1 && !in_array('other', $value))) {
                $thisWhereString .= ' NOT IN (\'' . implode("','", $groupingValues) . '\')';
            }
            $groupingValuesOther = $query->getGroupingOtherValues($query->fieldNameMap[$fieldid]['grouping'], $rawValue);
            if(!empty($groupingValuesOther)){
                $thisWhereString .= ' IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $groupingValuesOther) : $value)) . '\')';
            }
            # handling date not equals
        } else if (in_array($query->fieldNameMap[$fieldid]['type'], ['date', 'datetime', 'datetimecombo'])) {
            $fieldName = $query->getFieldExpression($path, $fieldname, $fieldid, false, '', $customSql);
            $date = $query->escapeWhereValue(TimeDate::getInstance()->to_db_date($value));
            $thisWhereString .= " < '$date 00:00:00' OR $fieldName > '$date 23:59:59'";
        } else
            #END
            $thisWhereString .= ' <> \'' . $value . '\'';

        return $thisWhereString;
    }
}
