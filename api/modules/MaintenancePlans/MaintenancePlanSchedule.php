<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenancePlans;

use Cron\CronExpression;
use DateInterval;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use InvalidArgumentException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\MaintenanceCounters\MaintenanceCounter;
use SpiceCRM\modules\ServiceCalendars\ServiceCalendar;

/**
 * the due dates of a maintenance plan on one asset or service equipment and the creation dates of their tasks, calculated from the
 * rule of the plan and the state of its assignment (last execution, counter, parent)
 *
 * Due dates are calendar dates, held as DateTimeImmutable at midnight UTC. A plan scheduled by interval repeats every
 * interval_count × interval_unit, a plan scheduled by cron on every day the cron expression names. The date base decides
 * how a late execution moves the schedule: `last` counts the interval from the last execution, `calendar`, `installed`
 * and `entered` keep a fixed grid anchored on valid_from, the installation date of the parent or the creation date of
 * the plan. Without an assignment the plan is scheduled as if it had never been executed and had no parent and no counter.
 */
class MaintenancePlanSchedule
{
    /**
     * the approximate length in days of one interval unit, used to find the grid point nearest to a date
     */
    private const UNIT_DAYS = ['days' => 1, 'weeks' => 7, 'months' => 30.44, 'years' => 365.25];

    /**
     * how many working days a lead time search goes back at most before it gives up
     */
    private const MAX_LEAD_DAYS_SEARCHED = 3660;

    /**
     * the plan the schedule belongs to, saved or not
     */
    private MaintenancePlan $plan;

    /**
     * the assignment of the plan to an asset or service equipment the state is read from, null for the plan alone
     */
    private ?MaintenancePlanAssignment $assignment;

    /**
     * the parent record of the assignment, false when not loaded yet, null when there is none
     */
    private SpiceBean|null|false $parent = false;

    /**
     * the service calendar of the plan, false when not resolved yet, null when there is none
     */
    private ServiceCalendar|null|false $serviceCalendar = false;

    /**
     * @param MaintenancePlan $plan
     * @param MaintenancePlanAssignment|null $assignment
     */
    public function __construct(MaintenancePlan $plan, ?MaintenancePlanAssignment $assignment = null)
    {
        $this->plan = $plan;
        $this->assignment = $assignment;
    }

    /**
     * the next due date after the given date, or after the last execution of the plan when no date is given; null when the plan is not scheduled by time, its schedule is incomplete or it ends before
     * @param DateTimeImmutable|null $after the due date or execution date the next one follows
     * @return DateTimeImmutable|null
     * @throws InvalidArgumentException when the cron expression is invalid
     * @throws Exception when a stored date cannot be read
     */
    public function getNextDueDate(?DateTimeImmutable $after = null): ?DateTimeImmutable
    {
        if ($this->plan->trigger_type === 'counter') return null;

        $after = $after ?? $this->toDate($this->assignment?->last_date);
        $earliest = $after ? $after->add(new DateInterval('P1D')) : $this->today();
        $validFrom = $this->toDate($this->plan->valid_from);
        if ($validFrom && $validFrom > $earliest) $earliest = $validFrom;

        $dueDate = $this->plan->schedule_type === 'cron' ? $this->getNextCronDate($earliest) : $this->getNextIntervalDate($earliest, $after);

        $validUntil = $this->toDate($this->plan->valid_until);
        return $dueDate && $validUntil && $dueDate > $validUntil ? null : $dueDate;
    }

    /**
     * the next due dates of the plan, each with the creation date of its task, assuming every execution is on time
     * @param int $count the number of due dates
     * @return array<array{dueDate: DateTimeImmutable, taskDate: DateTime}>
     * @throws InvalidArgumentException when the cron expression is invalid
     * @throws Exception when a stored date cannot be read or the calendar timezone is invalid
     */
    public function getOccurrences(int $count): array
    {
        $occurrences = [];
        $dueDate = $this->getNextDueDate();
        while ($dueDate && count($occurrences) < $count) {
            $occurrences[] = ['dueDate' => $dueDate, 'taskDate' => $this->getTaskDate($dueDate)];
            $dueDate = $this->getNextDueDate($dueDate);
        }
        return $occurrences;
    }

