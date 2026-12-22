<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Plugins\Visualization\spicecharts;

use SpiceCRM\modules\KReports\KReport;
use SpiceCRM\modules\KReports\Plugins\prototypes\KReportVisualizationPlugin;
use Exception;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\includes\SpiceUI\SpiceUIChartColors;
use SpiceCRM\modules\KReports\KReportChartData;
use SpiceCRM\modules\KReports\KReportFeatureRegistry;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;
use SpiceCRM\modules\KReports\ReportFilter\InteractionKeys;
use SpiceCRM\modules\KReports\interfaces\InteractiveInterface;

/**
 * delivers the values of a report for the spice system charts of the frontend: one dimension with one data series, several
 * data series without a dimension, one dimension with several data series, or two dimensions whose second one spreads the
 * data series into series
 */
class KSpiceChart extends KReportVisualizationPlugin implements InteractiveInterface
{
    /**
     * spicecharts: the spice charts
     * @return string
     */
    public static function getId(): string
    {
        return 'spicecharts';
    }

    /**
     * the dimension settings rendered as a single series: one dimension with one series, or several values without a dimension
     * whose fields become the categories
     */
    const SINGLE_SERIES_SETTINGS = ['111', '10N'];

    /**
     * returns the dimension setting of a chart from its dimensions and data series: three dimensions take one data series, two dimensions
     * spread one data series or none, one dimension takes one or several data series, without a dimension the data series become the values
     * @param array{dimension1?: string|null, dimension2?: string|null, dimension3?: string|null} $dimensions
     * @param int $dataSeriesCount
     * @return string
     */
    public static function dimensionSetting(array $dimensions, int $dataSeriesCount): string
    {
        if (empty($dimensions['dimension1'])) return '10N';
        if (!empty($dimensions['dimension2']) && !empty($dimensions['dimension3'])) return '331';
        if (!empty($dimensions['dimension2'])) return $dataSeriesCount == 0 ? '220' : '221';

        return $dataSeriesCount > 1 ? '21N' : '111';
    }

    /**
     * returns the chart of a report as the frontend renders it
     * @param string $thisDivId not used, the frontend renders the chart in a component of its own
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $thisParams the chart as configured in the report designer
     * @param array $addReportParams additional parameters the report is run with
     * @param string|int $snapshotid the snapshot the values are read from, 0 for the current values
     * @return array{title: string, dimensional: int, type: string, smooth: bool, polar: bool, stacking: string, logarithmic: bool, waterfall: string, showValues: bool, shortValues: bool, funnelShare: string, showLegend: bool|null, legendPosition: string, precision: int|null, currencyId: string|null, colors: string[], items?: array, categories?: string[], series?: array}
     * @throws Exception
     */
    public function getItem($thisDivId, $reportRunner, $thisParams, $addReportParams = [], $snapshotid = 0)
    {
        $dims = $this->getDimensionSetting($thisParams);
        $schemeColors = SpiceUIChartColors::getCIManagerColors();

        # scatter, bubble and sankey charts are drawn from points or flows their family builds
        $dataFamily = KReportFeatureRegistry::getInstance()->getChartDataFamily($this->getChartType($thisParams));
        if ($dataFamily) return $this->buildItemSettings($reportRunner, $thisParams) + $dataFamily->getChartData($reportRunner, $this->getChartType($thisParams), $thisParams, $snapshotid, $addReportParams);

        if ($dims == '10N') {
            $chart = ['items' => $this->getValueItems($reportRunner, $thisParams, $snapshotid, $addReportParams, $schemeColors)];
        } elseif ($dims == '111') {
            $chart = ['items' => $this->getItems($reportRunner, $thisParams, $snapshotid, $addReportParams, $schemeColors)];
        } else {
            $chart = $this->getSeries($reportRunner, $thisParams, $dims, $snapshotid, $addReportParams, $schemeColors);
        }
        if (isset($chart['items']) && $this->isDrawnAsSeries($thisParams)) $chart = $this->itemsAsSeries($chart['items'], $thisParams['title'] ?? '');

        if (!empty($addReportParams['interactionKeys'])) $chart['interaction'] = ['dimensions' => $this->buildInteractiveDimensions($reportRunner->report, $thisParams)];

        return $this->buildItemSettings($reportRunner, $thisParams) + $chart;
    }

