<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenancePlans;

use DateTimeImmutable;
use Exception;
use InvalidArgumentException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\MaintenanceCounters\MaintenanceCounter;
use SpiceCRM\modules\MaintenanceTasks\MaintenanceTask;

/**
 * a maintenance plan on one asset or service equipment: a row of the join table of the n:m relationship between plans and their
 * parents, holding the schedule state of the plan on that record
 */
class MaintenancePlanAssignment
{
    /**
     * the join table of the relationship between plans and their assets and service equipment
     */
    public const TABLE = 'maintenanceplanassignments';

    /**
     * the columns of the join row the schedule writes back
     */
    private const SCHEDULE_COLUMNS = ['assignment_status', 'maintenancecounter_id', 'last_date', 'next_date', 'next_task_date', 'last_counter_value', 'next_counter_value', 'forecast_date'];

    /**
     * the fields the next due date and the creation date of the next task are calculated from, besides the rule of the plan
     */
    private const STATE_FIELDS = ['maintenanceplan_id', 'parent_type', 'parent_id', 'last_date', 'maintenancecounter_id', 'last_counter_value'];

    /**
     * the id of the join row
     */
    public ?string $id = null;

    /**
     * the id of the plan
     */
    public ?string $maintenanceplan_id = null;

    /**
     * the module of the asset or service equipment
     */
    public ?string $parent_type = null;

    /**
     * the id of the asset or service equipment
     */
    public ?string $parent_id = null;

    /**
     * active or inactive
     */
    public ?string $assignment_status = null;

    /**
     * the counter a counter-based plan is triggered by
     */
    public ?string $maintenancecounter_id = null;

    /**
     * the day of the last execution
     */
    public ?string $last_date = null;

    /**
     * the next due date
     */
    public ?string $next_date = null;

    /**
     * the date and time the task of the next due date is created
     */
    public ?string $next_task_date = null;

    /**
     * the counter value at the last execution
     */
    public float|string|null $last_counter_value = null;

    /**
     * the counter value the plan is due at next
     */
    public float|string|null $next_counter_value = null;

    /**
     * the forecast date the next counter value is reached
     */
    public ?string $forecast_date = null;

    /**
     * the plan of the assignment, false when not loaded yet, null when it cannot be found
     */
    private MaintenancePlan|null|false $plan = false;

    /**
     * an assignment from a join row or from the state fields of a request
     * @param array<string, string|int|float|null> $row
     * @return self
     */
    public static function fromRow(array $row): self
    {
        $assignment = new self();
        foreach (get_object_vars($assignment) as $field => $value) {
            if ($field !== 'plan' && array_key_exists($field, $row)) $assignment->$field = $row[$field] === null ? null : (string) $row[$field];
        }
        return $assignment;
    }

    /**
     * the assignment with the given join row id, null when there is none
     * @param string $id
     * @return self|null
     */
    public static function retrieve(string $id): ?self
    {
        return self::findWhere("id = '" . DBManagerFactory::getInstance()->quote($id) . "'")[0] ?? null;
    }

    /**
     * the assignment of a plan to an asset or service equipment, null when the plan is not assigned to it
     * @param string $planId
     * @param string $parentType
     * @param string $parentId
     * @return self|null
     */
    public static function find(string $planId, string $parentType, string $parentId): ?self
    {
        $db = DBManagerFactory::getInstance();
        return self::findWhere("maintenanceplan_id = '{$db->quote($planId)}' AND parent_type = '{$db->quote($parentType)}' AND parent_id = '{$db->quote($parentId)}'")[0] ?? null;
    }

    /**
     * the assignments of a plan
     * @param string $planId
     * @return self[]
     */
    public static function forPlan(string $planId): array
    {
        return self::findWhere("maintenanceplan_id = '" . DBManagerFactory::getInstance()->quote($planId) . "'");
    }

    /**
     * the assignments of an asset or service equipment
     * @param string $parentType
     * @param string $parentId
     * @return self[]
     */
    public static function forParent(string $parentType, string $parentId): array
    {
        $db = DBManagerFactory::getInstance();
        return self::findWhere("parent_type = '{$db->quote($parentType)}' AND parent_id = '{$db->quote($parentId)}'");
    }

    /**
     * the assignments triggered by a counter
     * @param string $counterId
     * @return self[]
     */
    public static function forCounter(string $counterId): array
    {
        return self::findWhere("maintenancecounter_id = '" . DBManagerFactory::getInstance()->quote($counterId) . "'");
    }

    /**
     * the assignments with the given join row ids
     * @param string[] $ids
     * @return self[]
     */
    public static function forIds(array $ids): array
    {
        $ids = array_filter($ids);
        if (!$ids) return [];

        $db = DBManagerFactory::getInstance();
        return self::findWhere("id IN ('" . implode("','", array_map(fn(string $id) => $db->quote($id), $ids)) . "')");
    }

