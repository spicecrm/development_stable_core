<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\interfaces;

/**
 * plans and runs scheduled reports, called by the reporter scheduler job task
 */
interface SchedulerHandlerInterface
{
    /**
     * the id of the scheduled task this handler runs, e.g. kscheduling; a class of KReports more or custom with the id of a core class replaces it
     * @return string
     */
    public static function getId(): string;

    /**
     * plans the next runs of the scheduled reports
     */
    public function initializeScheduledReports();

    /**
     * runs the scheduled reports that are due
     */
    public function runScheduledReports();
}
