<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Tasks\schedulerjobtasks;

use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\Tasks\Task;

/**
 * scheduler job tasks of the tasks
 */
class TasksSchedulerJobTasks
{
    /**
     * the link of a task to the employees participating in it
     */
    const EMPLOYEE_PARTICIPANTS_LINK = 'participants_employees';

    /**
     * copies the participants of the tasks from tasks_users to tasks_participants: every user linked to a task is replaced by the employee of the user. Users without an employee are logged and left out. Can run repeatedly, participants already linked are skipped.
     * @return bool
     * @throws \Exception when the tasks or their participants cannot be read or saved
     */
    public function migrateTaskParticipants(): bool
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT tu.task_id, tu.user_id, u.parent_type, u.parent_id FROM tasks_users tu INNER JOIN users u ON u.id = tu.user_id WHERE tu.deleted = 0 ORDER BY tu.task_id");

        $participantsByTask = [];
        while ($row = $db->fetchByAssoc($result)) {
            $participantsByTask[$row['task_id']][] = $row;
        }

        $migrated = 0;
        foreach ($participantsByTask as $taskId => $participants) {
            $migrated += $this->migrateParticipantsOfTask($taskId, $participants);
        }

        LoggerManager::getLogger()->info("migrateTaskParticipants: $migrated participants of " . count($participantsByTask) . ' tasks migrated');
        return true;
    }

    /**
     * links the employees of the given users to a task, skipping those already linked; users without an employee are logged
     * @param string $taskId
     * @param array{user_id: string, parent_type: string, parent_id: string}[] $participants
     * @return int the number of employees linked
     * @throws \Exception when the task cannot be read or the link cannot be saved
     */
    private function migrateParticipantsOfTask(string $taskId, array $participants): int
    {
        /** @var Task $task */
        $task = BeanFactory::getBean('Tasks', $taskId);
        if (!$task || !$task->load_relationship(self::EMPLOYEE_PARTICIPANTS_LINK)) return 0;

        $link = $task->{self::EMPLOYEE_PARTICIPANTS_LINK};
        $link->ignoreACL = true;
        $employeeModule = $task->field_defs[self::EMPLOYEE_PARTICIPANTS_LINK]['module'] ?? '';
        $linkedIds = $link->get();

        $linked = 0;
        foreach ($participants as $participant) {
            if ($participant['parent_type'] != $employeeModule || empty($participant['parent_id'])) {
                LoggerManager::getLogger()->warn("migrateTaskParticipants: user {$participant['user_id']} of task $taskId has no employee and is not migrated");
                continue;
            }
            if (in_array($participant['parent_id'], $linkedIds)) continue;

            $link->add($participant['parent_id']);
            $linkedIds[] = $participant['parent_id'];
            $linked++;
        }

        return $linked;
    }
}