    /**
     * the dimensions of the chart a click on a value, a category or a series can filter by; none for a chart without a dimension
     * @param KReport $report
     * @param array $itemParams the chart as configured in the report designer
     * @return array<int, array{fieldid: string, path: string, name: string}>
     */
    public function getInteractiveDimensions(KReport $report, array $itemParams = []): array
    {
        return $this->buildInteractiveDimensions($report, $itemParams);
    }

    /**
     * the dimensions of the chart a click can filter by, for settings in the format of the spice charts; a subclass converting other settings never converts them twice
     * @param KReport $report
     * @param array $itemParams the chart as configured in the report designer
     * @return array<int, array{fieldid: string, path: string, name: string}>
     */
    private function buildInteractiveDimensions(KReport $report, array $itemParams): array
    {
        $dims = $this->getDimensionSetting($itemParams);
        if ($dims == '10N' || KReportFeatureRegistry::getInstance()->getChartDataFamily($this->getChartType($itemParams))) return [];

        return InteractionKeys::getDimensions($report, array_column($this->getDimensions($itemParams, $dims == '221' ? 2 : 1), 'fieldid'));
    }

    /**
     * builds the interaction keys of the values of a dimension: the raw value of each value by the path of the field, an enum key for a translated enum label; null when the request asks for no keys or the field cannot be filtered by
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param string $fieldId the report field of the dimension
     * @param array $addReportParams the parameters the report is run with
     * @return callable(string|int): array<string, string|int>|null
     */
    private function getKeyBuilder($reportRunner, string $fieldId, array $addReportParams): ?callable
    {
        if (empty($addReportParams['interactionKeys'])) return null;

        $path = InteractionKeys::getDimensions($reportRunner->report, [$fieldId])[0]['path'] ?? null;
        if (!$path) return null;

        # the chart data groups the rows by the translated label of an enum
        $options = $reportRunner->getEnumValues($fieldId);
        $keysByLabel = is_array($options) ? array_flip(array_map('strval', $options)) : [];

        return fn($value): array => [$path => $keysByLabel[(string)$value] ?? $value];
    }

    /**
     * returns the chart of a report as the frontend renders it while its values are loading: its type and display settings without values
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $thisParams the chart as configured in the report designer
     * @return array{title: string, dimensional: int, type: string, smooth: bool, polar: bool, stacking: string, logarithmic: bool, waterfall: string, showValues: bool, shortValues: bool, funnelShare: string, showLegend: bool|null, legendPosition: string, precision: int|null, currencyId: string|null, colors: string[], renderer?: string, categoryCount: int|null, seriesCount: int|null}
     */
    public function getItemSettings($reportRunner, $thisParams): ?array
    {
        return $this->buildItemSettings($reportRunner, $thisParams);
    }

    /**
     * the type and display settings of the chart without values, for settings in the format of the spice charts; a subclass converting other settings never converts them twice
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $thisParams the chart as configured in the report designer
     * @return array{title: string, dimensional: int, type: string, smooth: bool, polar: bool, stacking: string, logarithmic: bool, waterfall: string, showValues: bool, shortValues: bool, funnelShare: string, showLegend: bool|null, legendPosition: string, precision: int|null, currencyId: string|null, colors: string[], renderer?: string, categoryCount: int|null, seriesCount: int|null}
     */
    private function buildItemSettings($reportRunner, array $thisParams): array
    {
        $isSingleSeries = in_array($this->getDimensionSetting($thisParams), self::SINGLE_SERIES_SETTINGS);
        $type = $this->getChartType($thisParams);
        $chartOptions = KReportFeatureRegistry::getInstance()->getChartOptions();
        $legend = $thisParams['legend'] ?? '';
        $format = $this->getChartFormat($reportRunner, $thisParams);

        # the stacking and the polar display are the suffixes of the type
        preg_match('/^(.+?)(Stacked|Percent)?(Polar)?$/', $type, $typeParts);
        $baseType = $typeParts[1];
        $isPolar = !empty($typeParts[3]);

        return [
            'title' => $thisParams['title'] ?? '',
            'dimensional' => $this->isDrawnAsSeries($thisParams) ? 2 : 1,
            # the single series chart draws a spline as a smoothed line, the chart with several series and a polar chart know the type itself
            'type' => $isSingleSeries && !$isPolar && $baseType == 'Spline' ? 'Line' : $baseType,
            'smooth' => $isSingleSeries && !$isPolar && $baseType == 'Spline',
            'polar' => $isPolar,
            'stacking' => strtolower($typeParts[2] ?? '') ?: 'none',
            'logarithmic' => ($thisParams['options']['logv'] ?? '') == 'on',
            # columns, bars, lines and splines side by side can be drawn as a waterfall growing from the bottom or falling from the top
            'waterfall' => in_array('waterfall', $chartOptions) && in_array($thisParams['waterfall'] ?? '', ['growing', 'falling']) && !$isPolar && empty($typeParts[2]) && in_array($baseType, ['Column', 'Bar', 'Line', 'Spline']) ? $thisParams['waterfall'] : 'none',
            'showValues' => ($thisParams['options']['showvalues'] ?? '') == 'on',
            'shortValues' => ($thisParams['options']['shortvalues'] ?? '') == 'on',
            # a doughnut of a single series can write the total of its values into its hole
            'showTotal' => $isSingleSeries && in_array($baseType, ['Doughnut', 'Doughnut180']) && ($thisParams['options']['showtotal'] ?? '') == 'on',
            # the percentage a funnel writes under its stages, the share of the first stage unless set otherwise
            'funnelShare' => in_array($thisParams['funnelshare'] ?? '', ['none', 'total', 'first']) ? $thisParams['funnelshare'] : 'first',
            # like the highcharts the legend is set to none or to the side it is rendered on
            'showLegend' => $legend == '' ? null : $legend != 'none',
            'legendPosition' => in_array($legend, ['top', 'bottom', 'left', 'right']) ? $legend : 'bottom',
            'precision' => $format['precision'],
            'currencyId' => $format['currencyId'],
            'colors' => SpiceUIChartColors::getCIManagerColors()
        ] + $this->getDataRenderer($thisParams) + $this->getKnownCounts($reportRunner, $thisParams);
    }

