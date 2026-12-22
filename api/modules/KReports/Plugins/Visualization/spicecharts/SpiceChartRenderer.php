<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Plugins\Visualization\spicecharts;

use Exception;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceCharts\SpiceCharts;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SpiceUI\SpiceUIChartColors;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * renders a chart panel of a report without a frontend, e.g. for a pdf, the same way the report view of the frontend draws it
 */
class SpiceChartRenderer
{
    /**
     * renders a chart panel of a report without a frontend, e.g. for a pdf; a highcharts or google chart is rendered as the
     * spice chart it converts to
     * @param string $reportId the report
     * @param int $panel the chart panel of the visualization layout, counted from 1
     * @param int $width the width of the image in pixels
     * @param int $height the height of the image in pixels
     * @param string $format svg or png, a png needs the html-to-pdf service
     * @param array $addReportParams additional parameters the report is run with, e.g. a parentbean
     * @return string the svg markup or the png file content
     * @throws NotFoundException
     * @throws Exception
     */
    public static function renderReportChart(string $reportId, int $panel = 1, int $width = 800, int $height = 400, string $format = 'svg', array $addReportParams = []): string
    {
        $report = BeanFactory::getBean('KReports', $reportId);
        if (!$report) {
            throw new NotFoundException('report not found');
        }

        return self::renderChart($report->createRunner(), $panel, $width, $height, $format, $addReportParams);
    }

    /**
     * renders a chart panel of a report run, with the filters set on the run, e.g. for its pdf export
     * @param ReportRunner $reportRunner
     * @param int $panel the chart panel of the visualization layout, counted from 1
     * @param int $width the width of the image in pixels
     * @param int $height the height of the image in pixels
     * @param string $format svg or png, a png needs the html-to-pdf service
     * @param array $addReportParams additional parameters the report is run with, e.g. a parentbean
     * @return string the svg markup or the png file content
     * @throws NotFoundException
     * @throws Exception
     */
    public static function renderChart(ReportRunner $reportRunner, int $panel = 1, int $width = 800, int $height = 400, string $format = 'svg', array $addReportParams = []): string
    {
        $visualization = $reportRunner->report->getVisualizationParams() ?: [];
        $item = $visualization[(string)$panel] ?? [];
        $plugin = $item['plugin'] ?? '';

        if ($plugin != 'spicecharts') {
            throw new NotFoundException("panel $panel of the report holds no chart");
        }

        return SpiceCharts::render(self::getChartSpec($reportRunner, $item['spicecharts'] ?? [], ['width' => $width, 'height' => $height], $addReportParams), $format);
    }

    /**
     * the description of the chart of a panel with its categories, series and colors, e.g. to build the chart again in another format; null when the panel holds no spice chart
     * @param ReportRunner $reportRunner
     * @param int $panel the chart panel of the visualization layout, counted from 1
     * @param array $addReportParams additional parameters the report is run with, e.g. a parentbean
     * @return array|null the chart description, SpiceChartSpecI of src/include/spicecharts
     * @throws Exception when the data of the chart cannot be read
     */
    public static function getChartDescription(ReportRunner $reportRunner, int $panel, array $addReportParams = []): ?array
    {
        $item = ($reportRunner->report->getVisualizationParams() ?: [])[(string)$panel] ?? [];
        if (($item['plugin'] ?? '') != 'spicecharts') return null;

        return self::getChartSpec($reportRunner, $item['spicecharts'] ?? [], ['width' => 800, 'height' => 400], $addReportParams);
    }

