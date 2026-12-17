<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceTasks;

use DateTime;
use DateTimeZone;
use Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

/**
 * keeps the maintenance fields of an asset or a service equipment up to date: last and next maintenance date, maintenance state, and the asset status while it is offline
 */
class MaintenanceParentState
{
    /**
     * per parent module the status field, its value while the parent is offline for maintenance and the value it returns to
     */
    private const OFFLINE_STATUS = [
        'CompanyCodeAssets' => ['field' => 'status', 'offline' => 'maintenance', 'online' => 'active'],
    ];

    /**
     * the module of the parent
     */
    private string $parentType;

    /**
     * the id of the parent
     */
    private string $parentId;

    /**
     * @param string $parentType
     * @param string $parentId
     */
    public function __construct(string $parentType, string $parentId)
    {
        $this->parentType = $parentType;
        $this->parentId = $parentId;
    }

    /**
     * recalculates and saves the last and next maintenance date and the maintenance state of a parent, if it has these fields and they changed
     * @param string|null $parentType
     * @param string|null $parentId
     * @throws Exception when a stored date cannot be read
     */
    public static function update(?string $parentType, ?string $parentId): void
    {
        if (empty($parentType) || empty($parentId)) return;

        (new self($parentType, $parentId))->updateFields();
    }

    /**
     * sets the parent offline while a task that takes it offline is in progress
     */
    public function takeOffline(): void
    {
        $this->setStatus('offline');
    }

    /**
     * applies the result of a completed task to the status of the parent: a failed task keeps it offline, a passed task brings it back when the task took it offline or follows up another task
     * @param MaintenanceTask $task
     */
    public function applyResult(MaintenanceTask $task): void
    {
        if ($task->result === 'failed') {
            $this->setStatus('offline');
        } elseif (!empty($task->takes_asset_offline) || !empty($task->followup_of_id)) {
            $this->setStatus('online', 'offline');
        }
    }

    /**
     * the current last and next maintenance date and maintenance state of the parent, calculated from its tasks and plan assignments
     * @return array{last_maintenance_date: string, next_maintenance_date: string, maintenance_state: string}
     * @throws Exception when a stored date cannot be read
     */
    public function calculate(): array
    {
        return [
            'last_maintenance_date' => $this->getLastMaintenanceDate(),
            'next_maintenance_date' => $this->getNextMaintenanceDate(),
            'maintenance_state' => $this->getMaintenanceState(),
        ];
    }

    /**
     * recalculates and saves the maintenance fields the parent has, saving only when one of them changed
     * @throws Exception when a stored date cannot be read
     */
    private function updateFields(): void
    {
        $parent = $this->getParent();
        if (!$parent) return;

        $isChanged = false;
        foreach ($this->calculate() as $field => $value) {
            if (!isset($parent->field_defs[$field]) || (string) $parent->$field === (string) $value) continue;

            $parent->$field = $value;
            $isChanged = true;
        }
        if ($isChanged) $parent->save();
    }

    /**
     * the day the last task of the parent was completed, in the time zone of the current user; empty without completed task
     * @return string
     * @throws Exception when the stored date cannot be read
     */
    private function getLastMaintenanceDate(): string
    {
        $db = DBManagerFactory::getInstance();
        $dateCompleted = $db->getOne("SELECT date_completed FROM maintenancetasks WHERE deleted = 0 AND status = 'completed' "
            . "AND {$this->parentCondition()} ORDER BY date_completed DESC");
        if (!$dateCompleted) return '';

        $date = new DateTime($dateCompleted, new DateTimeZone('UTC'));
        return $date->setTimezone(new DateTimeZone(TimeDate::userTimezone() ?: 'UTC'))->format('Y-m-d');
    }

    /**
     * the earliest next due date of the active plan assignments of the parent; empty without one
     * @return string
     */
    private function getNextMaintenanceDate(): string
    {
        $db = DBManagerFactory::getInstance();
        return (string) $db->getOne("SELECT a.next_date FROM {$this->activeAssignments()} AND a.next_date IS NOT NULL ORDER BY a.next_date");
    }

    /**
     * the maintenance state of the parent: out of service when its last completed task failed, overdue when an open task or an active plan assignment is past its due date, due when it has an open task, else ok
     * @return string
     */
    private function getMaintenanceState(): string
    {
        $db = DBManagerFactory::getInstance();
        $lastResult = $db->getOne("SELECT result FROM maintenancetasks WHERE deleted = 0 AND status = 'completed' "
            . "AND {$this->parentCondition()} ORDER BY date_completed DESC");
        if ($lastResult === 'failed') return 'out_of_service';

        $now = TimeDate::getInstance()->nowDb();
        $openCondition = "deleted = 0 AND " . MaintenanceTask::getOpenCondition() . " AND {$this->parentCondition()}";
        $overdueTask = $db->getOne("SELECT id FROM maintenancetasks WHERE {$openCondition} AND date_planned < '{$db->quote($now)}'");
        $overduePlan = $db->getOne("SELECT a.id FROM {$this->activeAssignments()} AND a.next_date IS NOT NULL "
            . "AND a.next_date < '{$db->quote(TimeDate::getInstance()->nowDbDate())}'");
        if ($overdueTask || $overduePlan) return 'overdue';

        return $db->getOne("SELECT id FROM maintenancetasks WHERE {$openCondition}") ? 'due' : 'ok';
    }

    /**
     * sets the status field of the parent to its offline or online value, if the parent module has one; with a required current value only when the status has it
     * @param string $target offline or online
     * @param string|null $requiredCurrent offline or online
     */
    private function setStatus(string $target, ?string $requiredCurrent = null): void
    {
        $status = self::OFFLINE_STATUS[$this->parentType] ?? null;
        $parent = $status ? $this->getParent() : null;
        if (!$parent) return;

        $field = $status['field'];
        if ($requiredCurrent && $parent->$field !== $status[$requiredCurrent]) return;
        if ($parent->$field === $status[$target]) return;

        $parent->$field = $status[$target];
        $parent->save();
    }

    /**
     * the parent record, null when it cannot be found
     * @return SpiceBean|null
     */
    private function getParent(): ?SpiceBean
    {
        $parent = BeanFactory::getBean($this->parentType, $this->parentId);
        return $parent ?: null;
    }

    /**
     * the where condition selecting the records of the parent
     * @param string $alias the table alias the parent columns are qualified with, none when empty
     * @return string
     */
    private function parentCondition(string $alias = ''): string
    {
        $db = DBManagerFactory::getInstance();
        $prefix = $alias === '' ? '' : "{$alias}.";
        return "{$prefix}parent_type = '{$db->quote($this->parentType)}' AND {$prefix}parent_id = '{$db->quote($this->parentId)}'";
    }

    /**
     * the from and where clause selecting the active assignments of active plans to the parent, assignments aliased a
     * @return string
     */
    private function activeAssignments(): string
    {
        return "maintenanceplanassignments a INNER JOIN maintenanceplans p ON p.id = a.maintenanceplan_id AND p.deleted = 0 AND p.plan_status = 'active' "
            . "WHERE a.deleted = 0 AND a.assignment_status = 'active' AND {$this->parentCondition('a')}";
    }
}
