<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenancePlans;

use DateTime;
use DateTimeZone;
use Exception;
use InvalidArgumentException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\MaintenanceTasks\MaintenanceNotifier;
use SpiceCRM\modules\MaintenanceTasks\MaintenanceTask;
use SpiceCRM\modules\ServiceCalendars\ServiceCalendar;

/**
 * creates the maintenance tasks of plan assignments whose task creation date has been reached, and tasks scheduled by hand
 */
class MaintenanceTaskGenerator
{
    /**
     * the status values of a parent that no longer gets maintenance tasks, per parent module and status field
     */
    private const INACTIVE_PARENT_STATUSES = [
        'CompanyCodeAssets' => ['status' => ['retired', 'disposed']],
        'ServiceEquipments' => ['equipment_status' => ['inactive']],
    ];

    /**
     * the fields of the default templates that are never copied from a plan to its task or from a plan step to a task step
     */
    private const SYSTEM_FIELDS = ['id', 'deleted', 'date_entered', 'date_modified', 'date_indexed', 'created_by', 'modified_user_id', 'tags', 'summary_text'];

    /**
     * how many busy slots of the same parent the slot proposal steps over before it gives up
     */
    private const MAX_SLOT_ATTEMPTS = 50;

    /**
     * the execution rules a combined task takes over from every plan it covers
     */
    private const COMBINED_RULES = ['requires_release', 'requires_evidence', 'requires_signoff', 'takes_asset_offline'];

    /**
     * creates the task of every active assignment of an active plan whose task creation date has passed and that has no open task
     * @return int the number of tasks created
     * @throws InvalidArgumentException when the cron expression of a plan is invalid
     * @throws Exception when a schedule date cannot be read, a calendar timezone is invalid or a notification cannot be saved
     */
    public function generateDueTasks(): int
    {
        $db = DBManagerFactory::getInstance();
        $now = TimeDate::getInstance()->nowDb();
        $result = $db->query("SELECT a.* FROM maintenanceplanassignments a INNER JOIN maintenanceplans p ON p.id = a.maintenanceplan_id AND p.deleted = 0 "
            . "WHERE a.deleted = 0 AND a.assignment_status = 'active' AND p.plan_status = 'active' "
            . "AND a.next_task_date IS NOT NULL AND a.next_task_date <= '{$db->quote($now)}'");

        $created = 0;
        while ($row = $db->fetchByAssoc($result, false)) {
            if ($this->generateIfDue(MaintenancePlanAssignment::fromRow($row))) $created++;
        }
        return $created;
    }

    /**
     * creates the task of an assignment when it and its plan are active, its task creation date has passed, its asset or equipment is active and it has no open task; adds the plan to an open task of the same asset instead when both are due within their combination windows
     * @param MaintenancePlanAssignment $assignment
     * @return SpiceBean|null the task created or combined with, null when none was due
     * @throws InvalidArgumentException when the cron expression of the plan is invalid
     * @throws Exception when a schedule date cannot be read, a calendar timezone is invalid or a notification cannot be saved
     */
    public function generateIfDue(MaintenancePlanAssignment $assignment): ?SpiceBean
    {
        $plan = $assignment->getPlan();
        if (!$plan || $plan->plan_status !== 'active' || $assignment->assignment_status !== 'active') return null;
        if (empty($assignment->next_task_date) || empty($assignment->next_date)) return null;
        if ($assignment->next_task_date > TimeDate::getInstance()->nowDb() || $assignment->hasOpenTask()) return null;

        $parent = BeanFactory::getBean($assignment->parent_type, $assignment->parent_id);
        if (!$parent || !$this->isParentActive($parent)) return null;

        $combinableTask = $this->findCombinableTask($assignment);
        if ($combinableTask) {
            $this->combine($combinableTask, $assignment);
            $assignment->advanceSchedule();
            return $combinableTask;
        }

        $schedule = $assignment->getSchedule();
        $calendar = $schedule->getServiceCalendar();
        $task = $this->createTask($assignment, $parent, $this->getDueDateTime($assignment->next_date, $calendar), $calendar);
        $task->trigger_reason = $schedule->getCounterForecast()['isReached'] ? 'counter' : 'time';
        $task->counter_value_due = $plan->trigger_type !== 'time' ? $assignment->next_counter_value : '';
        $task->save();
        if ($task instanceof MaintenanceTask) (new MaintenanceNotifier())->notifyCreated($task);

        $assignment->advanceSchedule();
        return $task;
    }

