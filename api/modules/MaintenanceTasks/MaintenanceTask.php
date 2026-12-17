<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceTasks;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use InvalidArgumentException;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\MaintenancePlans\MaintenancePlanAssignment;
use SpiceCRM\modules\MaintenancePlans\MaintenancePlan;
use SpiceCRM\modules\MaintenancePlans\MaintenanceTaskGenerator;

/**
 * a maintenance task of an asset or a service equipment, moved through its lifecycle by its actions
 */
class MaintenanceTask extends SpiceBean
{
    /**
     * the statuses each action is possible in
     */
    public const ACTION_STATUSES = [
        'schedule' => ['planned', 'deferred'],
        'unschedule' => ['planned', 'deferred'],
        'release' => ['planned', 'deferred'],
        'start' => ['planned', 'deferred'],
        'pause' => ['in_progress'],
        'resume' => ['paused'],
        'defer' => ['planned', 'deferred'],
        'skipplan' => ['planned', 'in_progress', 'deferred'],
        'sign' => ['in_progress', 'paused'],
        'complete' => ['in_progress'],
        'cancel' => ['planned', 'deferred'],
        'reopen' => ['completed'],
    ];

    /**
     * the statuses of a task that is done with
     */
    public const CLOSED_STATUSES = ['completed', 'cancelled'];

    public $status;
    public $maintenanceplan_id;
    public $maintenanceplanassignment_id;
    public $trigger_reason;
    public $resource_type;
    public $resource_id;
    public $parent_type;
    public $parent_id;
    public $date_planned;
    public $date_scheduled_start;
    public $date_scheduled_end;
    public $planned_duration;
    public $date_started;
    public $date_completed;
    public $requires_release;
    public $date_released;
    public $released_by_user_id;
    public $takes_asset_offline;
    public $pause_reason;
    public $deferral_reason;
    public $cancellation_reason;
    public $reopen_reason;
    public $counter_value_due;
    public $counter_value_done;
    public $followup_of_id;
    public $result;
    public $signature;
    public $signed_by_user_id;
    public $date_signed;

    /**
     * whether the next save may change a completed task, set by the actions that complete or reopen it
     */
    private bool $isUnlocked = false;

    /**
     * saves the task with the execution type of its responsible resource; a completed task can only be changed by reopening it
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the task
     * @throws ForbiddenException when the task is completed
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        if (!$this->isUnlocked && $this->isLocked()) {
            $exception = new ForbiddenException('A completed maintenance task cannot be changed. Reopen it first.');
            $exception->setLbl('MSG_MAINTENANCE_TASK_LOCKED');
            throw $exception;
        }

        $this->isUnlocked = false;
        $this->execution_type = MaintenancePlan::getPerformerType($this->resource_type);
        return parent::save($check_notify, $fts_index_bean);
    }

    /**
     * whether the stored task is completed and therefore read-only
     * @return bool
     */
    public function isLocked(): bool
    {
        return ($this->fetched_row['status'] ?? '') === 'completed';
    }

    /**
     * sets or moves the execution slot of the task; the end defaults to the start plus the planned duration
     * @param string $start UTC, database format
     * @param string|null $end UTC, database format
     * @throws UnprocessableContentException when the task is not planned or deferred, or the end is before the start
     * @throws ForbiddenException when the task is completed
     * @throws Exception when a date cannot be read or a notification cannot be saved
     */
    public function schedule(string $start, ?string $end): void
    {
        $this->checkAction('schedule');
        if (empty($end)) {
            $minutes = (int) round((float) $this->planned_duration * 60);
            $end = TimeDate::getInstance()->asDb((new DateTime($start, new DateTimeZone('UTC')))->modify("+{$minutes} minutes"));
        }
        if ($end < $start) {
            throw $this->unprocessable('The end of the slot is before its start.', 'MSG_MAINTENANCE_SLOT_END_BEFORE_START');
        }

        $this->date_scheduled_start = $start;
        $this->date_scheduled_end = $end;
        $this->save();
        (new MaintenanceNotifier())->notifyScheduled($this);
    }

    /**
     * takes the task out of its slot, back into the backlog of the planner
     * @throws UnprocessableContentException when the task is not planned or deferred
     * @throws ForbiddenException when the task is completed
     */
    public function unschedule(): void
    {
        $this->checkAction('unschedule');
        $this->date_scheduled_start = '';
        $this->date_scheduled_end = '';
        $this->save();
    }

