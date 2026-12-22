<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder\Operators;

use DateInterval;
use DateTime;
use SpiceCRM\modules\KReports\interfaces\WhereOperatorInterface;

/**
 * the date operators relative to the current quarter and year
 */
class QuarterYearOperators implements WhereOperatorInterface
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
            'lastnfquarter' => $this->buildLastnfquarter($context),
            'nextnfquarter' => $this->buildNextnfquarter($context),
            'thisyear' => $this->buildThisyear($context),
            'lastyear' => $this->buildLastyear($context),
            'lastnyear' => $this->buildLastnyear($context),
            'lastnyearDaily' => $this->buildLastnyearDaily($context),
            'nextnyear' => $this->buildNextnyear($context),
            'nextnyearDaily' => $this->buildNextnyearDaily($context),
            'tyytd' => $this->buildTyytd($context),
            'lyytd' => $this->buildLyytd($context),
        };
    }

    /**
     * the condition of the operator lastnfquarter
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the DateInterval cannot be built
     */
    private function buildLastnfquarter(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $calcDate = new DateTime(gmdate('Y-m-d'));
        $subToGetLastQuarterEnd = array(
            1 => 1,
            2 => 2,
            3 => 3,
            4 => 1,
            5 => 2,
            6 => 3,
            7 => 1,
            8 => 2,
            9 => 3,
            10 => 1,
            11 => 2,
            12 => 3,
        );

        $calcDate->sub(new DateInterval('P'.($subToGetLastQuarterEnd[date('n')]-1).'M')); //calculate next quarter start
        $toDate = $calcDate->format('Y-m-01');   //Get the first day of the next month as string
        $calcDate->sub(new DateInterval('P'.($value*3).'M'));
        $fromDate = $calcDate->format('Y-m-01');
        $thisWhereString .= ' >= \''.$fromDate.'\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \''.$toDate.'\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator nextnfquarter
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the DateInterval cannot be built
     */
    private function buildNextnfquarter(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $calcDate = new DateTime(gmdate('Y-m-d'));
        $addToGetNextQuarterStart = array(
            1 => 3,
            2 => 2,
            3 => 1,
            4 => 3,
            5 => 2,
            6 => 1,
            7 => 3,
            8 => 2,
            9 => 1,
            10 => 3,
            11 => 2,
            12 => 1,
        );

        $calcDate->add(new DateInterval('P'.$addToGetNextQuarterStart[date('n')].'M')); //calculate next quarter start
        $fromDate = $calcDate->format('Y-m-01');   //Get the first day of the next month as string
        $calcDate->add(new DateInterval('P'.($value*3).'M'));
        $toDate = $calcDate->format('Y-m-01');
        $thisWhereString .= ' >= \''.$fromDate.'\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \''.$toDate.'\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator thisyear
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildThisyear(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = date('Y-m-d', mktime(0, 0, 0, 1, 1, $dateArray['year']));
        $toDate = date('Y-m-d', mktime(0, 0, 0, 1, 1, $dateArray['year'] + 1));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lastyear
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildLastyear(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $dateArray = getdate();
        $fromDate = date('Y-m-d', mktime(0, 0, 0, 1, 1, $dateArray['year'] - 1));
        $toDate = date('Y-m-d', mktime(0, 0, 0, 1, 1, $dateArray['year']));
        $thisWhereString .= ' >= \'' . $fromDate . ' 00:00:00\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \'' . $toDate . ' 00:00:00\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lastnyear
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the DateInterval cannot be built
     */
    private function buildLastnyear(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $firstOfYearDate = new DateTime(gmdate('Y-01-01'));
        $toDate = $firstOfYearDate->format('Y-m-d');
        $firstOfYearDate->sub(new DateInterval('P'.$value.'Y'));
        $fromDate = $firstOfYearDate->format('Y-m-01');
        $thisWhereString .= ' >= \''.$fromDate.'\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \''.$toDate.'\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lastnyearDaily
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the DateInterval cannot be built
     */
    private function buildLastnyearDaily(WhereOperatorContext $context): string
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
        $currentDate->sub(new DateInterval('P'.$value.'Y'));
        $fromDate = $currentDate->format('Y-m-d');
        $thisWhereString .= ' >= \''.$fromDate.'\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \''.$toDate.'\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator nextnyear
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the DateInterval cannot be built
     */
    private function buildNextnyear(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $calcDate = new DateTime(gmdate('Y-m-d'));
        $calcDate->add(new DateInterval('P1Y')); //Add 1 Year
        $fromDate = $calcDate->format('Y-01-01');   //Get the first day of the next year as string
        $calcDate->add(new DateInterval('P'.$value.'Y'));
        $toDate = $calcDate->format('Y-01-01');
        $thisWhereString .= ' >= \''.$fromDate.'\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \''.$toDate.'\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator nextnyearDaily
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the DateInterval cannot be built
     */
    private function buildNextnyearDaily(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $value = $context->value;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $calcDate = new DateTime(date('Y-m-d'));
        $fromDate = $calcDate->format('Y-m-d');   //Get the first day of the next year as string
        $calcDate->add(new DateInterval('P'.$value.'Y'));
        $toDate = $calcDate->format('Y-m-d');
        $thisWhereString .= ' >= \''.$fromDate.'\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' < \''.$toDate.'\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator tyytd
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildTyytd(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $year = date('Y');
        $thisWhereString .= ' >= \'' . $year . '-1-1\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . '<=\'' . date('Y-m-d') . '\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator lyytd
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the DateInterval cannot be built
     */
    private function buildLyytd(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        $thisWhereString = '';
        $calcDate = new DateTime(gmdate('Y-m-d'));
        $year = $calcDate->format('Y');
        $calcDate->sub(new DateInterval('P1Y'));
        $toDate = $calcDate->format('Y-m-d');
        $thisWhereString .= ' >= \'' . $year . '-1-1\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . '<=\'' . $toDate . '\'';

        return $thisWhereString;
    }
}
