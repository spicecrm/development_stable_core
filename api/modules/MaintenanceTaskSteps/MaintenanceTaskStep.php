<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceTaskSteps;

use Exception;
use InvalidArgumentException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\MaintenanceCounterReadings\MaintenanceCounterReading;
use SpiceCRM\modules\MaintenanceTasks\MaintenanceTask;

/**
 * a step of a maintenance task with the result the performer recorded
 */
class MaintenanceTaskStep extends SpiceBean
{
    public $maintenancetask_id;
    public $step_type;
    public $is_required;
    public $allow_not_applicable;
    public $min_value;
    public $max_value;
    public $maintenancecounter_id;
    public $result_check;
    public $result_value;
    public $result_text;
    public $is_finding;
    public $comment;
    public $date_performed;

    /**
     * saves the step, marking it as finding when its result is not OK or out of range, and records the reading of a counter reading step on its counter
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the step
     * @throws ForbiddenException when its task is completed
     * @throws UnprocessableContentException when the counter reading is lower than the previous reading of the counter
     * @throws InvalidArgumentException when the cron expression of a plan on the counter is invalid
     * @throws Exception when a schedule date cannot be read or a calendar timezone is invalid
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        if ($this->isTaskLocked()) {
            $exception = new ForbiddenException('The steps of a completed maintenance task cannot be changed. Reopen the task first.');
            $exception->setLbl('MSG_MAINTENANCE_TASK_LOCKED');
            throw $exception;
        }

        $this->is_finding = $this->isFinding() ? 1 : 0;
        if ($this->isAnswered() && empty($this->date_performed)) $this->date_performed = TimeDate::getInstance()->nowDb();

        $id = parent::save($check_notify, $fts_index_bean);
        $this->recordCounterReading();
        return $id;
    }

    /**
     * denies changing, deleting and adding or removing files of the step while its task is completed, also for administrators; everything else as for any record
     * @param string $view
     * @param bool|string $is_owner
     * @param array|null $changes
     * @return bool
     */
    public function ACLAccess($view, $is_owner = 'not_set', ?array $changes = null)
    {
        if (in_array(strtolower((string) $view), ['edit', 'save', 'editview', 'popupeditview', 'delete', 'manageattachments']) && $this->isTaskLocked()) {
            return false;
        }

        return parent::ACLAccess($view, $is_owner, $changes);
    }

    /**
     * keeps an empty value and empty range limits empty in the REST array instead of 0, so an unanswered measurement is told from a reading of 0
     * @param array $beanDataArray
     * @return array
     */
    public function mapToRestArray($beanDataArray)
    {
        foreach (['result_value', 'min_value', 'max_value'] as $field) {
            if (array_key_exists($field, $beanDataArray) && ($this->$field === null || $this->$field === '')) $beanDataArray[$field] = null;
        }
        return $beanDataArray;
    }

    /**
     * whether the result of the step is not OK, or a measurement outside its range
     * @return bool
     */
    public function isFinding(): bool
    {
        if ($this->isNotOk()) return true;
        if ($this->step_type !== 'measurement' || !$this->hasValue()) return false;

        $value = (float) $this->result_value;
        return ($this->hasLimit($this->min_value) && $value < (float) $this->min_value) || ($this->hasLimit($this->max_value) && $value > (float) $this->max_value);
    }

    /**
     * whether the step has a result for its type; not applicable counts as a result
     * @return bool
     */
    public function isAnswered(): bool
    {
        if ($this->isNotApplicable()) return true;

        return match ($this->step_type) {
            'measurement', 'counter_reading' => $this->hasValue(),
            'text' => !empty(trim((string) $this->result_text)),
            'confirmation' => $this->result_check === 'ok',
            'attachment' => !empty($this->id) && SpiceAttachments::getAttachmentsCount('MaintenanceTaskSteps', $this->id) > 0,
            default => !empty($this->result_check),
        };
    }

    /**
     * whether the result of the step is not OK
     * @return bool
     */
    public function isNotOk(): bool
    {
        return $this->result_check === 'not_ok';
    }

    /**
     * whether the step is marked as not applicable
     * @return bool
     */
    public function isNotApplicable(): bool
    {
        return $this->result_check === 'na';
    }

    /**
     * whether the step records a counter reading
     * @return bool
     */
    public function isCounterReading(): bool
    {
        return $this->step_type === 'counter_reading';
    }

    /**
     * whether a numeric result was entered
     * @return bool
     */
    private function hasValue(): bool
    {
        return $this->result_value !== null && $this->result_value !== '';
    }

    /**
     * whether a range limit is set
     * @param float|string|null $limit
     * @return bool
     */
    private function hasLimit(float|string|null $limit): bool
    {
        return $limit !== null && $limit !== '';
    }

    /**
     * whether the task of the step is completed
     * @return bool
     */
    private function isTaskLocked(): bool
    {
        if (empty($this->maintenancetask_id)) return false;

        /** @var MaintenanceTask|false $task */
        $task = BeanFactory::getBean('MaintenanceTasks', $this->maintenancetask_id);
        return $task && $task->isLocked();
    }

    /**
     * creates or updates the counter reading of a counter reading step with a value, dated when the step was performed
     * @throws UnprocessableContentException when the reading is lower than the previous reading of the counter
     * @throws InvalidArgumentException when the cron expression of a plan on the counter is invalid
     * @throws Exception when a schedule date cannot be read or a calendar timezone is invalid
     */
    private function recordCounterReading(): void
    {
        if (!$this->isCounterReading() || !$this->hasValue() || empty($this->maintenancecounter_id)) return;

        $db = DBManagerFactory::getInstance();
        $readingId = $db->getOne("SELECT id FROM maintenancecounterreadings WHERE deleted = 0 AND maintenancetaskstep_id = '{$db->quote($this->id)}'");

        /** @var MaintenanceCounterReading $reading */
        $reading = $readingId ? BeanFactory::getBean('MaintenanceCounterReadings', $readingId) : BeanFactory::newBean('MaintenanceCounterReadings');
        $reading->maintenancecounter_id = $this->maintenancecounter_id;
        $reading->maintenancetaskstep_id = $this->id;
        $reading->reading_value = $this->result_value;
        $reading->date_reading = $this->date_performed;
        $reading->source = 'task_step';
        $reading->save();
    }
}
