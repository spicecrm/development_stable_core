<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Migration;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\KReports\Plugins\Visualization\spicecharts\KSpiceChart;
use stdClass;

/**
 * converts the chart panels of the reports to SpiceCharts, the only chart plugin of the reporter: a Google Charts or Highcharts
 * panel becomes a SpiceCharts panel, the type each data series is rendered as becomes a SpiceCharts plot type; the data series,
 * dimensions, colors, title and context are kept, the options SpiceCharts knows are taken over and all others are dropped
 */
class KReportsChartMigration
{
    /**
     * the SpiceCharts type of a Google Charts type; SteppedArea is drawn as area, Combo as column with the render type of each series kept
     */
    private const GOOGLECHARTS_TYPES = [
        'Column' => 'Column', 'Bar' => 'Bar', 'Line' => 'Line', 'Area' => 'Area', 'SteppedArea' => 'Area',
        'Pie' => 'Pie', 'Donut' => 'Doughnut', 'Combo' => 'Column',
        'Scatter' => 'Scatter', 'Bubble' => 'Bubble', 'Sankey' => 'Sankey',
    ];

    /**
     * the Google Charts types the stacked option turns into a stacked SpiceCharts type
     */
    private const GOOGLECHARTS_STACKED = ['Column' => 'ColumnStacked', 'Bar' => 'BarStacked', 'Area' => 'AreaStacked'];

    /**
     * the SpiceCharts type of a Highcharts type; trend lines and 3D are dropped, a pyramid is drawn as funnel
     */
    private const HIGHCHARTS_TYPES = [
        'column' => 'Column', 'column_stacked' => 'ColumnStacked', 'column_stckper' => 'ColumnPercent', 'column_trend' => 'Column',
        'column_polr' => 'ColumnPolar', 'column_stckpol' => 'ColumnStackedPolar', 'column_stckppl' => 'ColumnPercentPolar',
        'bar' => 'Bar', 'bar_stacked' => 'BarStacked', 'bar_stckper' => 'BarPercent',
        'line' => 'Line', 'line_polr' => 'LinePolar', 'spline' => 'Spline', 'spline_polr' => 'SplinePolar',
        'area' => 'Area', 'area_trend' => 'Area', 'area_stacked' => 'AreaStacked', 'area_stckper' => 'AreaPercent',
        'area_polr' => 'AreaPolar', 'area_stckpol' => 'AreaStackedPolar', 'area_stckppl' => 'AreaPercentPolar',
        'areaspline' => 'AreaSpline', 'areaspline_trend' => 'AreaSpline', 'areaspline_stacked' => 'AreaSplineStacked',
        'areaspline_stckper' => 'AreaSplinePercent', 'areaspline_polr' => 'AreaSplinePolar',
        'areaspline_stckpol' => 'AreaSplineStackedPolar', 'areaspline_stckppl' => 'AreaSplinePercentPolar',
        'pie' => 'Pie', 'pie_donut' => 'Doughnut', 'pie_180' => 'Pie180', 'pie_donut180' => 'Doughnut180',
        'funnel' => 'Funnel', 'funnel3d' => 'Funnel', 'pyramid' => 'Funnel', 'pyramid3d' => 'Funnel',
    ];

    /**
     * the SpiceCharts plot type of the type a data series of the old charts is rendered as
     */
    private const SERIES_PLOT_TYPES = [
        'bars' => 'Column', 'line' => 'Line', 'spline' => 'Spline', 'area' => 'Area', 'areaspline' => 'AreaSpline', 'steppedArea' => 'SteppedArea',
    ];

    /**
     * the legend positions SpiceCharts knows
     */
    private const LEGEND_POSITIONS = ['none', 'top', 'bottom', 'left', 'right'];

    /**
     * lists what the conversion would change, without changing anything
     * @return array{converted: array<int, array{report_id: string, report_name: string, panel: string, plugin: string, type: string}>, reports: int, panels: int}
     */
    public function preview(): array
    {
        return $this->run(false);
    }

    /**
     * converts the chart panels of all reports and returns what was changed
     * @return array{converted: array<int, array{report_id: string, report_name: string, panel: string, plugin: string, type: string}>, reports: int, panels: int}
     */
    public function migrate(): array
    {
        return $this->run(true);
    }

    /**
     * the stored visualization of a report with its chart panels converted to SpiceCharts, unchanged when it has nothing to convert
     * @param string|null $visualizationParams the visualization as stored, possibly html encoded
     * @return string|null
     */
    public static function convertVisualizationParams(?string $visualizationParams): ?string
    {
        $visualization = self::decode($visualizationParams);
        return self::convertVisualization($visualization) ? json_encode($visualization, JSON_UNESCAPED_UNICODE) : $visualizationParams;
    }

    /**
     * walks all reports, converts their chart panels and writes them back when asked to
     * @param bool $write false for a dry run
     * @return array{converted: array<int, array{report_id: string, report_name: string, panel: string, plugin: string, type: string}>, reports: int, panels: int}
     */
    private function run(bool $write): array
    {
        $db = DBManagerFactory::getInstance();
        $converted = [];

        foreach ($db->fetchAll('SELECT id, name, visualization_params FROM kreports WHERE deleted = 0') ?: [] as $report) {
            $visualization = self::decode($report['visualization_params']);
            $panels = self::convertVisualization($visualization);
            if (empty($panels)) continue;

            foreach ($panels as $panelId => $panel) {
                $converted[] = ['report_id' => $report['id'], 'report_name' => $report['name'], 'panel' => (string)$panelId] + $panel;
            }
            if ($write) {
                $db->updateQuery('kreports', ['id' => $report['id']], ['visualization_params' => json_encode($visualization, JSON_UNESCAPED_UNICODE)]);
            }
        }

        return ['converted' => $converted, 'reports' => count(array_unique(array_column($converted, 'report_id'))), 'panels' => count($converted)];
    }

