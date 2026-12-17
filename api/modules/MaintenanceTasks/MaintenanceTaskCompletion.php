<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceTasks;

use DateTime;
use DateTimeZone;
use Exception;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\MaintenanceTaskSteps\MaintenanceTaskStep;

/**
 * checks the completion rules of a maintenance task and sets its result, effort and counter value done
 */
class MaintenanceTaskCompletion
{
    /**
     * the results from best to worst; a proposed result can only be overridden by a worse one
     */
    private const RESULT_ORDER = ['passed', 'passed_with_findings', 'failed'];

    /**
     * the task being completed
     */
    private MaintenanceTask $task;

    /**
     * @param MaintenanceTask $task
     */
    public function __construct(MaintenanceTask $task)
    {
        $this->task = $task;
    }

    /**
     * checks the completion rules and sets result, closing remark, effort hours and counter value done on the task without saving it
     * @param array{result?: string|null, closing_remark?: string|null, effort_hours?: float|string|null, counter_value_done?: float|string|null} $completion
     * @throws UnprocessableContentException when a completion rule is not met; its details list the labels of all rules not met
     * @throws Exception when a stored date cannot be read
     */
    public function apply(array $completion): void
    {
        $steps = $this->getSteps();
        $check = $this->checkRules($steps, $completion['result'] ?? null);
        if ($check['violations']) {
            $exception = new UnprocessableContentException('The maintenance task does not meet its completion rules.');
            $exception->setLbl('MSG_MAINTENANCE_COMPLETION_RULES');
            $exception->setDetails(['violations' => $check['violations']]);
            throw $exception;
        }

        $this->task->result = $check['result'];
        if (!empty($completion['closing_remark'])) $this->task->closing_remark = $completion['closing_remark'];
        $effort = $completion['effort_hours'] ?? null;
        $this->task->effort_hours = $effort !== null && $effort !== '' ? (float) $effort : $this->getDurations()['worked'];
        $this->task->counter_value_done = $this->getCounterValueDone($steps, $completion['counter_value_done'] ?? null);
    }

    /**
     * the state of the completion without changing the task: the result proposed from the steps, the labels of the rules not met for the given result, the worked and paused hours and the step counts
     * @param string|null $result the result the user chose, the proposed one when empty
     * @return array{proposedResult: string, violations: string[], workedHours: float, pausedHours: float, steps: int, answeredSteps: int, findings: int}
     * @throws Exception when a stored date cannot be read
     */
    public function check(?string $result): array
    {
        $steps = $this->getSteps();
        $check = $this->checkRules($steps, $result);
        $durations = $this->getDurations();
        return [
            'proposedResult' => $check['proposed'],
            'violations' => $check['violations'],
            'workedHours' => $durations['worked'],
            'pausedHours' => $durations['paused'],
            'steps' => count($steps),
            'answeredSteps' => count(array_filter($steps, fn(MaintenanceTaskStep $step) => $step->isAnswered())),
            'findings' => count(array_filter($steps, fn(MaintenanceTaskStep $step) => $step->isFinding())),
        ];
    }

    /**
     * the proposed result, the result to apply and the labels of all rules not met
     * @param MaintenanceTaskStep[] $steps
     * @param string|null $result the result the user chose, the proposed one when empty
     * @return array{proposed: string, result: string, violations: string[]}
     */
    private function checkRules(array $steps, ?string $result): array
    {
        $hasFindings = count(array_filter($steps, fn(MaintenanceTaskStep $step) => $step->isFinding())) > 0;
        $proposed = $hasFindings ? 'passed_with_findings' : 'passed';
        $result = $result ?: $proposed;

        $violations = array_merge($this->checkSteps($steps), $this->checkTask());
        if (array_search($result, self::RESULT_ORDER, true) < array_search($proposed, self::RESULT_ORDER, true)) {
            $violations[] = 'MSG_MAINTENANCE_RESULT_BETTER_THAN_FINDINGS';
        }
        return ['proposed' => $proposed, 'result' => $result, 'violations' => array_values(array_unique($violations))];
    }

