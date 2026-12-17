<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceTasks;

use DateInterval;
use Exception;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SpiceNotifications\SpiceNotifications;
use SpiceCRM\includes\SpiceTemplateCompiler\Compiler;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\Users\User;

/**
 * notifies the people involved in a maintenance task: its resources when it is created, scheduled and due, the asset owner and planner when it needs a release or is overdue, the asset owner when it failed
 */
class MaintenanceNotifier
{
    /**
     * notifies the resources of a new task, and the asset owner and planner when it needs a release
     * @param MaintenanceTask $task
     * @throws Exception when a notification cannot be saved
     */
    public function notifyCreated(MaintenanceTask $task): void
    {
        $this->send($task, $this->getResourceUserIds($task), 'MSG_MAINTENANCE_NOTIFY_CREATED');
        if (!empty($task->requires_release)) {
            $this->send($task, $this->getOwnerAndPlannerUserIds($task), 'MSG_MAINTENANCE_NOTIFY_RELEASE');
        }
    }

    /**
     * notifies the resources of the slot a task was scheduled in, except the user who scheduled it
     * @param MaintenanceTask $task
     * @throws Exception when a notification cannot be saved
     */
    public function notifyScheduled(MaintenanceTask $task): void
    {
        $this->send($task, $this->withoutCurrentUser($this->getResourceUserIds($task)), 'MSG_MAINTENANCE_NOTIFY_SCHEDULED');
    }

    /**
     * notifies the asset owner of a failed result, except when the owner completed the task
     * @param MaintenanceTask $task
     * @throws Exception when a notification cannot be saved
     */
    public function notifyFailed(MaintenanceTask $task): void
    {
        $this->send($task, $this->withoutCurrentUser($this->getOwnerUserIds($task)), 'MSG_MAINTENANCE_NOTIFY_FAILED');
    }

    /**
     * notifies the resources of every open task that became due, and the asset owner and planner of every open task overdue by its escalation days; each only once per due date
     * @return int the number of tasks notified
     * @throws Exception when a notification cannot be saved
     */
    public function notifyDueAndOverdue(): int
    {
        $db = DBManagerFactory::getInstance();
        $timeDate = TimeDate::getInstance();
        $now = $timeDate->nowDb();
        $result = $db->query("SELECT id FROM maintenancetasks WHERE deleted = 0 AND " . MaintenanceTask::getOpenCondition() . " "
            . "AND date_planned <= '{$db->quote($now)}' AND (date_due_notified IS NULL OR date_escalated IS NULL)");

        $count = 0;
        while ($row = $db->fetchByAssoc($result)) {
            /** @var MaintenanceTask $task */
            $task = BeanFactory::getBean('MaintenanceTasks', $row['id']);
            if (!$task) continue;

            $isNotified = $this->notifyDue($task, $now) | $this->notifyOverdue($task, $now);
            if (!$isNotified) continue;

            $task->save();
            $count++;
        }
        return $count;
    }

    /**
     * notifies the resources of a task that became due, once
     * @param MaintenanceTask $task
     * @param string $now
     * @return bool whether the task was notified
     * @throws Exception when a notification cannot be saved
     */
    private function notifyDue(MaintenanceTask $task, string $now): bool
    {
        if (!empty($task->date_due_notified)) return false;

        $this->send($task, $this->getResourceUserIds($task), 'MSG_MAINTENANCE_NOTIFY_DUE');
        $task->date_due_notified = $now;
        return true;
    }

    /**
     * notifies the asset owner and planner of a task overdue by its escalation days, once
     * @param MaintenanceTask $task
     * @param string $now
     * @return bool whether the task was escalated
     * @throws Exception when a notification cannot be saved or the due date cannot be read
     */
    private function notifyOverdue(MaintenanceTask $task, string $now): bool
    {
        if (!empty($task->date_escalated)) return false;

        $timeDate = TimeDate::getInstance();
        $escalationDate = $timeDate->fromDb($task->date_planned)->add(new DateInterval('P' . max(0, (int) $task->escalation_days) . 'D'));
        if ($timeDate->asDb($escalationDate) > $now) return false;

        $this->send($task, $this->getOwnerAndPlannerUserIds($task), 'MSG_MAINTENANCE_NOTIFY_OVERDUE');
        $task->date_escalated = $now;
        return true;
    }