    /**
     * converts the chart panels of a visualization in place and returns the converted ones with the plugin and type they had
     * @param stdClass $visualization the visualization, decoded into objects
     * @return array<string, array{plugin: string, type: string}>
     */
    private static function convertVisualization(stdClass $visualization): array
    {
        $converted = [];
        foreach ($visualization as $panelId => $panel) {
            if (!$panel instanceof stdClass) continue;

            $plugin = $panel->plugin ?? '';
            if (in_array($plugin, ['googlecharts', 'highcharts'], true)) {
                $settings = json_decode(json_encode($panel->{$plugin} ?? []), true) ?: [];
                $converted[$panelId] = ['plugin' => $plugin, 'type' => (string)($settings['type'] ?? '')];
                unset($panel->{$plugin});
                $panel->plugin = 'spicecharts';
                $panel->spicecharts = (object)self::convertChart($plugin, $settings);
            } elseif ($plugin == 'spicecharts' && (self::convertSeriesPlotTypes($panel->spicecharts ?? null) || isset($panel->convertedfrom))) {
                $converted[$panelId] = ['plugin' => $plugin, 'type' => (string)($panel->spicecharts->type ?? '')];
            }
            unset($panel->convertedfrom);
        }
        return $converted;
    }

    /**
     * the settings of a spice chart for the settings of a Google Charts or Highcharts chart
     * @param string $plugin googlecharts or highcharts
     * @param array $settings the settings of the chart
     * @return array
     */
    private static function convertChart(string $plugin, array $settings): array
    {
        $options = (array)($settings['options'] ?? []);
        $type = (string)($settings['type'] ?? '');

        if ($plugin == 'googlecharts') {
            $spiceType = self::GOOGLECHARTS_TYPES[$type] ?? $type;
            if (self::isOn($options, 'stacked') && isset(self::GOOGLECHARTS_STACKED[$spiceType])) {
                $spiceType = self::GOOGLECHARTS_STACKED[$spiceType];
            }
            if ($spiceType == 'Line' && self::isOn($options, 'curvetypefunction')) $spiceType = 'Spline';
            # google charts show the legend on the right when it is switched on
            $legend = self::isOn($options, 'legend') ? 'right' : 'none';
            $showValues = false;
        } else {
            $spiceType = self::HIGHCHARTS_TYPES[$type] ?? $type;
            $legend = (string)($settings['legend'] ?? 'bottom');
            # highcharts write the values unless they are hidden
            $showValues = !self::isOn($options, 'hideValues');
        }

        $spiceOptions = [];
        foreach (['logv', 'emptyvalues'] as $option) {
            if (self::isOn($options, $option)) $spiceOptions[$option] = 'on';
        }
        if ($showValues) $spiceOptions['showvalues'] = 'on';

        $dataSeries = array_map(fn(array $series): array => ['renderer' => self::SERIES_PLOT_TYPES[$series['renderer'] ?? ''] ?? $series['renderer'] ?? ''] + $series, $settings['dataseries'] ?? []);
        $dimensions = $settings['dimensions'] ?? ['dimension1' => null, 'dimension2' => null, 'dimension3' => null];
        return [
            'uid' => $settings['uid'] ?? SpiceUtils::createGuid(),
            'title' => $settings['title'] ?? '',
            # the old charts store their dimension setting, a chart without one gets the setting its dimensions and data series stand for
            'dims' => $settings['dims'] ?? KSpiceChart::dimensionSetting((array)$dimensions, count($dataSeries)),
            'type' => $spiceType,
            'dataseries' => $dataSeries,
            'legend' => in_array($legend, self::LEGEND_POSITIONS, true) ? $legend : 'bottom',
            'funnelshare' => 'first',
            'waterfall' => 'none',
            'options' => (object)$spiceOptions,
            'context' => $settings['context'] ?? '',
            'dimensions' => $dimensions,
        ];
    }

    /**
     * replaces the old render types of the data series of a spice chart by SpiceCharts plot types; true when one was replaced
     * @param stdClass|null $chart the settings of the spice chart
     * @return bool
     */
    private static function convertSeriesPlotTypes(?stdClass $chart): bool
    {
        $changed = false;
        foreach ($chart->dataseries ?? [] as $series) {
            if (!$series instanceof stdClass || !isset(self::SERIES_PLOT_TYPES[$series->renderer ?? ''])) continue;
            $series->renderer = self::SERIES_PLOT_TYPES[$series->renderer];
            $changed = true;
        }
        return $changed;
    }

    /**
     * true when a chart option is switched on
     * @param array $options
     * @param string $name
     * @return bool
     */
    private static function isOn(array $options, string $name): bool
    {
        return ($options[$name] ?? '') === 'on' || ($options[$name] ?? null) === true;
    }

    /**
     * decodes the stored visualization of a report, which can be html encoded, into objects, so its empty objects are written back as objects
     * @param string|null $visualizationParams
     * @return stdClass
     */
    private static function decode(?string $visualizationParams): stdClass
    {
        $visualization = empty($visualizationParams) ? null : json_decode(html_entity_decode($visualizationParams, ENT_QUOTES, 'UTF-8'));
        return $visualization instanceof stdClass ? $visualization : new stdClass();
    }
}
