<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Plugins\Visualization\spicecharts;

use SpiceCRM\modules\KReports\interfaces\AiCapabilityInterface;
use SpiceCRM\modules\KReports\interfaces\ChartTypeInterface;

/**
 * the chart types of the core: column, bar, line, spline, area, pie and doughnut, with one dimension only
 */
class BasicChartTypes implements ChartTypeInterface, AiCapabilityInterface
{
    use ChartTypeAiCapability;

    /**
     * basic: the chart types of the core
     * @return string
     */
    public static function getId(): string
    {
        return 'basic';
    }

    /**
     * column, bar, line, spline, area, pie and doughnut for one dimension with one series and for several values without a dimension
     * @return array<string, string[]>
     */
    public function getChartTypes(): array
    {
        return array_fill_keys(['Column', 'Bar', 'Line', 'Spline', 'Area', 'Pie', 'Doughnut'], ['111', '10N']);
    }

    /**
     * the core adds no options
     * @return string[]
     */
    public function getChartOptions(): array
    {
        return [];
    }

    /**
     * when to use the chart types of the family, for the AI report agent
     * @return string
     */
    protected function getAiInstructions(): string
    {
        return 'Column for comparisons, Bar for comparisons with long category names, Line, Spline and Area for developments over time, Pie and Doughnut for shares of a whole with few categories.';
    }
}