    /**
     * creates a task of a plan for the given asset or equipment on the given date, apart from the schedule of the plan: the assignment keeps its next dates
     * @param MaintenancePlan $plan
     * @param SpiceBean $parent the asset or equipment the task is for
     * @param string $datePlanned the due date and time, UTC, Y-m-d H:i:s
     * @return SpiceBean the task created
     * @throws InvalidArgumentException when the plan is not active, not assigned to the parent, or the parent no longer gets maintenance tasks
     * @throws Exception when a calendar timezone is invalid or a notification cannot be saved
     */
    public function scheduleTask(MaintenancePlan $plan, SpiceBean $parent, string $datePlanned): SpiceBean
    {
        if ($plan->plan_status !== 'active') {
            throw new InvalidArgumentException('MSG_MAINTENANCE_PLAN_NOT_ACTIVE');
        }
        $assignment = $this->findAssignment($plan, $parent);
        if (!$assignment) {
            throw new InvalidArgumentException('MSG_MAINTENANCE_PLAN_NOT_LINKED');
        }
        if (!$this->isParentActive($parent)) {
            throw new InvalidArgumentException('MSG_MAINTENANCE_PARENT_NOT_ACTIVE');
        }

        $task = $this->createTask($assignment, $parent, $datePlanned, $assignment->getSchedule()->getServiceCalendar());
        $task->trigger_reason = '';
        $task->counter_value_due = '';
        $task->save();
        if ($task instanceof MaintenanceTask) (new MaintenanceNotifier())->notifyCreated($task);
        return $task;
    }

    /**
     * the active assignment of a plan to an asset or equipment, null when the plan is not assigned to it
     * @param MaintenancePlan $plan
     * @param SpiceBean $parent
     * @return MaintenancePlanAssignment|null
     */
    private function findAssignment(MaintenancePlan $plan, SpiceBean $parent): ?MaintenancePlanAssignment
    {
        foreach ($plan->getAssignments() as $assignment) {
            if ($assignment->parent_type === $parent->_module && $assignment->parent_id === $parent->id && $assignment->assignment_status === 'active') {
                $assignment->setPlan($plan);
                return $assignment;
            }
        }
        return null;
    }

    /**
     * creates a planned task of an assignment for its asset or equipment with the steps and the responsible of the plan and a proposed slot in the service calendar; the caller sets the trigger fields, saves it again and notifies
     * @param MaintenancePlanAssignment $assignment
     * @param SpiceBean $parent the asset or equipment of the assignment
     * @param string $datePlanned the due date and time, UTC, Y-m-d H:i:s
     * @param ServiceCalendar|null $calendar
     * @return SpiceBean
     * @throws Exception when the calendar timezone is invalid
     */
    private function createTask(MaintenancePlanAssignment $assignment, SpiceBean $parent, string $datePlanned, ?ServiceCalendar $calendar): SpiceBean
    {
        $plan = $assignment->getPlan();
        $task = BeanFactory::newBean('MaintenanceTasks');
        $this->copyCommonFields($plan, $task);
        $task->name = mb_substr((string) $plan->name, 0, 50);
        $task->maintenanceplan_id = $plan->id;
        $task->maintenanceplanassignment_id = $assignment->id;
        $task->maintenancecounter_id = $assignment->maintenancecounter_id ?? '';
        $task->parent_type = $parent->_module;
        $task->parent_id = $parent->id;
        $task->status = 'planned';
        $task->date_planned = $datePlanned;
        $task->execution_type = $plan->performer_type;
        $task->servicecalendar_id = $calendar?->id ?? '';
        $task->assigned_user_id = $this->getLeadUserId($plan) ?? $task->assigned_user_id;
        $this->proposeSlot($task, $plan, $calendar);
        $task->save();

        $this->copySteps($plan, $task, 0);
        return $task;
    }

    /**
     * adds the plan of an assignment to a task created for another plan of the same asset or equipment: links the assignment, appends the steps of the plan and takes over its stricter execution rules; the schedule of the assignment is left to the caller
     * @param MaintenanceTask $task
     * @param MaintenancePlanAssignment $assignment
     * @throws Exception when the task cannot be saved
     */
    public function combine(MaintenanceTask $task, MaintenancePlanAssignment $assignment): void
    {
        $plan = $assignment->getPlan();
        if (!$plan || $assignment->id === $task->maintenanceplanassignment_id) return;

        $db = DBManagerFactory::getInstance();
        $db->insertQuery('maintenancetasks_maintenanceplanassignments', ['id' => SpiceUtils::createGuid(), 'maintenancetask_id' => $task->id,
            'maintenanceplanassignment_id' => $assignment->id, 'deleted' => 0, 'date_modified' => TimeDate::getInstance()->nowDb()]);
        foreach (self::COMBINED_RULES as $rule) {
            if (!empty($plan->$rule)) $task->$rule = 1;
        }
        $task->save();
        $this->copySteps($plan, $task, $this->getLastStepSequence($task));
    }

