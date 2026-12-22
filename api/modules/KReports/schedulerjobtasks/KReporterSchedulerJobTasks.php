<?php
namespace SpiceCRM\modules\KReports\schedulerjobtasks;

use SpiceCRM\modules\KReports\KReportFeatureRegistry;

class KReporterSchedulerJobTasks
{
    /**
     * plans and runs the scheduled reports of every scheduler handler of the feature registry
     * @return bool
     */
    public function runScheduledKReports(): bool
    {
        foreach (KReportFeatureRegistry::getInstance()->getSchedulerHandlers() as $handler) {
            $handler->initializeScheduledReports();
            $handler->runScheduledReports();
        }
        return true;
    }
}
