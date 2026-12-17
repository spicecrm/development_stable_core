<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenancePlans;

use Exception;
use InvalidArgumentException;
use SpiceCRM\includes\SpiceBeans\SpiceBean;

/**
 * a maintenance plan: the rule when and how assets and service equipment are maintained; each asset or equipment it applies to has an assignment with its own schedule state
 */
class MaintenancePlan extends SpiceBean
{
    /**
     * the fields of the rule the next dates of the assignments are calculated from
     */
    private const RULE_FIELDS = ['trigger_type', 'schedule_type', 'interval_count', 'interval_unit', 'cron_interval', 'maintenance_date_base',
        'valid_from', 'valid_until', 'leadtime_duration', 'leadtime_unit', 'servicecalendar_id', 'counter_interval', 'counter_leadtime'];

    public $trigger_type;
    public $schedule_type;
    public $interval_count;
    public $interval_unit;
    public $cron_interval;
    public $maintenance_date_base;
    public $valid_from;
    public $valid_until;
    public $leadtime_duration;
    public $leadtime_unit;
    public $servicecalendar_id;
    public $counter_interval;
    public $counter_leadtime;
    public $plan_status;
    public $estimated_duration;
    public $estimated_duration_unit;
    public $resource_type;
    public $resource_id;
    public $performer_type;

    /**
     * saves the plan with the performer type of its responsible resource, recalculating the next dates of its assignments when a rule field changed
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the plan
     * @throws InvalidArgumentException when the cron expression is invalid
     * @throws Exception when a schedule date cannot be read or the calendar timezone is invalid
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        $this->performer_type = self::getPerformerType($this->resource_type);
        $isRuleChanged = $this->isRuleChanged();
        $id = parent::save($check_notify, $fts_index_bean);
        if ($isRuleChanged) $this->updateAssignmentSchedules();

        return $id;
    }

    /**
     * how a plan or task with the given responsible resource is performed: external by an account, internal otherwise
     * @param string|null $resourceType the module of the responsible resource
     * @return string
     */
    public static function getPerformerType(?string $resourceType): string
    {
        return $resourceType === 'Accounts' ? 'external' : 'internal';
    }

    /**
     * the assignments of the plan to assets and service equipment
     * @return MaintenancePlanAssignment[]
     */
    public function getAssignments(): array
    {
        return MaintenancePlanAssignment::forPlan((string) $this->id);
    }

    /**
     * recalculates and saves the next dates of every assignment of the plan with the current rule
     * @throws InvalidArgumentException when the cron expression is invalid
     * @throws Exception when a schedule date cannot be read or the calendar timezone is invalid
     */
    private function updateAssignmentSchedules(): void
    {
        foreach ($this->getAssignments() as $assignment) {
            $assignment->setPlan($this);
            $assignment->updateSchedule();
            $assignment->save();
        }
    }

    /**
     * whether the plan is stored already and one of its rule fields differs from the stored record
     * @return bool
     */
    private function isRuleChanged(): bool
    {
        if (empty($this->fetched_row)) return false;

        foreach (self::RULE_FIELDS as $field) {
            if ((string) $this->$field !== (string) ($this->fetched_row[$field] ?? '')) return true;
        }
        return false;
    }
}