    /**
     * the renderer of a chart type drawn from data of its own, e.g. points or sankey; nothing for the types drawn from categories and series
     * @param array $params the chart as configured in the report designer
     * @return array{renderer?: string}
     */
    private function getDataRenderer(array $params): array
    {
        $type = $this->getChartType($params);
        $family = KReportFeatureRegistry::getInstance()->getChartDataFamily($type);

        return $family ? ['renderer' => $family->getRenderer($type)] : [];
    }

    /**
     * returns the number of categories and series the chart will show as far as they are known without running the report:
     * the data series as values without a dimension, every value of the dimension when empty values are shown
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $params the chart as configured in the report designer
     * @return array{categoryCount: int|null, seriesCount: int|null}
     */
    private function getKnownCounts($reportRunner, array $params): array
    {
        $dims = $this->getDimensionSetting($params);
        $dataSeriesCount = count(array_filter($params['dataseries'] ?? [], fn($series) => !empty($series['fieldid'])));

        if ($dims == '10N') return ['categoryCount' => $dataSeriesCount, 'seriesCount' => 1];

        $categoryCount = null;
        $dimension = $params['dimensions']['dimension1'] ?? null;
        if (!empty($dimension) && ($params['options']['emptyvalues'] ?? '') == 'on') {
            $values = $reportRunner->getEnumValues($dimension);
            if (is_array($values) && count($values) > 0) $categoryCount = count($values);
        }

        return ['categoryCount' => $categoryCount, 'seriesCount' => $dims == '21N' ? $dataSeriesCount : ($dims == '111' ? 1 : null)];
    }

    /**
     * returns the dimension setting of the chart as configured in the report designer, one dimension with one series when it is unknown
     * @param array $params the chart as configured in the report designer
     * @return string
     */
    private function getDimensionSetting(array $params): string
    {
        $offered = array_merge([], ...array_values(KReportFeatureRegistry::getInstance()->getChartTypes()));
        return in_array($params['dims'] ?? '', $offered, true) ? $params['dims'] : '111';
    }

    /**
     * the chart type the chart is drawn as: its type when an installed part offers it for the dimension setting of the chart, otherwise a column chart
     * @param array $params the chart as configured in the report designer
     * @return string
     */
    private function getChartType(array $params): string
    {
        $offered = KReportFeatureRegistry::getInstance()->getChartTypes()[$params['type'] ?? ''] ?? [];
        return in_array($this->getDimensionSetting($params), $offered, true) ? $params['type'] : 'Column';
    }

    /**
     * whether the chart is drawn with categories and series: a chart with several series, or an area of a single series, which the single series charts cannot draw
     * @param array $params the chart as configured in the report designer
     * @return bool
     */
    private function isDrawnAsSeries(array $params): bool
    {
        if (!in_array($this->getDimensionSetting($params), self::SINGLE_SERIES_SETTINGS)) return true;
        return in_array($this->getChartType($params), ['Area', 'AreaSpline']);
    }

