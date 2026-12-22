<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder\Operators;

use DateInterval;
use DateTime;
use SpiceCRM\modules\KReports\interfaces\WhereOperatorInterface;

/**
 * the date operators relative to the current month
 */
class MonthOperators implements WhereOperatorInterface
{
    /**
     * the condition of the operator of the context, to append to the field expression
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when a DateInterval cannot be built
     */
    public function buildCondition(WhereOperatorContext $context): string
    {
        return match ($context->operator) {
            'lastnmonthDaily' => $this->buildLastnmonthDaily($context),
            'lastnfmonth' => $this->buildLastnfmonth($context),
            'firstdayofmonth' => $this->buildFirstdayofmonth($context),
            'firstdaynextmonth' => $this->buildFirstdaynextmonth($context),
            'nthdayofmonth' => $this->buildNthdayofmonth($context),
            'thismonth' => $this->buildThismonth($context),
            'notthismonth' => $this->buildNotthismonth($context),
            'nextnmonth' => $this->buildNextnmonth($context),
            'nextnmonthDaily' => $this->buildNextnmonthDaily($context),
            'next3month' => $this->buildNext3month($context),
            'next3monthDaily' => $this->buildNext3monthDaily($context),
            'next6month' => $this->buildNext6month($context),
            'next6monthDaily' => $this->buildNext6monthDaily($context),
            'last3monthDaily' => $this->buildLast3monthDaily($context),
            'last6month' => $this->buildLast6month($context),
            'last6monthDaily' => $this->buildLast6monthDaily($context),
            'lastmonth' => $this->buildLastmonth($context),
            'last3month' => $this->buildLast3month($context),
        };
    }

