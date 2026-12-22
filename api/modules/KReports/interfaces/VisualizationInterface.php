<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\interfaces;

use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * a chart or map of the visualization of a report (spicecharts, highcharts, kpi, googlemaps ...), registered by its id in the feature registry
 */
interface VisualizationInterface
{
    /**
     * the id reports store for this visualization in visualization_params, e.g. spicecharts; a class of KReports more or custom with the id of a core class replaces it
     * @return string
     */
    public static function getId(): string;

    /**
     * the data the frontend renders the item with
     * @param string $thisDivId the id of the panel the item is rendered in
     * @param ReportRunner $reportRunner a run of the report
     * @param array $thisParams the item as configured in the report designer
     * @param array $addReportParams additional parameters the report is run with, e.g. the parent bean
     * @param string|int $snapshotid the snapshot the values are read from, 0 for the current values
     * @return array|string
     */
    public function getItem($thisDivId, $reportRunner, $thisParams, $addReportParams = [], $snapshotid = 0);

    /**
     * the item as rendered while its data is loading, without values; null when the item renders no placeholder
     * @param ReportRunner $reportRunner a run of the report that is not executed
     * @param array $thisParams the item as configured in the report designer
     * @return array|null
     */
    public function getItemSettings($reportRunner, $thisParams): ?array;
}