    /**
     * the values of a single series as one series over their labels as categories, with their interaction keys as the keys of the categories
     * @param array<int, array{label: string, value: float, color: string|null, key?: array}> $items
     * @param string $title the title of the chart, the label of the series
     * @return array{categories: string[], series: array, categoryKeys?: array}
     */
    private function itemsAsSeries(array $items, string $title): array
    {
        $chart = [
            'categories' => array_column($items, 'label'),
            'series' => [['label' => $title, 'values' => array_column($items, 'value'), 'color' => $items[0]['color'] ?? null, 'plotType' => null, 'axis' => 'primary']],
        ];
        if (isset($items[0]['key'])) $chart['categoryKeys'] = array_column($items, 'key');
        return $chart;
    }

    /**
     * returns the values of the main dimension with their label and, when its field defines colors, their color
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $params the chart as configured in the report designer
     * @param string|int $snapshotId the snapshot the values are read from, 0 for the current values
     * @param array $addReportParams additional parameters the report is run with
     * @param string[] $schemeColors the colors of the scheme the values without a color of their own are given
     * @return array<int, array{label: string, value: float, color: string|null, key?: array<string, string|int>}>
     * @throws Exception
     */
    private function getItems($reportRunner, array $params, $snapshotId, array $addReportParams, array $schemeColors): array
    {
        $dimensions = $this->getDimensions($params, 1);
        $seriesFieldId = $params['dataseries'][0]['fieldid'] ?? null;
        if (empty($dimensions) || empty($seriesFieldId)) return [];

        $rawData = $this->getRawData($reportRunner, $params, $dimensions, [$params['dataseries'][0]], $snapshotId, $addReportParams);
        $chartData = $rawData['chartData'] ?? [];
        $colors = $this->fillMissingColors($this->getDimensionValueColors($reportRunner, $dimensions, array_keys($chartData)), $schemeColors);

        $buildKey = $this->getKeyBuilder($reportRunner, $dimensions[0]['fieldid'], $addReportParams);

        $items = [];
        foreach ($chartData as $dimensionId => $values) {
            $item = [
                'label' => $this->getDimensionLabel($reportRunner, $dimensions[0]['fieldid'], $dimensionId, $rawData['dimensions'][0]['values'][$dimensionId] ?? $dimensionId),
                'value' => (float)($values[$seriesFieldId] ?? 0),
                'color' => $colors[$dimensionId] ?? null
            ];
            if ($buildKey) $item['key'] = $buildKey($dimensionId);
            $items[] = $item;
        }

        return $items;
    }

    /**
     * returns one value per data series for a chart without a dimension, labeled with the name of its field and colored with
     * the color set on the data series
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $params the chart as configured in the report designer
     * @param string|int $snapshotId the snapshot the values are read from, 0 for the current values
     * @param array $addReportParams additional parameters the report is run with
     * @param string[] $schemeColors the colors of the scheme the values without a color of their own are given
     * @return array<int, array{label: string, value: float, color: string|null}>
     * @throws Exception
     */
    private function getValueItems($reportRunner, array $params, $snapshotId, array $addReportParams, array $schemeColors): array
    {
        $dataSeries = array_values(array_filter($params['dataseries'] ?? [], fn($series) => !empty($series['fieldid'])));
        if (empty($dataSeries)) return [];

        # without a dimension the chart data makes the data series the values of a dimension of their own
        $rawData = $this->getRawData($reportRunner, $params, [], $dataSeries, $snapshotId, $addReportParams);
        $fieldIds = array_column($dataSeries, 'fieldid');
        $configuredColors = array_column($dataSeries, 'color', 'fieldid');
        $colors = $this->fillMissingColors(array_map(fn($fieldId) => ($configuredColors[$fieldId] ?? '') ?: null, $fieldIds), $schemeColors);

        return array_map(fn($fieldId, $index) => [
            'label' => (string)($rawData['dimensions'][0]['values'][$fieldId] ?? $fieldId),
            'value' => (float)($rawData['chartData'][$fieldId]['value'] ?? 0),
            'color' => $colors[$index] ?? null
        ], $fieldIds, array_keys($fieldIds));
    }