    /**
     * the assignments of the asset or equipment of a task whose plan can be added to it by hand: active with an active plan, not yet covered by the task, without an open task of their own and carried out the same way
     * @param MaintenanceTask $task
     * @return MaintenancePlanAssignment[]
     */
    public function getAddableAssignments(MaintenanceTask $task): array
    {
        $coveredIds = array_merge([$task->maintenanceplanassignment_id], array_map(fn($assignment) => $assignment->id, $task->getCombinedAssignments()));
        $addable = [];
        foreach (MaintenancePlanAssignment::forParent((string) $task->parent_type, (string) $task->parent_id) as $assignment) {
            if ($assignment->assignment_status !== 'active' || in_array($assignment->id, $coveredIds, true)) continue;
            $plan = $assignment->getPlan();
            if (!$plan || $plan->plan_status !== 'active' || !$this->isSameExecution($task, $plan) || $assignment->hasOpenTask()) continue;
            $addable[] = $assignment;
        }
        return $addable;
    }

    /**
     * takes the plan of an assignment out of a combined task: unlinks it, removes its steps, recalculates the execution rules of the task, and creates a task of its own for it on the planned date of the combined task
     * @param MaintenanceTask $task
     * @param MaintenancePlanAssignment $assignment
     * @return SpiceBean the new task of the plan
     * @throws Exception when a task cannot be saved
     */
    public function separate(MaintenanceTask $task, MaintenancePlanAssignment $assignment): SpiceBean
    {
        $db = DBManagerFactory::getInstance();
        $db->query("UPDATE maintenancetasks_maintenanceplanassignments SET deleted = 1, date_modified = " . $db->quoted(TimeDate::getInstance()->nowDb())
            . " WHERE maintenancetask_id = '{$db->quote($task->id)}' AND maintenanceplanassignment_id = '{$db->quote($assignment->id)}'");
        foreach ($task->get_linked_beans('maintenancetasksteps') as $step) {
            if ($step->maintenanceplan_id === $assignment->maintenanceplan_id) $step->mark_deleted($step->id);
        }
        $this->applyRulesOfPlans($task);
        $task->save();

        $parent = BeanFactory::getBean($task->parent_type, $task->parent_id);
        $newTask = $this->createTask($assignment, $parent, (string) $task->date_planned, $assignment->getSchedule()->getServiceCalendar());
        $newTask->trigger_reason = '';
        $newTask->counter_value_due = '';
        $newTask->save();
        if ($newTask instanceof MaintenanceTask) (new MaintenanceNotifier())->notifyCreated($newTask);
        return $newTask;
    }

    /**
     * sets the execution rules of a task to the strictest of the plans it covers, its own and the combined ones
     * @param MaintenanceTask $task
     */
    private function applyRulesOfPlans(MaintenanceTask $task): void
    {
        $plans = array_filter(array_merge([$task->getPlan()], array_map(fn($assignment) => $assignment->getPlan(), $task->getCombinedAssignments())));
        foreach (self::COMBINED_RULES as $rule) {
            $task->$rule = array_filter($plans, fn($plan) => !empty($plan->$rule)) ? 1 : 0;
        }
    }