    /**
     * the condition of the operator lastnmonthDaily
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the DateInterval cannot be built
     */
    private function buildLastnmonthDaily(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $currentDate = new DateTime(gmdate('Y-m-d'));
        $toDate = $currentDate->format('Y-m-d');
        $currentDate->sub(new DateInterval('P'.$value.'M'));
        $fromDate = $currentDate->format('Y-m-d');
        $thisWhereString .= ' >= \''.$fromDate.'\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \''.$toDate.'\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lastnfmonth
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLastnfmonth(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $endMonth = date('n');
        $endYear = date('Y');
        $endMonth = $endMonth - 1;
        if ($endMonth == 0) {
            $endMonth = 12;
            $endYear--;
        }

        $endStamp = gmmktime('23', '59', '59', $endMonth, date('t', mktime(0, 0, 0, $endMonth, 1, $endYear)), $endYear);

        # get the startdate
        $startMonth = $endMonth;
        $startYear = $endYear;
        $value = $value - 1;
        if ($value >= 12) {
            $startMonth = $startMonth - ($value % 12);
            if ($startMonth <= 0) {
                $startMonth += 12;
                $startYear--;
            }
            $startYear = $startYear - (($value - ($value % 12)) / 12);
        } else {
            $startMonth = $startMonth - $value;
            if ($startMonth <= 0) {
                $startMonth += 12;
                $startYear--;
            }
        }
        $startStamp = gmmktime('0', '0', '0', $startMonth, '1', $startYear);

        $thisWhereString .= ' >= \'' . gmdate('Y-m-d H:i:s', $startStamp) . '\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . gmdate('Y-m-d H:i:s', $endStamp) . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator firstdayofmonth
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildFirstdayofmonth(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], 1, $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' <= \'' . $fromDate . ' 23:59:59\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator firstdaynextmonth
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildFirstdaynextmonth(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] == '12' ? 1 : $dateArray['mon'] + 1, 1, $dateArray['mon'] == '12' ? $dateArray['year'] + 1 : $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' <= \'' . $fromDate . ' 23:59:59\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator nthdayofmonth
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNthdayofmonth(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], $value, $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' <= \'' . $fromDate . ' 23:59:59\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator thismonth
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildThismonth(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], 1, $dateArray['year']));
        $toDate = (($dateArray['mon'] + 1) > 12) ? date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] - 11, 1, $dateArray['year'] + 1)) : date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] + 1, 1, $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator notthismonth
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNotthismonth(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], 1, $dateArray['year']));
        $toDate = (($dateArray['mon'] + 1) > 12) ? date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] - 11, 1, $dateArray['year'] + 1)) : date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] + 1, 1, $dateArray['year']));
        $thisWhereString .= ' <= \'' . $fromDate . ' 00:00:00\' OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' > \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator nextnmonth
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the DateInterval cannot be built
     */
    private function buildNextnmonth(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        #MySQL way
        #$thisWhereString .= ' >= \'DATE_ADD(LAST_DAY(CURDATE()), INTERVAL 1 DAY)\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'DATE_ADD(LAST_DAY(DATE_ADD(CURDATE(), INTERVAL '.$value.' MONTH)), INTERVAL 1 DAY)\'';
        #do it per dates to be comaptible with other databases
        $calcDate = new DateTime(gmdate('Y-m-d'));
        $calcDate->add(new DateInterval('P1M')); //Add 1 month
        $fromDate = $calcDate->format('Y-m-01');   //Get the first day of the next month as string
        $calcDate->add(new DateInterval('P'.$value.'M'));
        $toDate = $calcDate->format('Y-m-01');
        $thisWhereString .= ' >= \''.$fromDate.'\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \''.$toDate.'\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator nextnmonthDaily
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the DateInterval cannot be built
     */
    private function buildNextnmonthDaily(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        #MySQL way
        #$thisWhereString .= ' >= \'CURDATE()\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'DATE_ADD(CURDATE(), INTERVAL '.$value.' MONTH)\'';
        #do it per dates to be comaptible with other databases
        $calcDate = new DateTime(gmdate('Y-m-d'));
        $fromDate = $calcDate->format('Y-m-d');
        $calcDate->add(new DateInterval('P'.$value.'M'));
        $toDate = $calcDate->format('Y-m-d');
        $thisWhereString .= ' >= \''.$fromDate.'\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \''.$toDate.'\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator next3month
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNext3month(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], 1, $dateArray['year']));
        $toDate = (($dateArray['mon'] + 3) > 12) ? date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] - 8, 1, $dateArray['year'] + 1)) : date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] + 3, 1, $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator next3monthDaily
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNext3monthDaily(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        # added mor where Opertors Bug #486
        $dateArray = getdate();
        $fromDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], 1, $dateArray['year']));
        $toDate = (($dateArray['mon'] + 3) > 12) ? date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] - 9, $dateArray['mday'], $dateArray['year'] + 1)) : date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] + 3, $dateArray['mday'], $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator next6month
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNext6month(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], 1, $dateArray['year']));
        $toDate = (($dateArray['mon'] + 6) > 12) ? date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] - 5, 1, $dateArray['year'] + 1)) : date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] + 6, 1, $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator next6monthDaily
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNext6monthDaily(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], 1, $dateArray['year']));
        $toDate = (($dateArray['mon'] + 6) > 12) ? date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] - 6, $dateArray['mday'], $dateArray['year'] + 1)) : date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] + 6, $dateArray['mday'], $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator last3monthDaily
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLast3monthDaily(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = (($dateArray['mon'] - 3) < 1) ? date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] + 9, $dateArray['mday'], $dateArray['year'] - 1)) : date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] - 3, $dateArray['mday'], $dateArray['year']));
        $toDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], 1, $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator last6month
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLast6month(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = (($dateArray['mon'] - 6) < 1) ? date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] + 6, 1, $dateArray['year'] - 1)) : date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] - 6, 1, $dateArray['year']));
        $toDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], 1, $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator last6monthDaily
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLast6monthDaily(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = (($dateArray['mon'] - 6) < 1) ? date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] + 6, $dateArray['mday'], $dateArray['year'] - 1)) : date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] - 6, $dateArray['mday'], $dateArray['year']));
        $toDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], 1, $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lastmonth
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLastmonth(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        #bug 2011-08-09 removed h:i:s from format
        $fromDate = (($dateArray['mon'] - 1) < 1) ? date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] + 11, 1, $dateArray['year'] - 1)) : date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'] - 1, 1, $dateArray['year']));
        $toDate = date('Y-m-d', mktime(0, 0, 0, $dateArray['mon'], 1, $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator last3month
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the DateInterval cannot be built
     */
    private function buildLast3month(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $dayStartThisMonth = new DateTime(gmdate('Y-m-01'));
        $toDate = $dayStartThisMonth->format('Y-m-d');
        $dayStart3MonthsBefore = $dayStartThisMonth->sub(new DateInterval("P3M"));
        $fromDate = $dayStart3MonthsBefore->format('Y-m-d');
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';
        # END

        return $thisWhereString;
    }
}
