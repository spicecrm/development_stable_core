<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder\Operators;

use SpiceCRM\modules\KReports\interfaces\WhereOperatorInterface;

/**
 * the date operators relative to today counted in days and weeks
 */
class DayOperators implements WhereOperatorInterface
{
    /**
     * the condition of the operator of the context, to append to the field expression
     * @param WhereOperatorContext $context
     * @return string
     */
    public function buildCondition(WhereOperatorContext $context): string
    {
        return match ($context->operator) {
            'today' => $this->buildToday($context),
            'yesterday' => $this->buildYesterday($context),
            'past' => $this->buildPast($context),
            'future' => $this->buildFuture($context),
            'lastndays' => $this->buildLastndays($context),
            'lessthanndays' => $this->buildLessthanndays($context),
            'ndaysago' => $this->buildNdaysago($context),
            'lastnfdays' => $this->buildLastnfdays($context),
            'lastnddays' => $this->buildLastnddays($context),
            'lastnweeks' => $this->buildLastnweeks($context),
            'notlastnweeks' => $this->buildNotlastnweeks($context),
            'lastnfweeks' => $this->buildLastnfweeks($context),
            'thisweek' => $this->buildThisweek($context),
            'nextndays' => $this->buildNextndays($context),
            'nextnddays' => $this->buildNextnddays($context),
            'betwndays' => $this->buildBetwndays($context),
            'betwnddays' => $this->buildBetwnddays($context),
            'nextnweeks' => $this->buildNextnweeks($context),
            'notnextnweeks' => $this->buildNotnextnweeks($context),
        };
    }

    /**
     * the condition of the operator today
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildToday(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $todayDate = date('Y-m-d', time());
        $thisWhereString .= ' >= \'' . $todayDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' <= \'' . $todayDate . ' 23:59:59\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator yesterday
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildYesterday(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $yesterdayDate = date('Y-m-d', time() - 86400);
        $thisWhereString .= ' >= \'' . $yesterdayDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' <= \'' . $yesterdayDate . ' 23:59:59\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator past
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildPast(WhereOperatorContext $context): string
    {
        $thisWhereString = '';
        $thisWhereString .= ' <= \'' . date('Y-m-d H:i:s', time()) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator future
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildFuture(WhereOperatorContext $context): string
    {
        $thisWhereString = '';
        $thisWhereString .= ' >= \'' . date('Y-m-d H:i:s', time()) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lastndays
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLastndays(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $date = time();
        $thisWhereString .= ' >= \'' . date('Y-m-d H:i:s', time() - $value * 86400) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . date('Y-m-d H:i:s', time()) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lessthanndays
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLessthanndays(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        $date = date('Y-m-d H:i:s', time() - $value * 86400);
        $thisWhereString .= " <= '$date'";

        return $thisWhereString;
    }

    /**
     * the condition of the operator ndaysago
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNdaysago(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $date = date('Y-m-d', time() - $value * 86400);
        $fieldQ = $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql);
        $thisWhereString .= " >= '$date 00:00:00' AND $fieldQ <= '$date 23:59:59'";

        return $thisWhereString;
    }

    /**
     * the condition of the operator lastnfdays
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLastnfdays(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $date = gmmktime(0, 0, 0, date('m', time()), date('d', time()), date('Y', time()));
        $thisWhereString .= ' >= \'' . gmdate('Y-m-d H:i:s', $date - $value * 86400) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . gmdate('Y-m-d H:i:s', $date) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lastnddays
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLastnddays(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        if (is_numeric($value)) {
            $date = time();
            $thisWhereString .= ' >= \'' . date('Y-m-d H:i:s', time() - $value * 86400) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . date('Y-m-d H:i:s', time()) . '\'';
        } else
            $thisWhereString .= ' >= \'' . $value . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . date('Y-m-d H:i:s', time()) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lastnweeks
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLastnweeks(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $date = time();
        $thisWhereString .= ' >= \'' . date('Y-m-d H:i:s', time() - $value * 604800) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . date('Y-m-d H:i:s', time()) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator notlastnweeks
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNotlastnweeks(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $date = time();
        $thisWhereString .= ' <= \'' . date('Y-m-d H:i:s', time() - $value * 604800) . '\' OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' > \'' . date('Y-m-d H:i:s', time()) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lastnfweeks
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLastnfweeks(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dayofWeek = date('N');
        $todayMidnight = gmmktime('23', '59', '59', date('n'), date('d'), date('Y'));
        $endStamp = gmmktime('23', '59', '59', date('n'), date('d'), date('Y')) - (date('N') * 3600 * 24);
        $thisWhereString .= ' >= \'' . gmdate('Y-m-d H:i:s', $endStamp - $value * 604800 + 1) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . gmdate('Y-m-d H:i:s', $endStamp) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator thisweek
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildThisweek(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dayofWeek = date('N');
        $todayMidnight = gmmktime('23', '59', '59', date('n'), date('d'), date('Y'));
        $startStamp = gmmktime('00', '00', '00', date('n'), date('d'), date('Y')) - ((date('N') - 1) * 3600 * 24);
        $thisWhereString .= ' >= \'' . gmdate('Y-m-d H:i:s', $startStamp) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . gmdate('Y-m-d H:i:s', $startStamp + 604800 - 1) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator nextndays
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNextndays(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $date = time();
        $thisWhereString .= ' <= \'' . date('Y-m-d H:i:s', time() + $value * 86400) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' > \'' . date('Y-m-d H:i:s', time()) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator nextnddays
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNextnddays(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        if (is_numeric($value)) {
            $date = time();
            $thisWhereString .= ' <= \'' . date('Y-m-d H:i:s', time() + $value * 86400) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' > \'' . date('Y-m-d H:i:s', time()) . '\'';
        } else {
            $thisWhereString .= ' <= \'' . $value . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' > \'' . date('Y-m-d H:i:s', time()) . '\'';
        }

        return $thisWhereString;
    }

    /**
     * the condition of the operator betwndays
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildBetwndays(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $valueto = $context->valueto;
        $customSql = $context->customSql;
        $thisWhereString = '';
        #2011-05-20 added between n days option
        $date = gmmktime(0, 0, 0, date('m', time()), date('d', time()), date('Y', time()));
        $thisWhereString .= ' >= \'' . gmdate('Y-m-d H:i:s', $date + $value * 86400) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . gmdate('Y-m-d H:i:s', $date + $valueto * 86400) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator betwnddays
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildBetwnddays(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $valueto = $context->valueto;
        $customSql = $context->customSql;
        $thisWhereString = '';
        if (is_numeric($value)) {
            $date = gmmktime(0, 0, 0, date('m', time()), date('d', time()), date('Y', time()));
            $thisWhereString .= ' >= \'' . gmdate('Y-m-d H:i:s', $date + $value * 86400) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . gmdate('Y-m-d H:i:s', $date + $valueto * 86400) . '\'';
        } else {
            $thisWhereString .= ' >= \'' . $value . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $valueto . '\'';
        }

        return $thisWhereString;
    }

    /**
     * the condition of the operator nextnweeks
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNextnweeks(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $date = time();
        $thisWhereString .= ' <= \'' . date('Y-m-d H:i:s', time() + $value * 604800) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' > \'' . date('Y-m-d H:i:s', time()) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator notnextnweeks
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNotnextnweeks(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $date = time();
        $thisWhereString .= ' >= \'' . date('Y-m-d H:i:s', time() + $value * 604800) . '\' OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . date('Y-m-d H:i:s', time()) . '\'';

        return $thisWhereString;
    }
}