    /**
     * releases a task that requires a release, recording the current user and time
     * @throws UnprocessableContentException when the task is not planned or deferred
     * @throws ForbiddenException when the task is completed
     */
    public function release(): void
    {
        $this->checkAction('release');
        $this->released_by_user_id = AuthenticationController::getInstance()->getCurrentUser()->id;
        $this->date_released = TimeDate::getInstance()->nowDb();
        $this->save();
    }

    /**
     * starts the task and takes its parent offline when the task requires it
     * @throws UnprocessableContentException when the task is not planned or deferred, or still needs a release
     * @throws ForbiddenException when the task is completed
     */
    public function start(): void
    {
        $this->checkAction('start');
        if (!empty($this->requires_release) && empty($this->date_released)) {
            throw $this->unprocessable('The task has to be released before it can be started.', 'MSG_MAINTENANCE_RELEASE_REQUIRED');
        }

        $this->status = 'in_progress';
        if (empty($this->date_started)) $this->date_started = TimeDate::getInstance()->nowDb();
        $this->save();

        if (!empty($this->takes_asset_offline)) (new MaintenanceParentState($this->parent_type, $this->parent_id))->takeOffline();
    }

    /**
     * interrupts the task with a reason, keeping the step results entered so far
     * @param string|null $reason
     * @throws UnprocessableContentException when the task is not in progress or the reason is missing
     * @throws ForbiddenException when the task is completed
     */
    public function pause(?string $reason): void
    {
        $this->checkAction('pause');
        $this->pause_reason = $this->requireReason($reason);
        $this->status = 'paused';
        $this->save();
    }

    /**
     * continues a paused task
     * @throws UnprocessableContentException when the task is not paused
     * @throws ForbiddenException when the task is completed
     */
    public function resume(): void
    {
        $this->checkAction('resume');
        $this->status = 'in_progress';
        $this->save();
    }

    /**
     * moves the task to a new due date with a reason; the schedule of its plan is kept
     * @param string|null $datePlanned UTC, database format
     * @param string|null $reason
     * @throws UnprocessableContentException when the action is not possible in the status, or the date or reason is missing
     * @throws ForbiddenException when the task is completed
     */
    public function defer(?string $datePlanned, ?string $reason): void
    {
        $this->checkAction('defer');
        if (empty($datePlanned)) {
            throw $this->unprocessable('The new due date is missing.', 'MSG_MAINTENANCE_DATE_REQUIRED');
        }

        $this->deferral_reason = $this->requireReason($reason);
        $this->date_planned = $datePlanned;
        $this->status = 'deferred';
        # the new due date is notified and escalated again
        $this->date_due_notified = '';
        $this->date_escalated = '';
        $this->save();
        MaintenanceParentState::update($this->parent_type, $this->parent_id);
    }

    /**
     * cancels the task with a reason; the plan keeps its due date, so the next generation run creates a new task for it
     * @param string|null $reason
     * @throws UnprocessableContentException when the task is not planned or deferred, or the reason is missing
     * @throws ForbiddenException when the task is completed
     */
    public function cancel(?string $reason): void
    {
        $this->checkAction('cancel');
        $this->close($this->requireReason($reason));
    }

    /**
     * skips the occurrence of the plans of the task with a reason: the task is cancelled and its assignment and the combined ones move on to their next due date, unless the task was scheduled by hand
     * @param string|null $reason
     * @throws UnprocessableContentException when the action is not possible in the status or the reason is missing
     * @throws ForbiddenException when the task is completed
     * @throws InvalidArgumentException when the cron expression of the plan is invalid
     * @throws Exception when a schedule date cannot be read or the calendar timezone is invalid
     */
    public function skipPlan(?string $reason): void
    {
        $this->checkAction('skipplan');
        $this->close($this->requireReason($reason));

        # the due date of the assignment, not of the task: a deferral of the task does not move the schedule
        if (!empty($this->trigger_reason)) {
            $assignment = $this->getAssignment();
            $assignment?->skipOccurrence(new DateTimeImmutable($assignment->next_date ?: $this->getDueDay()), $this->counter_value_due);
            foreach ($this->getCombinedAssignments() as $combined) {
                $combined->skipOccurrence(new DateTimeImmutable($combined->next_date ?: $this->getDueDay()), null);
            }
        }
        MaintenanceParentState::update($this->parent_type, $this->parent_id);
    }

