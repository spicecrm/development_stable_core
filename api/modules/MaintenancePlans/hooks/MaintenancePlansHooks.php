<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenancePlans\hooks;

use Exception;
use InvalidArgumentException;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\modules\MaintenancePlans\MaintenancePlanAssignment;

/**
 * logic hooks of the relationship between maintenance plans and their assets and service equipment
 */
class MaintenancePlansHooks
{
    /**
     * completes the assignment of a plan to an asset or equipment that was added or whose row was edited, and recalculates its next dates; other relationships are left alone
     * @param SpiceBean $bean the plan, or the asset or equipment the row was edited from
     * @param string $event after_relationship_add or after_relationship_update
     * @param array{id: string, related_id: string, module: string, related_module: string} $arguments
     * @throws InvalidArgumentException when the cron expression of the plan is invalid
     * @throws Exception when a schedule date cannot be read or the calendar timezone is invalid
     */
    public function recalculateAssignment(SpiceBean $bean, string $event, array $arguments): void
    {
        $isPlan = $arguments['module'] === 'MaintenancePlans';
        if (!$isPlan && $arguments['related_module'] !== 'MaintenancePlans') return;

        $assignment = $isPlan ? MaintenancePlanAssignment::find($arguments['id'], $arguments['related_module'], $arguments['related_id'])
            : MaintenancePlanAssignment::find($arguments['related_id'], $arguments['module'], $arguments['id']);
        $assignment?->recalculate();
    }
}