    /**
     * returns the values of the main dimension as categories and the data series as series with a value per category: the
     * data series of the chart, or with a second dimension the values of that dimension
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $params the chart as configured in the report designer
     * @param string $dims the dimension setting of the chart, '21N' or '221'
     * @param string|int $snapshotId the snapshot the values are read from, 0 for the current values
     * @param array $addReportParams additional parameters the report is run with
     * @param string[] $schemeColors the colors of the scheme the series without a color of their own are given
     * @return array{categories: string[], series: array<int, array{label: string, values: float[], color: string|null, plotType: string|null, axis: string, precision: int|null, currencyId: string|null, key?: array}>, categoryKeys?: array<int, array<string, string|int>>}
     * @throws Exception
     */
    private function getSeries($reportRunner, array $params, string $dims, $snapshotId, array $addReportParams, array $schemeColors): array
    {
        $dimensions = $this->getDimensions($params, $dims == '221' ? 2 : 1);
        $dataSeries = array_values(array_filter($params['dataseries'] ?? [], fn($series) => !empty($series['fieldid'])));
        if ($dims == '221') $dataSeries = array_slice($dataSeries, 0, 1);
        if (count($dimensions) < ($dims == '221' ? 2 : 1) || empty($dataSeries)) {
            return ['categories' => [], 'series' => []];
        }

        $rawData = $this->getRawData($reportRunner, $params, $dimensions, $dataSeries, $snapshotId, $addReportParams);
        $chartData = $rawData['chartData'] ?? [];
        $seriesIds = array_map('strval', array_keys($rawData['dataseries'] ?? []));
        $colors = $this->fillMissingColors($this->getSeriesColors($reportRunner, $dimensions, $dataSeries, $seriesIds), $schemeColors);

        $categories = [];
        foreach (array_keys($chartData) as $dimensionId) {
            $categories[] = $this->getDimensionLabel($reportRunner, $dimensions[0]['fieldid'], $dimensionId, $rawData['dimensions'][0]['values'][$dimensionId] ?? $dimensionId);
        }

        $seriesById = $dims == '221' ? $this->sortSecondDimensionSeries($rawData['dataseries'] ?? []) : ($rawData['dataseries'] ?? []);

        # the data series of one dimension bring the type they are rendered as and their axis, the values of a second dimension do not
        $seriesSettings = $dims == '21N' ? array_column($dataSeries, null, 'fieldid') : [];

        $buildCategoryKey = $this->getKeyBuilder($reportRunner, $dimensions[0]['fieldid'], $addReportParams);
        $buildSeriesKey = $dims == '221' ? $this->getKeyBuilder($reportRunner, $dimensions[1]['fieldid'], $addReportParams) : null;

        # rendering a data series as another type and on a secondary axis is an option of more
        $isCombo = in_array('combo', KReportFeatureRegistry::getInstance()->getChartOptions());

        $series = [];
        foreach ($seriesById as $seriesId => $seriesData) {
            $settings = $seriesSettings[$seriesId] ?? [];
            # the data series of one dimension are fields of their own and are written in their own format
            $format = $settings ? $this->getValueFormat($reportRunner, $seriesId, $settings['chartfunction'] ?? '-') : ['precision' => null, 'currencyId' => null];
            $series[] = $format + [
                'label' => $dims == '221'
                    ? $this->getDimensionLabel($reportRunner, $dimensions[1]['fieldid'], $seriesId, $seriesId)
                    : (string)($seriesData['name'] ?: $seriesId),
                'values' => array_map(fn($values) => (float)($values[$seriesId] ?? 0), array_values($chartData)),
                'color' => $colors[(string)$seriesId] ?? null,
                'plotType' => $isCombo ? ($settings['renderer'] ?? '') ?: null : null,
                'axis' => $isCombo && ($settings['axis'] ?? '') == 'S' ? 'secondary' : 'primary'
            ];
            if ($buildSeriesKey) $series[array_key_last($series)]['key'] = $buildSeriesKey($seriesId);
        }

        $chart = ['categories' => $categories, 'series' => $series];
        if ($buildCategoryKey) $chart['categoryKeys'] = array_map($buildCategoryKey, array_keys($chartData));
        return $chart;
    }

    /**
     * returns the colors of the series: the colors of the values of the second dimension, or the colors set on the data series
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $dimensions the dimensions of the chart
     * @param array $dataSeries the data series as configured in the report designer
     * @param string[] $seriesIds the series as the chart data delivers them
     * @return array<string, string|null>
     * @throws Exception
     */
    private function getSeriesColors($reportRunner, array $dimensions, array $dataSeries, array $seriesIds): array
    {
        if (count($dimensions) > 1) return $this->getSecondDimensionColors($reportRunner, $dimensions, $seriesIds);

        $configuredColors = array_column($dataSeries, 'color', 'fieldid');

        return array_combine($seriesIds, array_map(fn($seriesId) => ($configuredColors[$seriesId] ?? '') ?: null, $seriesIds));
    }

