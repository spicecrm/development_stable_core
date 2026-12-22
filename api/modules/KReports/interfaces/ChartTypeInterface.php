<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\interfaces;

/**
 * a family of chart types of the spice charts of the reporter: the types it offers for each dimension setting and the options it adds; a class of more or custom with the id of a core class replaces it
 */
interface ChartTypeInterface
{
    /**
     * the id of the family, e.g. basic
     * @return string
     */
    public static function getId(): string;

    /**
     * the chart types of the family with the dimension settings each is offered for: 111 one dimension with one series, 10N several values without a dimension, 21N one dimension with several values, 221 two dimensions with one series, 220 two dimensions without a series, 331 three dimensions with one series
     * @return array<string, string[]>
     */
    public function getChartTypes(): array;

    /**
     * the chart options the family adds: waterfall draws columns, bars, lines and splines as a waterfall, combo renders a data series as another type and on a secondary axis
     * @return string[]
     */
    public function getChartOptions(): array;
}