    /**
     * the date and time the task of a due date is created: the due date minus the lead time of the plan, working units counted in its service calendar
     * @param DateTimeImmutable $dueDate
     * @return DateTime in UTC
     * @throws Exception when the calendar timezone is invalid
     */
    public function getTaskDate(DateTimeImmutable $dueDate): DateTime
    {
        $calendar = $this->getServiceCalendar();
        $timezone = new DateTimeZone(($calendar?->timezone ?: TimeDate::userTimezone()) ?: 'UTC');
        $start = new DateTime($dueDate->format('Y-m-d'), $timezone);
        $amount = (int) round((float) $this->plan->leadtime_duration);

        $taskDate = match ($amount > 0 ? $this->plan->leadtime_unit : '') {
            'h' => $calendar ? $calendar->subNCalendarHours($start, $amount) : $start->sub(new DateInterval("PT{$amount}H")),
            'wh' => $calendar ? $calendar->subNWorkingHours($start, $amount) : $start->sub(new DateInterval("PT{$amount}H")),
            'd' => $start->sub(new DateInterval("P{$amount}D")),
            'wd' => $this->subWorkingDays($start, $amount, $calendar),
            default => $start,
        };
        return $taskDate->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * the counter side of a counter-based plan: the counter value the plan is due at, the forecast date it is reached, the forecast creation date of its task and whether the counter has reached the task value; all null and not reached when the plan is triggered by time only, has no counter or no counter interval
     * @return array{nextValue: float|null, dueDate: DateTimeImmutable|null, taskDate: DateTime|null, isReached: bool}
     * @throws Exception when a reading date cannot be read or the timezone of the user is invalid
     */
    public function getCounterForecast(): array
    {
        $interval = (float) $this->plan->counter_interval;
        $counter = $this->getCounter();
        if ($this->plan->trigger_type === 'time' || !$counter || $interval <= 0) {
            return ['nextValue' => null, 'dueDate' => null, 'taskDate' => null, 'isReached' => false];
        }

        $nextValue = (float) $this->assignment->last_counter_value + $interval;
        $taskValue = $nextValue - max(0, (float) $this->plan->counter_leadtime);
        $isReached = (float) $counter->current_value >= $taskValue;
        $taskDay = $isReached ? null : $this->getDateAtValue($counter, $taskValue);
        $taskDate = match (true) {
            $isReached => new DateTime('now', new DateTimeZone('UTC')),
            $taskDay !== null => (new DateTime($taskDay->format('Y-m-d'), new DateTimeZone(TimeDate::userTimezone() ?: 'UTC')))->setTimezone(new DateTimeZone('UTC')),
            default => null,
        };

        return ['nextValue' => $nextValue, 'dueDate' => $this->getDateAtValue($counter, $nextValue), 'taskDate' => $taskDate, 'isReached' => $isReached];
    }

    /**
     * the counter of the assignment, null without an assignment, when it has none or it cannot be found
     * @return MaintenanceCounter|null
     */
    public function getCounter(): ?MaintenanceCounter
    {
        return $this->assignment?->getCounter();
    }

    /**
     * the service calendar of the plan, else the one of the parent of the assignment, else the one of the company code of that parent; null when none of them has one
     * @return ServiceCalendar|null
     */
    public function getServiceCalendar(): ?ServiceCalendar
    {
        if ($this->serviceCalendar !== false) return $this->serviceCalendar;

        $calendarId = $this->plan->servicecalendar_id;
        $parent = $this->getParent();
        if (empty($calendarId) && $parent) $calendarId = $parent->servicecalendar_id ?? null;
        if (empty($calendarId) && !empty($parent->companycode_id)) {
            $calendarId = BeanFactory::getBean('CompanyCodes', $parent->companycode_id)->servicecalendar_id ?? null;
        }

        /** @var ServiceCalendar|false $calendar */
        $calendar = empty($calendarId) ? false : BeanFactory::getBean('ServiceCalendars', $calendarId);
        return $this->serviceCalendar = $calendar ?: null;
    }

    /**
     * the day the counter reaches a value at its average usage per day, counted from its last reading: that day itself when the value is reached already, null without usage
     * @param MaintenanceCounter $counter
     * @param float $value
     * @return DateTimeImmutable|null
     * @throws Exception when the date of the last reading cannot be read
     */
    private function getDateAtValue(MaintenanceCounter $counter, float $value): ?DateTimeImmutable
    {
        $lastReading = $this->toDate($counter->date_last_reading) ?? $this->today();
        $missing = $value - (float) $counter->current_value;
        if ($missing <= 0) return $lastReading;

        $usage = (float) $counter->avg_usage_per_day;
        return $usage > 0 ? $lastReading->add(new DateInterval('P' . (int) ceil($missing / $usage) . 'D')) : null;
    }

    /**
     * the first day of the cron expression on or after the given date
     * @param DateTimeImmutable $earliest
     * @return DateTimeImmutable|null null when the plan has no cron expression
     * @throws InvalidArgumentException when the cron expression is invalid
     */
    private function getNextCronDate(DateTimeImmutable $earliest): ?DateTimeImmutable
    {
        if (empty($this->plan->cron_interval)) return null;

        $expression = CronExpression::factory(str_replace('::', ' ', $this->plan->cron_interval));
        $runDate = $expression->getNextRunDate(DateTime::createFromImmutable($earliest), 0, true);
        return new DateTimeImmutable($runDate->format('Y-m-d'), new DateTimeZone('UTC'));
    }

    /**
     * the next due date of an interval plan on or after the given date: the last execution plus one interval for the date base `last`, otherwise the first point of the fixed grid
     * @param DateTimeImmutable $earliest
     * @param DateTimeImmutable|null $lastExecution
     * @return DateTimeImmutable|null null when the interval is incomplete
     * @throws Exception when a stored date cannot be read
     */
    private function getNextIntervalDate(DateTimeImmutable $earliest, ?DateTimeImmutable $lastExecution): ?DateTimeImmutable
    {
        $count = (int) $this->plan->interval_count;
        $unit = $this->plan->interval_unit;
        if ($count < 1 || !isset(self::UNIT_DAYS[$unit])) return null;

        if ($this->plan->maintenance_date_base === 'last' && $lastExecution) {
            $dueDate = $this->addUnits($lastExecution, $count, $unit);
            return $dueDate < $earliest ? $earliest : $dueDate;
        }

        [$anchor, $firstStep] = $this->getGridAnchor();
        $step = max($firstStep, (int) floor(($earliest->getTimestamp() - $anchor->getTimestamp()) / 86400 / (self::UNIT_DAYS[$unit] * $count)) - 1);
        while (($dueDate = $this->addUnits($anchor, $step * $count, $unit)) < $earliest) $step++;
        return $dueDate;
    }

    /**
     * the date the fixed grid starts from and the first grid step: valid_from is itself the first due date, the installation or creation date is one interval before it
     * @return array{0: DateTimeImmutable, 1: int}
     * @throws Exception when a stored date cannot be read
     */
    private function getGridAnchor(): array
    {
        $installed = $this->plan->maintenance_date_base === 'installed' ? $this->toDate($this->getParent()->date_installed ?? null) : null;
        if ($installed) return [$installed, 1];

        $validFrom = $this->toDate($this->plan->valid_from);
        if ($validFrom && $this->plan->maintenance_date_base !== 'entered') return [$validFrom, 0];

        return [$this->toDate(substr((string) $this->plan->date_entered, 0, 10)) ?? $this->today(), 1];
    }

    /**
     * adds a number of interval units to a date; months and years keep the day of the month, or the last day of a shorter month
     * @param DateTimeImmutable $date
     * @param int $amount
     * @param string $unit days, weeks, months or years
     * @return DateTimeImmutable
     */
    private function addUnits(DateTimeImmutable $date, int $amount, string $unit): DateTimeImmutable
    {
        if ($unit === 'days' || $unit === 'weeks') {
            return $date->add(new DateInterval('P' . ($unit === 'weeks' ? $amount * 7 : $amount) . 'D'));
        }

        $months = (int) $date->format('n') - 1 + ($unit === 'years' ? $amount * 12 : $amount);
        $year = (int) $date->format('Y') + intdiv($months, 12);
        $month = $months % 12 + 1;
        $lastDay = (int) $date->setDate($year, $month, 1)->format('t');
        return $date->setDate($year, $month, min((int) $date->format('j'), $lastDay));
    }

    /**
     * goes back a number of working days from the start of a day, skipping the days the calendar marks as non-working or as holiday; plain days without a calendar
     * @param DateTime $start
     * @param int $days
     * @param ServiceCalendar|null $calendar
     * @return DateTime
     */
    private function subWorkingDays(DateTime $start, int $days, ?ServiceCalendar $calendar): DateTime
    {
        if (!$calendar) return $start->sub(new DateInterval("P{$days}D"));

        for ($searched = 0; $days > 0 && $searched < self::MAX_LEAD_DAYS_SEARCHED; $searched++) {
            $start->sub(new DateInterval('P1D'));
            if ($calendar->isWorkingDay($start) && !$calendar->isHoliday($start)) $days--;
        }
        return $start;
    }

    /**
     * the parent record of the assignment, null without an assignment, when it has none or it cannot be found
     * @return SpiceBean|null
     */
    private function getParent(): ?SpiceBean
    {
        if ($this->parent !== false) return $this->parent;
        if (empty($this->assignment->parent_type) || empty($this->assignment->parent_id)) return $this->parent = null;

        return $this->parent = BeanFactory::getBean($this->assignment->parent_type, $this->assignment->parent_id) ?: null;
    }

    /**
     * a date string in database format as a due date, null when the string is empty
     * @param string|null $date
     * @return DateTimeImmutable|null
     * @throws Exception when the string is no date
     */
    private function toDate(?string $date): ?DateTimeImmutable
    {
        return empty($date) ? null : new DateTimeImmutable(substr($date, 0, 10), new DateTimeZone('UTC'));
    }

    /**
     * today in the time zone of the current user, as a due date
     * @return DateTimeImmutable
     * @throws Exception when the timezone of the user is invalid
     */
    private function today(): DateTimeImmutable
    {
        $today = new DateTime('now', new DateTimeZone(TimeDate::userTimezone() ?: 'UTC'));
        return new DateTimeImmutable($today->format('Y-m-d'), new DateTimeZone('UTC'));
    }
}