    /**
     * saves a generic notification on the task for every recipient, with the text of the label in the recipient's language
     * @param MaintenanceTask $task
     * @param string[] $userIds
     * @param string $label the label of the text, it may contain {bean.<field>} placeholders
     * @throws Exception when a notification cannot be saved
     */
    private function send(MaintenanceTask $task, array $userIds, string $label): void
    {
        foreach (array_unique(array_filter($userIds)) as $userId) {
            $notification = new SpiceNotifications($task, SpiceNotifications::TYPE_GENERIC, $userId);
            $language = $notification->getRecipientLanguage();
            $text = str_replace('{dueDate}', $this->getDueDate($task, $userId), SpiceLanguageManager::getInstance()->getLabel($label, $language));
            $notification->setNotificationText((new Compiler(null))->compileblock($text, ['bean' => $task], $language, true));
            $notification->saveNotification();
        }
    }

    /**
     * the due day of the task in the date format and time zone of the recipient
     * @param MaintenanceTask $task
     * @param string $userId
     * @return string
     */
    private function getDueDate(MaintenanceTask $task, string $userId): string
    {
        $timeDate = TimeDate::getInstance();
        $datePlanned = empty($task->date_planned) ? false : $timeDate->fromDb($task->date_planned);
        if (!$datePlanned) return '';

        /** @var User|false $user */
        $user = BeanFactory::getBean('Users', $userId);
        return $timeDate->asUserDate($datePlanned, true, $user ?: null);
    }

    /**
     * the assigned user of the task and the user of its responsible when that is an employee
     * @param MaintenanceTask $task
     * @return string[]
     */
    private function getResourceUserIds(MaintenanceTask $task): array
    {
        $userIds = [$task->assigned_user_id];
        if ($task->resource_type === 'Employees' && !empty($task->resource_id)) {
            $db = DBManagerFactory::getInstance();
            $userId = $db->getOne("SELECT id FROM users WHERE deleted = 0 AND parent_id = '{$db->quote($task->resource_id)}'");
            if ($userId) $userIds[] = $userId;
        }
        return $userIds;
    }

    /**
     * the asset owner and the planner of the task
     * @param MaintenanceTask $task
     * @return string[]
     */
    private function getOwnerAndPlannerUserIds(MaintenanceTask $task): array
    {
        return array_merge($this->getOwnerUserIds($task), [$this->getPlannerUserId($task)]);
    }

    /**
     * the user of the employee owning the parent, the assigned user of the parent when it has no owning employee
     * @param MaintenanceTask $task
     * @return string[]
     */
    private function getOwnerUserIds(MaintenanceTask $task): array
    {
        $parent = empty($task->parent_type) || empty($task->parent_id) ? null : BeanFactory::getBean($task->parent_type, $task->parent_id);
        if (!$parent) return [];

        if (!empty($parent->employee_id)) {
            $db = DBManagerFactory::getInstance();
            $userId = $db->getOne("SELECT id FROM users WHERE deleted = 0 AND parent_id = '{$db->quote($parent->employee_id)}'");
            if ($userId) return [$userId];
        }
        return [$parent->assigned_user_id];
    }

    /**
     * the assigned user of the plan of the task, the user who created the task when it has no plan
     * @param MaintenanceTask $task
     * @return string|null
     */
    private function getPlannerUserId(MaintenanceTask $task): ?string
    {
        return $task->getPlan()?->assigned_user_id ?: $task->created_by;
    }

    /**
     * the user ids without the current user
     * @param string[] $userIds
     * @return string[]
     */
    private function withoutCurrentUser(array $userIds): array
    {
        $currentUserId = AuthenticationController::getInstance()->getCurrentUser()?->id;
        return array_values(array_diff($userIds, [$currentUserId]));
    }
}