    /**
     * the open task of another plan of the same asset or equipment the plan of an assignment can be added to: not started yet, the same kind of execution and, for external work, the same resource, due within the combination windows of both plans; the closest one when there are several
     * @param MaintenancePlanAssignment $assignment
     * @return MaintenanceTask|null
     * @throws Exception when the due date cannot be read
     */
    private function findCombinableTask(MaintenancePlanAssignment $assignment): ?MaintenanceTask
    {
        $plan = $assignment->getPlan();
        if (!$plan || !is_numeric($plan->combination_window)) return null;

        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT id FROM maintenancetasks WHERE deleted = 0 AND parent_type = '{$db->quote($assignment->parent_type)}' "
            . "AND parent_id = '{$db->quote($assignment->parent_id)}' AND status IN ('planned', 'deferred') AND date_started IS NULL "
            . "AND maintenanceplanassignment_id IS NOT NULL AND maintenanceplanassignment_id != '{$db->quote($assignment->id)}'");
        $dueDay = new DateTime($assignment->next_date);
        $closest = null;
        $closestDistance = null;
        while ($row = $db->fetchByAssoc($result)) {
            /** @var MaintenanceTask|false $task */
            $task = BeanFactory::getBean('MaintenanceTasks', $row['id']);
            $taskPlan = $task ? $task->getPlan() : null;
            if (!$taskPlan || !is_numeric($taskPlan->combination_window) || !$this->isSameExecution($task, $plan)) continue;

            $distance = (int) $dueDay->diff(new DateTime(substr((string) $task->date_planned, 0, 10)))->days;
            if ($distance > min((int) $plan->combination_window, (int) $taskPlan->combination_window)) continue;
            if ($closestDistance === null || $distance < $closestDistance) {
                $closest = $task;
                $closestDistance = $distance;
            }
        }
        return $closest;
    }

    /**
     * whether a plan is carried out the same way as a task: the same performer type and, for external work, the same resource
     * @param MaintenanceTask $task
     * @param MaintenancePlan $plan
     * @return bool
     */
    private function isSameExecution(MaintenanceTask $task, MaintenancePlan $plan): bool
    {
        if ($task->execution_type !== $plan->performer_type) return false;
        return $plan->performer_type !== 'external' || ($task->resource_type === $plan->resource_type && $task->resource_id === $plan->resource_id);
    }

    /**
     * the highest step sequence of a task, 0 when it has no steps
     * @param SpiceBean $task
     * @return int
     */
    private function getLastStepSequence(SpiceBean $task): int
    {
        $db = DBManagerFactory::getInstance();
        $row = $db->fetchByAssoc($db->limitQuery("SELECT sequence FROM maintenancetasksteps WHERE deleted = 0 "
            . "AND maintenancetask_id = '{$db->quote($task->id)}' ORDER BY sequence DESC", 0, 1));
        return (int) ($row['sequence'] ?? 0);
    }

    /**
     * whether the parent of a plan still gets maintenance tasks, i.e. it is not retired, disposed or deactivated
     * @param SpiceBean $parent
     * @return bool
     */
    private function isParentActive(SpiceBean $parent): bool
    {
        foreach (self::INACTIVE_PARENT_STATUSES[$parent->_module] ?? [] as $field => $inactiveValues) {
            if (in_array($parent->$field, $inactiveValues, true)) return false;
        }
        return true;
    }

    /**
     * copies the values of every database field the source and the target module share, except the system fields; empty values stay empty
     * @param SpiceBean $source
     * @param SpiceBean $target
     */
    private function copyCommonFields(SpiceBean $source, SpiceBean $target): void
    {
        foreach ($source->field_defs as $name => $definition) {
            if (in_array($name, self::SYSTEM_FIELDS, true) || ($definition['source'] ?? '') === 'non-db') continue;

            $targetDefinition = $target->field_defs[$name] ?? null;
            if (!$targetDefinition || ($targetDefinition['source'] ?? '') === 'non-db') continue;

            # an empty value stays empty: saved as '' a number field would become 0
            $target->$name = $source->$name === '' ? null : $source->$name;
        }
    }

    /**
     * the start of the due day in the time zone of the service calendar, else of the user, in UTC database format
     * @param string $dueDate Y-m-d
     * @param ServiceCalendar|null $calendar
     * @return string
     * @throws Exception when the timezone is invalid
     */
    private function getDueDateTime(string $dueDate, ?ServiceCalendar $calendar): string
    {
        $timezone = new DateTimeZone(($calendar?->timezone ?: TimeDate::userTimezone()) ?: 'UTC');
        $dueDateTime = (new DateTime($dueDate, $timezone))->setTimezone(new DateTimeZone('UTC'));
        return TimeDate::getInstance()->asDb($dueDateTime);
    }

    /**
     * the user of the responsible employee of the plan; null when the responsible is no employee or has no user
     * @param MaintenancePlan $plan
     * @return string|null
     */
    private function getLeadUserId(MaintenancePlan $plan): ?string
    {
        if ($plan->resource_type !== 'Employees' || empty($plan->resource_id)) return null;

        $db = DBManagerFactory::getInstance();
        $employeeId = $plan->resource_id;

        $userId = $db->getOne("SELECT id FROM users WHERE deleted = 0 AND parent_id = '{$db->quote($employeeId)}'");
        return $userId ?: null;
    }

    /**
     * sets the planned duration of a task from the estimated duration of its plan, and proposes the first slot in the service calendar from now on that does not overlap another open task of the same parent; no slot without a calendar
     * @param SpiceBean $task
     * @param MaintenancePlan $plan
     * @param ServiceCalendar|null $calendar
     * @throws Exception when the calendar timezone is invalid
     */
    private function proposeSlot(SpiceBean $task, MaintenancePlan $plan, ?ServiceCalendar $calendar): void
    {
        $duration = max(0, (float) $plan->estimated_duration);
        $isDays = in_array($plan->estimated_duration_unit, ['d', 'wd'], true);
        if (!$isDays && $duration > 0) $task->planned_duration = $duration;
        if (!$calendar) return;

        $start = $calendar->getNextWorkingStartTime(new DateTime('now', new DateTimeZone('UTC')));
        for ($attempt = 0; $attempt < self::MAX_SLOT_ATTEMPTS; $attempt++) {
            $end = $this->addDuration($calendar, $start, $duration, $isDays);
            $busyUntil = $this->getBusyUntil($task, $start, $end);
            if (!$busyUntil) break;

            $start = $calendar->getNextWorkingStartTime($busyUntil);
        }

        $timeDate = TimeDate::getInstance();
        $task->date_scheduled_start = $timeDate->asDb($start);
        $task->date_scheduled_end = $timeDate->asDb($end);
        if ($isDays && $duration > 0) $task->planned_duration = round($duration * $calendar->getWorkingSeconds($start) / 3600, 2);
    }

    /**
     * the end of a slot of the given duration in working hours or working days of the calendar
     * @param ServiceCalendar $calendar
     * @param DateTime $start
     * @param float $duration
     * @param bool $isDays
     * @return DateTime in UTC
     * @throws Exception when the calendar timezone is invalid
     */
    private function addDuration(ServiceCalendar $calendar, DateTime $start, float $duration, bool $isDays): DateTime
    {
        if ($duration <= 0) return (clone $start)->setTimezone(new DateTimeZone('UTC'));
        if ($isDays) return $calendar->addNWorkingDays($start, (int) ceil($duration));

        return $calendar->addNWorkingHours($start, round($duration * 60) / 60);
    }

    /**
     * the latest end of the other open tasks of the parent of a task whose scheduled slot overlaps the given slot; null when none overlaps
     * @param SpiceBean $task
     * @param DateTime $start
     * @param DateTime $end
     * @return DateTime|null in UTC
     * @throws Exception when a stored date cannot be read
     */
    private function getBusyUntil(SpiceBean $task, DateTime $start, DateTime $end): ?DateTime
    {
        $db = DBManagerFactory::getInstance();
        $timeDate = TimeDate::getInstance();
        $busyUntil = $db->getOne("SELECT date_scheduled_end FROM maintenancetasks WHERE deleted = 0 "
            . "AND parent_type = '{$db->quote($task->parent_type)}' AND parent_id = '{$db->quote($task->parent_id)}' "
            . "AND " . MaintenanceTask::getOpenCondition() . " "
            . "AND date_scheduled_start < '{$db->quote($timeDate->asDb($end))}' AND date_scheduled_end > '{$db->quote($timeDate->asDb($start))}' "
            . "ORDER BY date_scheduled_end DESC");
        return $busyUntil ? new DateTime($busyUntil, new DateTimeZone('UTC')) : null;
    }

    /**
     * copies the steps of the plan to the task, each linked to the plan step and the plan it comes from, numbered on after the given sequence
     * @param MaintenancePlan $plan
     * @param SpiceBean $task
     * @param int $lastSequence the sequence the steps are numbered on from, 0 for a new task
     */
    private function copySteps(MaintenancePlan $plan, SpiceBean $task, int $lastSequence): void
    {
        foreach ($plan->get_linked_beans('maintenanceplansteps', null, ['sequence' => 'ASC']) as $planStep) {
            $taskStep = BeanFactory::newBean('MaintenanceTaskSteps');
            $this->copyCommonFields($planStep, $taskStep);
            $taskStep->sequence = $lastSequence + (int) $planStep->sequence;
            $taskStep->maintenancetask_id = $task->id;
            $taskStep->maintenanceplanstep_id = $planStep->id;
            $taskStep->maintenanceplan_id = $plan->id;
            $taskStep->assigned_user_id = $task->assigned_user_id;
            $taskStep->save();
        }
    }
}
