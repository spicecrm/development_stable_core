<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Plugins\Visualization\spicecharts;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\KReports\interfaces\AiCapabilityInterface;

/**
 * describes the charts of a report to the AI report agent: the layouts of the chart panels and how a chart reads the columns of the report; the chart types come from the chart type families
 */
class SpiceChartsAiCapability implements AiCapabilityInterface
{
    /**
     * spicecharts: the charts of a report
     * @return string
     */
    public static function getId(): string
    {
        return 'spicecharts';
    }

    /**
     * the layouts with their number of panels and the rules of a chart
     * @return array{area: string, instructions: string, available: array{layouts: array<string, int>, options: array<string, string>, legend: string[]}}
     */
    public function getAiCapability(): array
    {
        return [
            'area' => 'visualization_params',
            'instructions' => 'Add charts only when the request asks for a chart, otherwise leave visualization_params as {"layout": "1x1", "chartheight": 400, "charts": []}. layout is one of the layouts listed, the number of charts must not exceed its panels, and every chart sets panel to its 1-based slot. A chart type is one of the chartTypes of the chart type families, and only for one of the dimension settings listed with it: 111 one dimension with one dataseries, 10N several dataseries without a dimension (every dataseries becomes one value), 21N one dimension with several dataseries (one series each), 221 two dimensions with one dataseries (one series per value of dimension2), 220 two dimensions without a dataseries, 331 three dimensions with one dataseries. '
                . 'dimension1, dimension2 and dimension3 are fieldids of existing listfields columns, for the category types columns with groupby "yes"; every dataseries names the fieldid of an existing column, normally an aggregated one. chartfunction aggregates the report rows again per dimension value: for a column the query already aggregates with COUNT or SUM it is always SUM (COUNT would count the rows, e.g. 1 for every month, and a filled empty period would count as 1), MAX for MAX, MIN for MIN, AVG for AVG, and SUM for a plain numeric column. A chart option (combo, waterfall) may only be used when a family lists it. options is a map of the flags listed, each set to "on". The colors are the corporate colors of the system and are not set. '
                . 'Every chart is {"panel": <slot>, "title": "", "type": "<chart type>", "dataseries": [{"fieldid": "<column>", "name": "", "chartfunction": "SUM, or MAX, MIN or AVG for such a column", "meaning": "value", "axis": "P", "renderer": ""}], "options": {}, "context": "", "legend": "<one of legend>", "funnelshare": "first", "waterfall": "none", "dimensions": {"dimension1": "<column or null>", "dimension2": null, "dimension3": null}}; axis, renderer, funnelshare and waterfall keep these values unless a chart type family or chart option describes another.',
            'available' => [
                'layouts' => $this->getLayouts(),
                'options' => [
                    'showvalues' => 'writes the values into the chart',
                    'shortvalues' => 'writes the values short, e.g. 1.2k',
                    'showtotal' => 'Doughnut and Doughnut180 with one series: writes the total into the center',
                    'logv' => 'logarithmic value axis',
                    'emptyvalues' => 'shows the categories without values',
                ],
                'legend' => ['none', 'top', 'bottom', 'left', 'right'],
            ],
        ];
    }

    /**
     * the layouts of the chart panels with their number of panels
     * @return array<string, int>
     */
    private function getLayouts(): array
    {
        $db = DBManagerFactory::getInstance();
        $layouts = [];
        $result = $db->query('SELECT name, items FROM syskreportlayouts ORDER BY sequence, name');
        while ($row = $db->fetchByAssoc($result)) {
            $layouts[$row['name']] = count(json_decode(html_entity_decode((string)$row['items'], ENT_QUOTES), true) ?: []);
        }
        return $layouts;
    }
}