    /**
     * the assignments that are not deleted and match the given condition
     * @param string $condition
     * @return self[]
     */
    private static function findWhere(string $condition): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT * FROM " . self::TABLE . " WHERE deleted = 0 AND {$condition}");
        $assignments = [];
        while ($row = $db->fetchByAssoc($result, false)) $assignments[] = self::fromRow($row);
        return $assignments;
    }

    /**
     * writes the schedule columns back to the join row, empty values as null
     */
    public function save(): void
    {
        if (empty($this->id)) return;

        $db = DBManagerFactory::getInstance();
        $sets = [];
        foreach (self::SCHEDULE_COLUMNS as $column) {
            $value = $this->$column;
            $sets[] = $column . ' = ' . ($value === null || $value === '' ? 'NULL' : $db->quoted((string) $value));
        }
        $sets[] = 'date_modified = ' . $db->quoted(TimeDate::getInstance()->nowDb());
        $db->query("UPDATE " . self::TABLE . " SET " . implode(', ', $sets) . " WHERE id = '{$db->quote($this->id)}'");
    }

    /**
     * completes a row that was just added or edited: active when it has no status, the counter of the parent for a counter-based plan without one, then recalculates the schedule and saves it
     * @throws InvalidArgumentException when the cron expression of the plan is invalid
     * @throws Exception when a schedule date cannot be read or the calendar timezone is invalid
     */
    public function recalculate(): void
    {
        if (empty($this->assignment_status)) $this->assignment_status = 'active';
        if (empty($this->maintenancecounter_id) && $this->getPlan()?->trigger_type !== 'time') {
            $this->maintenancecounter_id = $this->findParentCounterId();
        }
        $this->updateSchedule();
        $this->save();
    }

    /**
     * the plan of the assignment, null when it cannot be found
     * @return MaintenancePlan|null
     */
    public function getPlan(): ?MaintenancePlan
    {
        if ($this->plan !== false && $this->plan?->id === $this->maintenanceplan_id) return $this->plan;
        if (empty($this->maintenanceplan_id)) return $this->plan = null;

        /** @var MaintenancePlan|false $plan */
        $plan = BeanFactory::getBean('MaintenancePlans', $this->maintenanceplan_id);
        return $this->plan = $plan ?: null;
    }

    /**
     * uses the given plan for the schedule instead of the stored one, e.g. a plan being saved with a changed rule
     * @param MaintenancePlan $plan
     */
    public function setPlan(MaintenancePlan $plan): void
    {
        $this->plan = $plan;
    }

    /**
     * the schedule of the plan on the record of the assignment, null when the plan cannot be found
     * @return MaintenancePlanSchedule|null
     */
    public function getSchedule(): ?MaintenancePlanSchedule
    {
        $plan = $this->getPlan();
        return $plan ? new MaintenancePlanSchedule($plan, $this) : null;
    }

    /**
     * sets next_date and next_task_date from the rule of the plan and the state of the assignment, the earlier of time and counter for a plan triggered by both, the counter side setting next_task_date only once a reading reached its task value; for a counter-based plan also next_counter_value and forecast_date, counting from the current counter value when there is no last counter value yet; all empty when the plan cannot be found
     * @param DateTimeImmutable|null $after the due date the next time due date follows, the last execution when null
     * @throws InvalidArgumentException when the cron expression is invalid
     * @throws Exception when a schedule date cannot be read or the calendar timezone is invalid
     */
    public function updateSchedule(?DateTimeImmutable $after = null): void
    {
        $schedule = $this->getSchedule();
        $counter = !$schedule || $this->getPlan()->trigger_type === 'time' ? null : $schedule->getCounter();
        if ($counter && ($this->last_counter_value === null || $this->last_counter_value === '')) {
            $this->last_counter_value = (float) $counter->current_value;
        }

        $dueDate = $schedule?->getNextDueDate($after);
        $taskDate = $dueDate ? $schedule->getTaskDate($dueDate) : null;
        $forecast = $schedule ? $schedule->getCounterForecast() : ['nextValue' => null, 'dueDate' => null, 'taskDate' => null, 'isReached' => false];
        if ($forecast['dueDate'] && (!$dueDate || $forecast['dueDate'] < $dueDate)) $dueDate = $forecast['dueDate'];
        # the counter side creates its task when a reading reaches the task value, its forecast only plans the due date
        if ($forecast['isReached'] && (!$taskDate || $forecast['taskDate'] < $taskDate)) $taskDate = $forecast['taskDate'];

        $this->next_date = $dueDate ? $dueDate->format('Y-m-d') : '';
        $this->next_task_date = $taskDate ? TimeDate::getInstance()->asDb($taskDate) : '';
        $this->next_counter_value = $forecast['nextValue'] ?? '';
        $this->forecast_date = $forecast['dueDate'] ? $forecast['dueDate']->format('Y-m-d') : '';
    }

    /**
     * moves the next due date of a plan on a fixed grid (cron, or an interval not counted from the last execution) past the due date a task was just created for, and saves the assignment; a plan counted from its last execution keeps its due date until the task is completed
     * @throws InvalidArgumentException when the cron expression is invalid
     * @throws Exception when a schedule date cannot be read or the calendar timezone is invalid
     */
    public function advanceSchedule(): void
    {
        $plan = $this->getPlan();
        if (!$plan || ($plan->schedule_type !== 'cron' && $plan->maintenance_date_base === 'last')) return;

        $dueDate = !empty($this->next_date) ? new DateTimeImmutable($this->next_date) : null;
        if (!$dueDate) return;

        $this->updateSchedule($dueDate);
        $this->save();
    }

    /**
     * records the completion of a task of the assignment: the execution day as last date, for a counter-based plan the counter value at execution as last counter value, then recalculates the schedule and saves the assignment
     * @param DateTimeImmutable $executionDay
     * @param float|string|null $counterValueDone
     * @throws InvalidArgumentException when the cron expression is invalid
     * @throws Exception when a schedule date cannot be read or the calendar timezone is invalid
     */
    public function registerExecution(DateTimeImmutable $executionDay, float|string|null $counterValueDone): void
    {
        $this->last_date = $executionDay->format('Y-m-d');
        if ($this->getPlan()?->trigger_type !== 'time' && $counterValueDone !== null && $counterValueDone !== '') {
            $this->last_counter_value = (float) $counterValueDone;
        }

        $this->updateSchedule();
        $this->save();
    }

    /**
     * moves the assignment past an occurrence that was skipped without being executed: a plan counted from its last execution continues from the skipped due date, a counter-based plan from the skipped counter value; a plan on a fixed grid moved on already when its task was created
     * @param DateTimeImmutable $dueDay the due date of the skipped occurrence
     * @param float|string|null $counterValueDue the counter value the skipped occurrence was due at
     * @throws InvalidArgumentException when the cron expression is invalid
     * @throws Exception when a schedule date cannot be read or the calendar timezone is invalid
     */
    public function skipOccurrence(DateTimeImmutable $dueDay, float|string|null $counterValueDue): void
    {
        $plan = $this->getPlan();
        if (!$plan) return;

        $isGrid = $plan->schedule_type === 'cron' || $plan->maintenance_date_base !== 'last';
        $isCounterSkipped = $plan->trigger_type !== 'time' && $counterValueDue !== null && $counterValueDue !== '';
        if ($isGrid && !$isCounterSkipped) return;

        if ($isCounterSkipped) $this->last_counter_value = (float) $counterValueDue;
        $this->updateSchedule($isGrid ? null : $dueDay);
        $this->save();
    }

    /**
     * the counter the assignment is triggered by, null when it has none or it cannot be found
     * @return MaintenanceCounter|null
     */
    public function getCounter(): ?MaintenanceCounter
    {
        if (empty($this->maintenancecounter_id)) return null;

        /** @var MaintenanceCounter|false $counter */
        $counter = BeanFactory::getBean('MaintenanceCounters', $this->maintenancecounter_id);
        return $counter ?: null;
    }

    /**
     * whether the assignment has a task that is neither completed nor cancelled, its own or a combined one covering it
     * @return bool
     */
    public function hasOpenTask(): bool
    {
        $db = DBManagerFactory::getInstance();
        $id = $db->quote((string) $this->id);
        $result = $db->limitQuery("SELECT id FROM maintenancetasks WHERE deleted = 0 AND (maintenanceplanassignment_id = '{$id}' "
            . "OR id IN (SELECT maintenancetask_id FROM maintenancetasks_maintenanceplanassignments WHERE deleted = 0 AND maintenanceplanassignment_id = '{$id}')) "
            . "AND " . MaintenanceTask::getOpenCondition(), 0, 1);
        return (bool) $db->fetchByAssoc($result);
    }

    /**
     * takes the state fields of the given data, leaving every other field of the assignment unchanged
     * @param array<string, string|int|float|null> $data
     */
    public function applyStateFields(array $data): void
    {
        foreach (self::STATE_FIELDS as $field) {
            if (array_key_exists($field, $data)) $this->$field = $data[$field] === null ? null : (string) $data[$field];
        }
    }

    /**
     * the state of the assignment as returned by the routes, with the name of its plan
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        $data = get_object_vars($this);
        unset($data['plan']);
        $data['maintenanceplan_name'] = $this->getPlan()?->name;
        return $data;
    }

    /**
     * the active counter of the parent with the earliest name, null when it has none
     * @return string|null
     */
    private function findParentCounterId(): ?string
    {
        if (empty($this->parent_type) || empty($this->parent_id)) return null;

        $db = DBManagerFactory::getInstance();
        $result = $db->limitQuery("SELECT id FROM maintenancecounters WHERE deleted = 0 AND is_active = 1 "
            . "AND parent_type = '{$db->quote($this->parent_type)}' AND parent_id = '{$db->quote($this->parent_id)}' ORDER BY name", 0, 1);
        $row = $db->fetchByAssoc($result);
        return $row ? $row['id'] : null;
    }
}
