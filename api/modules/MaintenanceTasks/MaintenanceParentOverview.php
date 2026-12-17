<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceTasks;

use Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\modules\MaintenancePlans\MaintenancePlanAssignment;
use SpiceCRM\modules\MaintenanceTaskSteps\MaintenanceTaskStep;

/**
 * the maintenance overview of an asset or equipment: its maintenance state and the state of its child assets
 */
class MaintenanceParentOverview
{
    /**
     * per parent module the link to its child records, for the roll-up of the maintenance state
     */
    private const CHILD_LINKS = [
        'CompanyCodeAssets' => 'companycodeassets',
    ];

    /**
     * the asset or equipment
     */
    private SpiceBean $parent;

    /**
     * the plan names by plan id, read once per overview
     * @var array<string, string>
     */
    private array $planNames = [];

    /**
     * @param SpiceBean $parent the asset or equipment
     */
    public function __construct(SpiceBean $parent)
    {
        $this->parent = $parent;
    }

    /**
     * the overview of the parent
     * @return array{state: array, children: array}
     * @throws Exception when a stored date cannot be read
     */
    public function getOverview(): array
    {
        return [
            'state' => $this->getState($this->getTasks($this->parent)),
            'children' => array_map(fn(SpiceBean $child) => [
                'id' => $child->id,
                'module' => $child->module_dir,
                'name' => $child->get_summary_text(),
                'maintenanceState' => $child->maintenance_state ?: null,
            ], $this->getChildren()),
        ];
    }

    /**
     * the maintenance state of the parent with its last maintenance, its next due plans and its open findings, calculated now rather than read from the stored fields
     * @param MaintenanceTask[] $tasks
     * @return array
     * @throws Exception when a stored date cannot be read
     */
    private function getState(array $tasks): array
    {
        $completed = $this->getCompletedTasks($tasks);
        $lastTask = $completed[0] ?? null;
        $current = (new MaintenanceParentState($this->parent->module_dir, $this->parent->id))->calculate();
        $nextDate = $current['next_maintenance_date'];

        $nextPlans = [];
        foreach ($this->getActiveAssignments() as $assignment) {
            if (!empty($nextDate) && $assignment->next_date === $nextDate) $nextPlans[] = $this->getPlanName($assignment->maintenanceplan_id);
        }

        $findings = $this->getOpenFindings($completed, $tasks);
        return [
            'maintenanceState' => $current['maintenance_state'] ?: null,
            'lastMaintenanceDate' => $current['last_maintenance_date'] ?: null,
            'nextMaintenanceDate' => $nextDate ?: null,
            'lastTask' => $lastTask ? ['id' => $lastTask->id, 'name' => $lastTask->name, 'result' => $lastTask->result ?: null, 'plans' => $this->getPlanNames($lastTask)] : null,
            'nextPlans' => $nextPlans,
            'openFindings' => count($findings),
            'latestFinding' => $findings[0] ?? null,
        ];
    }

    /**
     * the findings of the completed tasks that no completed follow-up task closed, newest first
     * @param MaintenanceTask[] $completed the completed tasks, newest first
     * @param MaintenanceTask[] $tasks all tasks of the parent
     * @return array<int, array{taskId: string, name: string, comment: ?string}>
     */
    private function getOpenFindings(array $completed, array $tasks): array
    {
        $closedByFollowup = [];
        foreach ($completed as $task) {
            if (!empty($task->followup_of_id)) $closedByFollowup[$task->followup_of_id] = true;
        }

        $findings = [];
        foreach ($completed as $task) {
            if (isset($closedByFollowup[$task->id])) continue;
            foreach ($this->getSteps($task) as $step) {
                if (empty($step->is_finding)) continue;
                $findings[] = ['taskId' => $task->id, 'name' => $step->name, 'comment' => $step->comment ?: null];
            }
        }
        return $findings;
    }

    /**
     * the completed tasks, newest first
     * @param MaintenanceTask[] $tasks
     * @return MaintenanceTask[]
     */
    private function getCompletedTasks(array $tasks): array
    {
        $completed = array_values(array_filter($tasks, fn(MaintenanceTask $task) => $task->status === 'completed'));
        usort($completed, fn(MaintenanceTask $a, MaintenanceTask $b) => strcmp((string) $b->date_completed, (string) $a->date_completed));
        return $completed;
    }

    /**
     * the tasks of a parent
     * @param SpiceBean $parent
     * @return MaintenanceTask[]
     */
    private function getTasks(SpiceBean $parent): array
    {
        if (!$parent->load_relationship('maintenancetasks')) return [];
        return array_values($parent->get_linked_beans('maintenancetasks'));
    }

    /**
     * the steps of a task by their sequence
     * @param MaintenanceTask $task
     * @return MaintenanceTaskStep[]
     */
    private function getSteps(MaintenanceTask $task): array
    {
        $steps = array_values($task->get_linked_beans('maintenancetasksteps'));
        usort($steps, fn(MaintenanceTaskStep $a, MaintenanceTaskStep $b) => (int) $a->sequence <=> (int) $b->sequence);
        return $steps;
    }

    /**
     * the active plan assignments of the parent
     * @return MaintenancePlanAssignment[]
     */
    private function getActiveAssignments(): array
    {
        return array_values(array_filter(MaintenancePlanAssignment::forParent($this->parent->module_dir, (string) $this->parent->id),
            fn(MaintenancePlanAssignment $assignment) => $assignment->assignment_status === 'active'));
    }

    /**
     * the child records of the parent, empty for a parent module without children
     * @return SpiceBean[]
     */
    private function getChildren(): array
    {
        $link = self::CHILD_LINKS[$this->parent->module_dir] ?? null;
        if (!$link || !$this->parent->load_relationship($link)) return [];
        return array_values($this->parent->get_linked_beans($link));
    }

    /**
     * the names of the plans a task covers: its own and the combined ones
     * @param MaintenanceTask $task
     * @return string[]
     */
    private function getPlanNames(MaintenanceTask $task): array
    {
        return array_values(array_filter(array_map(fn(string $planId) => $this->getPlanName($planId), $task->getPlanIds())));
    }

    /**
     * the name of a plan, empty when it cannot be found
     * @param string|null $planId
     * @return string
     */
    private function getPlanName(?string $planId): string
    {
        if (empty($planId)) return '';
        if (!isset($this->planNames[$planId])) {
            $plan = BeanFactory::getBean('MaintenancePlans', $planId);
            $this->planNames[$planId] = $plan ? (string) $plan->name : '';
        }
        return $this->planNames[$planId];
    }
}
