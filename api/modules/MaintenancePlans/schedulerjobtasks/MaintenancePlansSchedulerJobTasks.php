<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenancePlans\schedulerjobtasks;

use Exception;
use InvalidArgumentException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\MaintenancePlans\MaintenanceTaskGenerator;
use SpiceCRM\modules\MaintenanceTasks\MaintenanceNotifier;
use SpiceCRM\modules\MaintenanceTasks\MaintenanceParentState;

/**
 * the scheduler job tasks of maintenance plans
 */
class MaintenancePlansSchedulerJobTasks
{
    /**
     * job task "Maintenance: generate due tasks": creates the task of every active plan whose task creation date has passed and that has no open task; running it again creates no duplicates
     * @return bool
     * @throws InvalidArgumentException when the cron expression of a plan is invalid
     * @throws Exception when a schedule date cannot be read or a calendar timezone is invalid
     */
    public function generateDueTasks(): bool
    {
        $created = (new MaintenanceTaskGenerator())->generateDueTasks();
        echo "Created {$created} maintenance tasks.\n";
        return true;
    }

    /**
     * job task "Maintenance: update maintenance states": recalculates last and next maintenance date and maintenance state (due, overdue) of every asset and service equipment with plans or tasks
     * @return bool
     * @throws Exception when a stored date cannot be read
     */
    public function updateMaintenanceStates(): bool
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT DISTINCT parent_type, parent_id FROM maintenanceplanassignments WHERE deleted = 0 "
            . "UNION SELECT DISTINCT parent_type, parent_id FROM maintenancetasks WHERE deleted = 0");
        $count = 0;
        while ($row = $db->fetchByAssoc($result)) {
            MaintenanceParentState::update($row['parent_type'], $row['parent_id']);
            $count++;
        }
        echo "Updated the maintenance state of {$count} records.\n";
        return true;
    }

    /**
     * job task "Maintenance: due and overdue notifications": notifies the resources of tasks that became due and the asset owner and planner of tasks overdue by their escalation days
     * @return bool
     * @throws Exception when a notification cannot be saved or a due date cannot be read
     */
    public function notifyDueAndOverdueTasks(): bool
    {
        $count = (new MaintenanceNotifier())->notifyDueAndOverdue();
        echo "Notified {$count} maintenance tasks.\n";
        return true;
    }
}
