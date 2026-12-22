<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder\Operators;

use SpiceCRM\modules\KReports\interfaces\WhereOperatorInterface;

/**
 * the operators that match a field against a list of values, including multienums and groupings: one of, not one of, not one of or null
 */
class ListOperators implements WhereOperatorInterface
{
    /**
     * the condition of the operator of the context, to append to the field expression
     * @param WhereOperatorContext $context
     * @return string
     */
    public function buildCondition(WhereOperatorContext $context): string
    {
        return match ($context->operator) {
            'oneof' => $this->buildOneof($context),
            'oneofnot' => $this->buildOneofnot($context),
            'oneofnotornull' => $this->buildOneofnotornull($context),
        };
    }

    /**
     * the condition of the operator oneof
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildOneof(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $rawValue = $context->rawValue;
        $customSql = $context->customSql;
        $thisWhereString = '';
        if ($query->fieldNameMap[$fieldid]['type'] == 'multienum') {
            #BEGIN ticket 0001025 maretval 2019-03-27 implement grouping in where clause
            if (isset($query->fieldNameMap[$fieldid]['grouping']) && !empty($query->fieldNameMap[$fieldid]['grouping'])) {
                $valueArray = $query->getGroupingValues($query->fieldNameMap[$fieldid]['grouping'], $rawValue);
            }
            else
                #END
                $valueArray = (is_array($value) ? $value : preg_split('/,/', $value));

            $multienumWhereString = '';
            foreach ($valueArray as $thisMultiEnumValue) {
                if ($multienumWhereString != '')
                    $multienumWhereString .= ' OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql);

                $multienumWhereString .= ' LIKE \'%' . $thisMultiEnumValue . '%\'';
            }
            $thisWhereString .= $multienumWhereString;
        } else {
            #BEGIN ticket 0001025 maretval 2019-03-27 implement grouping in where clause
            if (isset($query->fieldNameMap[$fieldid]['grouping']) && !empty($query->fieldNameMap[$fieldid]['grouping'])) {
                $groupingValues = $query->getGroupingValues($query->fieldNameMap[$fieldid]['grouping'], $rawValue);
                if(count($value) > 1 || (count($value) == 1 && !in_array('other', $value))) {
                    $thisWhereString .= ' IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $groupingValues) : $value)) . '\')';
                }
                $groupingValuesOther = $query->getGroupingOtherValues($query->fieldNameMap[$fieldid]['grouping'], $rawValue);
                if(!empty($groupingValuesOther)){
                    $thisWhereString .= ' NOT IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $groupingValuesOther) : $value)) . '\')';
                }
            }
            else
                #END
                $thisWhereString .= ' IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $value) : $value)) . '\')';
        }

        return $thisWhereString;
    }

    /**
     * the condition of the operator oneofnot
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildOneofnot(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $rawValue = $context->rawValue;
        $customSql = $context->customSql;
        $thisWhereString = '';
        if ($query->fieldNameMap[$fieldid]['type'] == 'multienum') {
            #BEGIN ticket 0001025 maretval 2019-03-27 implement grouping in where clause
            if (isset($query->fieldNameMap[$fieldid]['grouping']) && !empty($query->fieldNameMap[$fieldid]['grouping'])) {
                $valueArray = $query->getGroupingValues($query->fieldNameMap[$fieldid]['grouping']);
            }
            else
                #END
                $valueArray = (is_array($value) ? $value : preg_split('/,/', $value));

            $multienumWhereString = '';
            foreach ($valueArray as $thisMultiEnumValue) {
                if ($multienumWhereString != '')
                    $multienumWhereString .= ' OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql);

                $multienumWhereString .= ' NOT LIKE \'%' . $thisMultiEnumValue . '%\'';
            }
            $thisWhereString .= $multienumWhereString;
        } else {
            #BEGIN ticket 0001025 maretval 2019-03-27 implement grouping in where clause
            if (isset($query->fieldNameMap[$fieldid]['grouping']) && !empty($query->fieldNameMap[$fieldid]['grouping'])) {
                $groupingValues = $query->getGroupingValues($query->fieldNameMap[$fieldid]['grouping'], $rawValue);
                if(count($value) > 1 || (count($value) == 1 && !in_array('other', $value))) {
                    $thisWhereString .= ' NOT IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $groupingValues) : $value)) . '\')';
                }
                $groupingValuesOther = $query->getGroupingOtherValues($query->fieldNameMap[$fieldid]['grouping'], $rawValue);
                if(!empty($groupingValuesOther)){
                    $thisWhereString .= ' IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $groupingValuesOther) : $value)) . '\')';
                }
            }
            else
                #END
                $thisWhereString .= ' NOT IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $value) : $value)) . '\')';
        }

        return $thisWhereString;
    }

    /**
     * the condition of the operator oneofnotornull
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildOneofnotornull(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $rawValue = $context->rawValue;
        $customSql = $context->customSql;
        $thisWhereString = '';
        if ($query->fieldNameMap[$fieldid]['type'] == 'multienum') {
            #BEGIN ticket 0001025 maretval 2019-03-27 implement grouping in where clause
            if (isset($query->fieldNameMap[$fieldid]['grouping']) && !empty($query->fieldNameMap[$fieldid]['grouping'])) {
                $valueArray = $query->getGroupingValues($query->fieldNameMap[$fieldid]['grouping']);
            }
            else
                #END
                $valueArray = (is_array($value) ? $value : preg_split('/,/', $value));

            $multienumWhereString = '';
            foreach ($valueArray as $thisMultiEnumValue) {
                if ($multienumWhereString != '')
                    $multienumWhereString .= ' OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql);

                $multienumWhereString .= ' NOT LIKE \'%' . $thisMultiEnumValue . '%\'';
            }
            $thisWhereString .= $multienumWhereString . 'OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' IS NULL';
        } else {
            #BEGIN ticket 0001025 maretval 2019-03-27 implement grouping in where clause
            if (isset($query->fieldNameMap[$fieldid]['grouping']) && !empty($query->fieldNameMap[$fieldid]['grouping'])) {
                $groupingValues = $query->getGroupingValues($query->fieldNameMap[$fieldid]['grouping']);
                if(count($value) > 1 || (count($value) == 1 && !in_array('other', $value))) {
                    $thisWhereString .= ' NOT IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $groupingValues) : $value)) . '\')';
                }
                $groupingValuesOther = $query->getGroupingOtherValues($query->fieldNameMap[$fieldid]['grouping'], $rawValue);
                if(!empty($groupingValuesOther)){
                    $thisWhereString .= ' IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $groupingValuesOther) : $value)) . '\')';
                }
            }
            else
                #END
                $thisWhereString .= ' NOT IN (\'' . str_replace(',', '\',\'', (is_array($value) ? implode(',', $value) : $value)) . '\') OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' IS NULL';
        }

        return $thisWhereString;
    }
}