    /**
     * the steps of the task in their sequence
     * @return MaintenanceTaskStep[]
     */
    private function getSteps(): array
    {
        return $this->task->get_linked_beans('maintenancetasksteps', null, ['sequence' => 'ASC']);
    }

    /**
     * the labels of the step rules not met: every step answered, not applicable only where allowed, a comment on every not OK check
     * @param MaintenanceTaskStep[] $steps
     * @return string[]
     */
    private function checkSteps(array $steps): array
    {
        $violations = [];
        foreach ($steps as $step) {
            if ($step->isNotApplicable() && empty($step->allow_not_applicable)) $violations[] = 'MSG_MAINTENANCE_STEP_NA_NOT_ALLOWED';
            if (!$step->isAnswered()) $violations[] = 'MSG_MAINTENANCE_STEPS_OPEN';
            if ($step->isNotOk() && empty(trim((string) $step->comment))) $violations[] = 'MSG_MAINTENANCE_NOT_OK_COMMENT';
        }
        return $violations;
    }

    /**
     * the labels of the task rules not met: evidence attached, sign-off given, provider and provider report for external work
     * @return string[]
     */
    private function checkTask(): array
    {
        $violations = [];
        $attachments = SpiceAttachments::getAttachmentsCount('MaintenanceTasks', $this->task->id);
        if (!empty($this->task->requires_evidence) && $attachments === 0) $violations[] = 'MSG_MAINTENANCE_EVIDENCE_MISSING';
        if (!empty($this->task->requires_signoff) && (empty($this->task->signed_by_user_id) || empty($this->task->date_signed))) {
            $violations[] = 'MSG_MAINTENANCE_SIGNOFF_MISSING';
        }
        if ($this->task->execution_type === 'external') {
            if (!$this->hasProvider()) $violations[] = 'MSG_MAINTENANCE_PROVIDER_MISSING';
            if ($attachments === 0) $violations[] = 'MSG_MAINTENANCE_PROVIDER_REPORT_MISSING';
        }
        return $violations;
    }

    /**
     * whether the responsible of the task is a provider account
     * @return bool
     */
    private function hasProvider(): bool
    {
        return $this->task->resource_type === 'Accounts' && !empty($this->task->resource_id);
    }

    /**
     * the hours the task was in progress and paused from its start until now, read from the status changes in its audit trail
     * @return array{worked: float, paused: float}
     * @throws Exception when a stored date cannot be read
     */
    private function getDurations(): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT date_created, after_value_string FROM maintenancetasks_audit WHERE parent_id = '{$db->quote($this->task->id)}' "
            . "AND field_name = 'status' ORDER BY date_created");

        $seconds = ['in_progress' => 0, 'paused' => 0];
        $status = null;
        $since = null;
        while ($row = $db->fetchByAssoc($result)) {
            $changedAt = strtotime($row['date_created'] . ' UTC');
            if (isset($seconds[$status])) $seconds[$status] += $changedAt - $since;
            $status = $row['after_value_string'];
            $since = $changedAt;
        }
        if ($status === null && !empty($this->task->date_started)) {
            $status = 'in_progress';
            $since = (new DateTime($this->task->date_started, new DateTimeZone('UTC')))->getTimestamp();
        }
        if (isset($seconds[$status])) $seconds[$status] += time() - $since;

        return ['worked' => round($seconds['in_progress'] / 3600, 2), 'paused' => round($seconds['paused'] / 3600, 2)];
    }

    /**
     * the counter value at execution: the value given on completion, else the last counter reading recorded in a step on the counter of the assignment, else the current value of that counter; empty when the assignment has no counter
     * @param MaintenanceTaskStep[] $steps
     * @param float|string|null $given
     * @return float|string
     */
    private function getCounterValueDone(array $steps, float|string|null $given): float|string
    {
        if ($given !== null && $given !== '') return (float) $given;

        $counter = $this->task->getAssignment()?->getCounter();
        if (!$counter) return '';

        foreach (array_reverse($steps) as $step) {
            if ($step->isCounterReading() && $step->maintenancecounter_id === $counter->id && $step->result_value !== null && $step->result_value !== '') {
                return (float) $step->result_value;
            }
        }
        return (float) $counter->current_value;
    }
}
