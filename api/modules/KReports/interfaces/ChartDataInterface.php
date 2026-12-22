<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\interfaces;

use Exception;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * a chart type family whose types are not drawn from categories and series but from data of their own, e.g. points or flows; the family builds that data from the report
 */
interface ChartDataInterface extends ChartTypeInterface
{
    /**
     * the renderer that draws a type of the family, e.g. points or sankey
     * @param string $type
     * @return string
     */
    public function getRenderer(string $type): string;

    /**
     * the chart data of a type of the family, e.g. points or links
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param string $type the chart type
     * @param array $params the chart as configured in the report designer
     * @param string|int $snapshotId the snapshot the values are read from, 0 for the current values
     * @param array $addReportParams additional parameters the report is run with
     * @return array
     * @throws Exception when the report cannot be run
     */
    public function getChartData(ReportRunner $reportRunner, string $type, array $params, $snapshotId, array $addReportParams): array;
}