    /**
     * completes the task after checking the completion rules, locks it, moves its assignment, the combined ones and its parent on, and attaches the maintenance protocol
     * @param array{result?: string|null, closing_remark?: string|null, effort_hours?: float|string|null, counter_value_done?: float|string|null} $completion
     * @throws UnprocessableContentException when the task is not in progress or a completion rule is not met
     * @throws ForbiddenException when the task is completed
     * @throws InvalidArgumentException when the cron expression of the plan is invalid
     * @throws Exception when a schedule date cannot be read, the calendar timezone is invalid or a notification cannot be saved
     */
    public function complete(array $completion): void
    {
        $this->checkAction('complete');
        $completer = new MaintenanceTaskCompletion($this);
        $completer->apply($completion);

        $this->status = 'completed';
        $this->date_completed = TimeDate::getInstance()->nowDb();
        $this->isUnlocked = true;
        $this->save();

        $completionDay = new DateTimeImmutable($this->getCompletionDay());
        $this->getAssignment()?->registerExecution($completionDay, $this->counter_value_done);
        foreach ($this->getCombinedAssignments() as $combined) {
            # the counter reading of the task belongs to the counter of its own assignment only
            $isSameCounter = !empty($combined->maintenancecounter_id) && $combined->maintenancecounter_id === $this->maintenancecounter_id;
            $combined->registerExecution($completionDay, $isSameCounter ? $this->counter_value_done : null);
        }
        $state = new MaintenanceParentState($this->parent_type, $this->parent_id);
        $state->applyResult($this);
        MaintenanceParentState::update($this->parent_type, $this->parent_id);
        if ($this->result === 'failed') (new MaintenanceNotifier())->notifyFailed($this);
        (new MaintenanceProtocol($this))->attach();
    }

    /**
     * signs the task off with the signature of the current user as base64 JPEG, recording who signed and when; an empty signature withdraws the sign-off
     * @param string|null $signature base64 JPEG without the data url prefix
     * @throws UnprocessableContentException when the task is neither in progress nor paused, or the signature is no base64 JPEG
     * @throws ForbiddenException when the task is completed
     */
    public function sign(?string $signature): void
    {
        $this->checkAction('sign');
        $signature = trim((string) $signature);
        if ($signature !== '' && !str_starts_with((string) base64_decode($signature, true), "\xFF\xD8")) {
            throw $this->unprocessable('The signature is no base64 encoded JPEG image.', 'MSG_MAINTENANCE_SIGNATURE_INVALID');
        }

        $isSigned = $signature !== '';
        $this->signature = $signature;
        $this->signed_by_user_id = $isSigned ? AuthenticationController::getInstance()->getCurrentUser()->id : '';
        $this->date_signed = $isSigned ? TimeDate::getInstance()->nowDb() : '';
        $this->save();
    }

    /**
     * unlocks a completed task for a correction with a reason, setting it back in progress
     * @param string|null $reason
     * @throws UnprocessableContentException when the task is not completed or the reason is missing
     */
    public function reopen(?string $reason): void
    {
        $this->checkAction('reopen');
        $this->reopen_reason = $this->requireReason($reason);
        $this->status = 'in_progress';
        $this->isUnlocked = true;
        $this->save();
    }

    /**
     * the where condition selecting tasks that are neither completed nor cancelled
     * @return string
     */
    public static function getOpenCondition(): string
    {
        return implode(' AND ', array_map(fn(string $status) => "status != '{$status}'", self::CLOSED_STATUSES));
    }

    /**
     * the plan of the task, null when it has none or it cannot be found
     * @return MaintenancePlan|null
     */
    public function getPlan(): ?MaintenancePlan
    {
        if (empty($this->maintenanceplan_id)) return null;

        /** @var MaintenancePlan|false $plan */
        $plan = BeanFactory::getBean('MaintenancePlans', $this->maintenanceplan_id);
        return $plan ?: null;
    }

    /**
     * the ids of the plans the task covers: its own and those of its combined assignments
     * @return string[]
     */
    public function getPlanIds(): array
    {
        $planIds = array_merge([$this->maintenanceplan_id], array_map(fn(MaintenancePlanAssignment $assignment) => $assignment->maintenanceplan_id, $this->getCombinedAssignments()));
        return array_values(array_unique(array_filter($planIds)));
    }

    /**
     * the assignment of the plan to the asset or equipment the task was created for, null when it has none or it cannot be found
     * @return MaintenancePlanAssignment|null
     */
    public function getAssignment(): ?MaintenancePlanAssignment
    {
        if (empty($this->maintenanceplanassignment_id)) return null;
        return MaintenancePlanAssignment::retrieve($this->maintenanceplanassignment_id);
    }