    /**
     * returns the configured dimensions of the chart as the chart data expects them
     * @param array $params the chart as configured in the report designer
     * @param int $count the number of dimensions the chart has
     * @return array<int, array{fieldid: string}>
     */
    private function getDimensions(array $params, int $count): array
    {
        $dimensions = [];
        for ($index = 1; $index <= $count; $index++) {
            $fieldId = $params['dimensions']["dimension$index"] ?? null;
            if (!empty($fieldId)) $dimensions[] = ['fieldid' => $fieldId];
        }

        return $dimensions;
    }

    /**
     * runs the report and returns the values of the data series per dimension value
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $params the chart as configured in the report designer
     * @param array $dimensions the dimensions of the chart
     * @param array $dataSeries the data series as configured in the report designer
     * @param string|int $snapshotId the snapshot the values are read from, 0 for the current values
     * @param array $addReportParams additional parameters the report is run with
     * @return array{chartData: array, dimensions: array, dataseries: array}
     * @throws Exception
     */
    private function getRawData($reportRunner, array $params, array $dimensions, array $dataSeries, $snapshotId, array $addReportParams): array
    {
        $series = [];
        foreach ($dataSeries as $thisSeries) {
            $series[$thisSeries['fieldid']] = [
                'fieldid' => $thisSeries['fieldid'],
                'name' => $thisSeries['name'] ?? '',
                'chartfunction' => $thisSeries['chartfunction'] ?? '-'
            ];
        }

        $chartParams = ['showEmptyValues' => ($params['options']['emptyvalues'] ?? '') == 'on'];
        if (!empty($params['context'])) $chartParams['context'] = $params['context'];

        return (new KReportChartData())->getChartData($reportRunner, $snapshotId, $chartParams, $dimensions, $series, $addReportParams);
    }

    /**
     * returns the label of a dimension value, the label of its node for a field backed by a category tree
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param string $fieldId the report field of the dimension
     * @param string|int $value the dimension value as the chart data delivers it
     * @param string|int|null $label the label the chart data delivers for the value
     * @return string
     */
    private function getDimensionLabel($reportRunner, string $fieldId, $value, $label): string
    {
        $module = $reportRunner->getFieldModuleById($fieldId);

        return (string)($module ? SpiceUtils::renderCategoryTreeSingleValue($value, $module, $reportRunner->getFieldNameById($fieldId)) : $label);
    }

    /**
     * returns the format of the chart, the one of its data series when all of them share it, otherwise plain numbers in the
     * decimals of the user
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $params the chart as configured in the report designer
     * @return array{precision: int|null, currencyId: string|null}
     */
    private function getChartFormat($reportRunner, array $params): array
    {
        $dataSeries = array_filter($params['dataseries'] ?? [], fn($series) => !empty($series['fieldid']));
        $formats = array_map(fn($series) => $this->getValueFormat($reportRunner, $series['fieldid'], $series['chartfunction'] ?? '-'), $dataSeries);
        $distinct = array_unique(array_map('serialize', $formats));

        return count($distinct) == 1 ? reset($formats) : ['precision' => null, 'currencyId' => null];
    }

    /**
     * returns how the values of a report field are written as spice writes numbers: the decimals, none for integers and
     * counts and the default ones of the user when undefined, and the currency, the system currency for currency fields
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param string $fieldId the report field of the data series
     * @param string $chartFunction the function the values are aggregated with
     * @return array{precision: int|null, currencyId: string|null}
     */
    private function getValueFormat($reportRunner, string $fieldId, string $chartFunction): array
    {
        if ($chartFunction == 'COUNT') return ['precision' => 0, 'currencyId' => null];

        $renderer = $reportRunner->fieldTypes()->getRenderer($reportRunner->getFieldTypeById($fieldId), $fieldId);
        # an average of integers has decimals
        $isInteger = in_array($renderer, ['kintRenderer', 'kcurrencyintRenderer']) && $chartFunction != 'AVG';
        # the report values of a currency field are in the system currency, its id is -99
        $currencyId = in_array($renderer, ['kcurrencyRenderer', 'kcurrencyintRenderer']) ? '-99' : null;

        return ['precision' => $isInteger ? 0 : null, 'currencyId' => $currencyId];
    }
}
