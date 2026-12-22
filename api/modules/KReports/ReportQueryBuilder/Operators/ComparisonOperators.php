<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder\Operators;

use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\KReports\interfaces\WhereOperatorInterface;

/**
 * the operators that compare a field with a bound or a range: greater, after, less, before, greater or equal, less or equal, between
 */
class ComparisonOperators implements WhereOperatorInterface
{
    /**
     * the condition of the operator of the context, to append to the field expression
     * @param WhereOperatorContext $context
     * @return string
     */
    public function buildCondition(WhereOperatorContext $context): string
    {
        return match ($context->operator) {
            'greater' => $this->buildGreater($context),
            'after' => $this->buildAfter($context),
            'less' => $this->buildLess($context),
            'before' => $this->buildBefore($context),
            'greaterequal' => $this->buildGreaterequal($context),
            'lessequal' => $this->buildLessequal($context),
            'between', 'betweend' => $this->buildBetween($context),
        };
    }

    /**
     * the condition of the operator greater
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildGreater(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        $thisWhereString .= ' > \'' . $value . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator after
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildAfter(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        # bug 2011-03-10 .. fixed date handling
        # bug 2011-03-25 date no handled in client
        # $thisWhereString .= ' > \'' . TimeDate::getInstance()->to_db_date($value, false) . '\'';
        $thisWhereString .= ' > \'' . $value . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator less
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLess(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        $thisWhereString .= ' < \'' . $value . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator before
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildBefore(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        # bug 2011-03-10 .. fixed date handling
        # bug 2011-03-25 date no handled in client
        # $thisWhereString .= ' < \'' . TimeDate::getInstance()->to_db_date($value, false) . '\'';
        $thisWhereString .= ' < \'' . $value . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator greaterequal
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildGreaterequal(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        $thisWhereString .= ' >= \'' . $value . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lessequal
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLessequal(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        $thisWhereString .= ' <= \'' . $value . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operators between, betweend
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildBetween(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $operator = $context->operator;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $valueto = $context->valueto;
        $rawValueto = $context->rawValueto;
        $customSql = $context->customSql;
        $thisWhereString = '';
        # bug date value is not handled above. Do it here.
        if($operator == 'betweend'){
            if ($query->fieldNameMap[$fieldid]['type'] == 'date'){
                $value = $query->escapeWhereValue(TimeDate::getInstance()->to_db_date($value));
                $valueto = $query->escapeWhereValue(TimeDate::getInstance()->to_db_date($valueto));
            }
            if (in_array($query->fieldNameMap[$fieldid]['type'], ['datetime', 'datetimecombo'])){
                $value = $query->escapeWhereValue(TimeDate::getInstance()->to_db_date($value)).' '.'00:00:00';
                $valueto = $query->escapeWhereValue(TimeDate::getInstance()->to_db_date($valueto)).' '.'23:59:59';
            }
        }
        # bug 2011-03-10 .. fixed date handling
        # bug 2011-03-25 date handling now on client side
        if ($query->fieldNameMap[$fieldid]['type'] == 'date' || $query->fieldNameMap[$fieldid]['type'] == 'datetime' || $query->fieldNameMap[$fieldid]['type'] == 'datetimecombo')
            $thisWhereString .= ' >= \'' . $value . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . '<=\'' . $valueto . '\'';
        elseif ($query->fieldNameMap[$fieldid]['type'] == 'varchar' || $query->fieldNameMap[$fieldid]['type'] == 'name') {
            #2012-11-24 change so we increae the last char by one ord numkber and change to a smaller than
            # this is more in the logic of the user
            $rawValueto = (string)$rawValueto;
            $valueto = $query->escapeWhereValue(substr($rawValueto, 0, strlen($rawValueto) - 1) . chr(ord($rawValueto[strlen($rawValueto) - 1]) + 1));
            $thisWhereString .= ' >= \'' . $value . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . '<\'' . $valueto . '\'';
        } else
            $thisWhereString .= ' >= \'' . $value . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . '<=\'' . $valueto . '\'';

        return $thisWhereString;
    }
}