    /**
     * returns the description a chart is rendered from without a frontend: the chart component, its data and settings, the
     * same way the report view of the frontend chooses and fills it
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $params the chart as configured in the report designer
     * @param array{width: int, height: int} $size the size of the image in pixels
     * @param array $addReportParams additional parameters the report is run with
     * @return array the chart description, SpiceChartSpecI of src/include/spicecharts
     * @throws Exception
     */
    private static function getChartSpec(ReportRunner $reportRunner, array $params, array $size, array $addReportParams = []): array
    {
        $chart = (new KSpiceChart())->getItem('', $reportRunner, $params, $addReportParams);
        if (isset($chart['renderer'])) return self::getDataChartSpec($chart, $size);

        $isFunnel = in_array($chart['type'], ['Funnel', 'FunnelHorizontal']);
        $isSeries = $chart['dimensional'] == 2;

        if ($isSeries) {
            $categories = $chart['categories'];
            $series = $chart['series'];
        } else {
            $categories = array_column($chart['items'], 'label');
            $series = [['label' => $chart['title'], 'values' => array_column($chart['items'], 'value')]];
        }

        $spec = [
            'renderer' => $isFunnel ? 'funnel' : ($isSeries || $chart['polar'] ? 'multidimensional' : 'onedimensional'),
            'chartType' => $chart['type'],
            'width' => $size['width'],
            'height' => $size['height'],
            'title' => $chart['title'],
            'categories' => array_map('strval', $categories),
            'series' => array_map(fn($entry) => array_filter([
                'label' => (string)$entry['label'],
                'values' => array_map('floatval', $entry['values']),
                'color' => $entry['color'] ?? null,
                'plotType' => $entry['plotType'] ?? null,
                'axis' => $entry['axis'] ?? null,
                'precision' => $entry['precision'] ?? null,
                'currencyId' => $entry['currencyId'] ?? null
            ], fn($value) => $value !== null), $series),
            'colors' => $chart['colors'] ?: SpiceUIChartColors::getCIManagerColors(),
            'stacking' => $chart['stacking'],
            'logarithmic' => $chart['logarithmic'],
            'waterfall' => $chart['waterfall'],
            'polar' => $chart['polar'],
            'smooth' => $chart['smooth'],
            'showValues' => $chart['showValues'],
            'shortValues' => $chart['shortValues'],
            'showTotal' => $chart['showTotal'],
            'legendPosition' => $chart['legendPosition'],
            'orientation' => $chart['type'] == 'FunnelHorizontal' ? 'horizontal' : 'vertical',
            'funnelShare' => $chart['funnelShare']
        ];

        # the categories of a single series bring their colors, a converted single series has neither title nor legend of its own
        if (!$isSeries) $spec['categoryColors'] = array_column($chart['items'], 'color');
        # as in the report viewer: a single series is drawn in one color unless its values bring their own, only circles and bar lists take the whole scheme
        if ($spec['renderer'] == 'onedimensional' && !in_array($chart['type'], ['Pie', 'Doughnut', 'Pie180', 'Doughnut180', 'BarList'])) {
            $spec['colors'] = array_slice($spec['colors'], 0, 1);
        }
        if ($chart['showLegend'] !== null) $spec['showLegend'] = $chart['showLegend'];
        if (!$isSeries && ($isFunnel || $chart['polar'])) $spec['showLegend'] = false;
        if ($chart['precision'] !== null) $spec['precision'] = $chart['precision'];
        if ($chart['currencyId'] !== null) $spec['currencyId'] = $chart['currencyId'];
        if ($chart['showTotal']) $spec['totalLabel'] = SpiceLanguageManager::getInstance()->getLabel('LBL_TOTAL', SpiceLanguageManager::getCurrentLanguage());

        return $spec;
    }

    /**
     * the chart the renderer draws for a chart type drawn from data of its own: the points of a scatter or bubble chart with their series, or the flows of a sankey chart
     * @param array $chart the chart as KSpiceChart delivers it, with its renderer
     * @param array{width: int, height: int} $size the size of the chart in pixels
     * @return array
     */
    private static function getDataChartSpec(array $chart, array $size): array
    {
        $spec = [
            'renderer' => $chart['renderer'],
            'chartType' => $chart['type'],
            'width' => $size['width'],
            'height' => $size['height'],
            'title' => $chart['title'],
            'categories' => [],
            'series' => array_map(fn(array $series): array => ['label' => (string)$series['label'], 'values' => []], $chart['pointSeries'] ?? []),
            'colors' => $chart['colors'] ?: SpiceUIChartColors::getCIManagerColors(),
            'showValues' => $chart['showValues'],
            'shortValues' => $chart['shortValues'],
            'legendPosition' => $chart['legendPosition']
        ];
        if ($chart['renderer'] == 'points') {
            $spec['points'] = $chart['points'];
            $spec['axisTitles'] = $chart['axisTitles'];
        } else {
            $spec['links'] = $chart['links'];
        }
        if ($chart['showLegend'] !== null) $spec['showLegend'] = $chart['showLegend'];
        if ($chart['precision'] !== null) $spec['precision'] = $chart['precision'];
        if ($chart['currencyId'] !== null) $spec['currencyId'] = $chart['currencyId'];

        return $spec;
    }
}