    /**
     * the reference files of the task: those of its plans (the leading and the combined ones) and, by task step, those of the plan step each step comes from; only records that have any
     * @return array{plans: array<int, array{module: string, parentId: string, documents: array, attachments: array}>, steps: array<string, array{module: string, parentId: string, documents: array, attachments: array}>}
     * @throws Exception when the attachments cannot be read
     */
    public function getReferenceFiles(): array
    {
        $planIds = array_unique(array_filter(array_merge([$this->maintenanceplan_id],
            array_map(fn($assignment) => $assignment->maintenanceplan_id, $this->getCombinedAssignments()))));
        $plans = [];
        foreach ($planIds as $planId) {
            $plan = BeanFactory::getBean('MaintenancePlans', $planId);
            if ($plan && ($files = $this->readReferenceFiles('MaintenancePlans', $plan))) $plans[] = $files;
        }

        $steps = [];
        foreach ($this->get_linked_beans('maintenancetasksteps') as $step) {
            if (empty($step->maintenanceplanstep_id)) continue;
            $planStep = BeanFactory::getBean('MaintenancePlanSteps', $step->maintenanceplanstep_id);
            if ($planStep && ($files = $this->readReferenceFiles('MaintenancePlanSteps', $planStep))) $steps[$step->id] = $files;
        }
        return ['plans' => $plans, 'steps' => (object) $steps];
    }

    /**
     * the linked documents with a released file and the attached files of a plan or plan step, null when it has none
     * @param string $module
     * @param SpiceBean $bean
     * @return array{module: string, parentId: string, documents: array<int, array{id: string, name: string, filename: string, mimeType: string}>, attachments: array<int, array{id: string, filename: string, mimeType: string}>}|null
     * @throws Exception when the attachments cannot be read
     */
    private function readReferenceFiles(string $module, SpiceBean $bean): ?array
    {
        $documents = [];
        # the link to documents comes with the document management, without it there are only attachments
        $linkedDocuments = $bean->load_relationship('documents') ? $bean->get_linked_beans('documents') : [];
        foreach ($linkedDocuments as $document) {
            if (empty($document->file_released_md5)) continue;
            $documents[] = ['id' => $document->id, 'name' => (string) $document->name,
                'filename' => (string) $document->file_released_name, 'mimeType' => (string) $document->file_released_mime_type];
        }
        $attachments = array_map(fn(array $attachment) => ['id' => $attachment['id'], 'filename' => (string) $attachment['filename'],
            'mimeType' => (string) $attachment['file_mime_type']], SpiceAttachments::getAttachmentsForBean($module, $bean->id, 100, false));
        if (!$documents && !$attachments) return null;
        return ['module' => $module, 'parentId' => $bean->id, 'documents' => $documents, 'attachments' => $attachments];
    }

    /**
     * the assignments of the asset or equipment whose plan can be added to the task, empty once the task is started
     * @return MaintenancePlanAssignment[]
     * @throws Exception when a schedule date cannot be read
     */
    public function getAddablePlanAssignments(): array
    {
        if (!$this->arePlansEditable()) return [];
        return (new MaintenanceTaskGenerator())->getAddableAssignments($this);
    }

    /**
     * adds the plan of an assignment of the same asset or equipment to the task with its steps; the schedule of the assignment moves on when the task is completed
     * @param string $assignmentId
     * @throws InvalidArgumentException when the task is started or the plan cannot be added
     * @throws Exception when the task cannot be saved
     */
    public function addPlan(string $assignmentId): void
    {
        $this->checkPlansEditable();
        $generator = new MaintenanceTaskGenerator();
        $assignment = current(array_filter($generator->getAddableAssignments($this), fn($addable) => $addable->id === $assignmentId));
        if (!$assignment) {
            throw new InvalidArgumentException('MSG_MAINTENANCE_PLAN_NOT_ADDABLE');
        }
        $generator->combine($this, $assignment);
    }

