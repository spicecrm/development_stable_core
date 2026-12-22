<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Plugins\Visualization;

use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\modules\KReports\KReport;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;
use SpiceCRM\modules\KReports\ReportRunner\RunRequest;
use SpiceCRM\modules\KReports\KReportConfiguration;
use SpiceCRM\modules\KReports\KReportFeatureRegistry;

/**
 * the items of the visualization of a report: their layout, and their data or the settings shown while it loads
 */
class VisualizationService
{
    /**
     * the visualization items of a report with their data, with the conditions, dynamic options or saved filter of the request applied
     * @param string $reportId
     * @param array $requestParams the query or body parameters of the viewer request
     * @return array<int, array{plugin: string, layout: array, uid: string, data: mixed, params: array}>
     * @throws NotFoundException when the report does not exist
     * @throws ForbiddenException when the user may not view the report
     * @throws \Exception when a date interval condition cannot be built
     */
    public function getVisualization(string $reportId, array $requestParams): array
    {
        $reportRunner = KReport::getViewable($reportId)->createRunner();
        $reportParams = RunRequest::apply($reportRunner, $requestParams, 1000);
        $snapshotId = ($requestParams['snapshotid'] ?? '') ?: '0';
        $registry = KReportFeatureRegistry::getInstance();

        $items = [];
        foreach ($this->getItemLayouts($reportRunner) as $index => $item) {
            $itemParams = $reportRunner->report->getVisualizationParams()[$index + 1][$item['plugin']];

            # an item of a visualization that is not installed has no data
            $item['uid'] = $itemParams['uid'];
            $item['data'] = $registry->getVisualization($item['plugin'])?->getItem($itemParams['uid'], $reportRunner, $itemParams, $reportParams, $snapshotId);
            $item['params'] = $itemParams;
            $items[] = $item;
        }
        return $items;
    }

    /**
     * the items of the visualization of a report as rendered while their data is loading: their plugin, their position and size, and the settings of the plugins that render a placeholder, without running the report
     * @param string $reportId
     * @return array<int, array{plugin: string, layout: array{top: string, left: string, height: string, width: string}, uid: string, data: array|null}>
     * @throws NotFoundException when the report does not exist
     * @throws ForbiddenException when the user may not view the report
     */
    public function getVisualizationLayout(string $reportId): array
    {
        $reportRunner = KReport::getViewable($reportId)->createRunner();
        $registry = KReportFeatureRegistry::getInstance();

        $items = [];
        foreach ($this->getItemLayouts($reportRunner) as $index => $item) {
            $itemParams = $reportRunner->report->getVisualizationParams()[$index + 1][$item['plugin']] ?? [];
            $item['uid'] = $itemParams['uid'] ?? '';
            $item['data'] = $registry->getVisualization($item['plugin'])?->getItemSettings($reportRunner, $itemParams);
            $items[] = $item;
        }
        return $items;
    }

    /**
     * the plugin and the position and size of every item of the layout of the visualization; none for a report without a visualization
     * @param ReportRunner $reportRunner
     * @return array<int, array{plugin: string, layout: array{top: string, left: string, height: string, width: string}}>
     */
    private function getItemLayouts(ReportRunner $reportRunner): array
    {
        $vizParams = $reportRunner->report->getVisualizationParams();
        $layoutItems = KReportConfiguration::getLayouts()[$vizParams['layout'] ?? '']['items'] ?? [];

        $items = [];
        foreach (array_values($layoutItems) as $index => $layoutItem) {
            $items[] = [
                'plugin' => $vizParams[$index + 1]['plugin'],
                'layout' => [
                    'top' => $layoutItem['top'],
                    'left' => $layoutItem['left'],
                    'height' => $layoutItem['height'],
                    'width' => $layoutItem['width'],
                ],
            ];
        }
        return $items;
    }
}