    /**
     * takes a combined plan out of the task with its steps and creates a task of its own for it
     * @param string $assignmentId
     * @return SpiceBean the new task
     * @throws InvalidArgumentException when the task is started or the plan is not combined into it
     * @throws Exception when a task cannot be saved
     */
    public function splitPlan(string $assignmentId): SpiceBean
    {
        $this->checkPlansEditable();
        $assignment = current(array_filter($this->getCombinedAssignments(), fn($combined) => $combined->id === $assignmentId));
        if (!$assignment) {
            throw new InvalidArgumentException('MSG_MAINTENANCE_PLAN_NOT_COMBINED');
        }
        return (new MaintenanceTaskGenerator())->separate($this, $assignment);
    }

    /**
     * whether plans can still be added to or split off the task: it is planned or deferred and not started
     * @return bool
     */
    private function arePlansEditable(): bool
    {
        return in_array($this->status, ['planned', 'deferred'], true) && empty($this->date_started);
    }

    /**
     * refuses changing the plans of a task that is started
     * @throws InvalidArgumentException when the task is started
     */
    private function checkPlansEditable(): void
    {
        if (!$this->arePlansEditable()) {
            throw new InvalidArgumentException('MSG_MAINTENANCE_PLANS_LOCKED');
        }
    }

    /**
     * the assignments of the further plans a combined task covers besides its own
     * @return MaintenancePlanAssignment[]
     */
    public function getCombinedAssignments(): array
    {
        if (empty($this->id)) return [];

        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT maintenanceplanassignment_id FROM maintenancetasks_maintenanceplanassignments WHERE deleted = 0 AND maintenancetask_id = '{$db->quote($this->id)}'");
        $ids = [];
        while ($row = $db->fetchByAssoc($result)) $ids[] = $row['maintenanceplanassignment_id'];
        return MaintenancePlanAssignment::forIds($ids);
    }

    /**
     * cancels the task with a reason and updates the state of its parent
     * @param string $reason
     * @throws ForbiddenException when the task is completed
     */
    private function close(string $reason): void
    {
        $this->cancellation_reason = $reason;
        $this->status = 'cancelled';
        $this->save();
        MaintenanceParentState::update($this->parent_type, $this->parent_id);
    }

    /**
     * refuses an action the current status of the task does not allow
     * @param string $action
     * @throws UnprocessableContentException when the status does not allow the action
     */
    private function checkAction(string $action): void
    {
        if (!in_array($this->status, self::ACTION_STATUSES[$action] ?? [], true)) {
            throw $this->unprocessable("The action {$action} is not possible in the status {$this->status}.", 'MSG_MAINTENANCE_ACTION_NOT_ALLOWED');
        }
    }

    /**
     * the reason of an action, refused when it is empty
     * @param string|null $reason
     * @return string
     * @throws UnprocessableContentException when the reason is empty
     */
    private function requireReason(?string $reason): string
    {
        if (empty(trim((string) $reason))) {
            throw $this->unprocessable('A reason is required.', 'MSG_MAINTENANCE_REASON_REQUIRED');
        }
        return trim($reason);
    }

    /**
     * an exception for a refused action with its label
     * @param string $message
     * @param string $label
     * @return UnprocessableContentException
     */
    private function unprocessable(string $message, string $label): UnprocessableContentException
    {
        $exception = new UnprocessableContentException($message);
        $exception->setLbl($label);
        return $exception;
    }

    /**
     * the due day of the task in the time zone of the current user, Y-m-d
     * @return string
     * @throws Exception when the stored date cannot be read
     */
    private function getDueDay(): string
    {
        return $this->toUserDay((string) $this->date_planned);
    }

    /**
     * the completion day of the task in the time zone of the current user, Y-m-d
     * @return string
     * @throws Exception when the stored date cannot be read
     */
    private function getCompletionDay(): string
    {
        return $this->toUserDay((string) $this->date_completed);
    }

    /**
     * the day of a UTC database date and time in the time zone of the current user
     * @param string $dateTime
     * @return string
     * @throws Exception when the date cannot be read
     */
    private function toUserDay(string $dateTime): string
    {
        $date = new DateTime($dateTime ?: 'now', new DateTimeZone('UTC'));
        return $date->setTimezone(self::getUserTimeZone())->format('Y-m-d');
    }

    /**
     * the time zone of the current user from its preferences, UTC when it has none or an unknown one
     * @return DateTimeZone
     */
    public static function getUserTimeZone(): DateTimeZone
    {
        $timeZone = AuthenticationController::getInstance()->getCurrentUser()?->getPreference('timezone');
        try {
            return new DateTimeZone(!empty($timeZone) ? $timeZone : 'UTC');
        } catch (Exception $e) {
            return new DateTimeZone('UTC');
        }
    }
}
