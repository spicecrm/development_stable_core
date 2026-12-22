<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\interfaces;

use SpiceCRM\modules\KReports\KReport;


/**
 * a presentation or visualization whose rows or data points can be clicked: it names the dimensions behind them, and returns an interaction key with each row or data point when the client asks for the keys
 */
interface InteractiveInterface
{
    /**
     * the columns or series that can be clicked, with the field path behind each
     * @param KReport $report the definition of the report
     * @param array $itemParams the settings of the visualization item, empty for a presentation
     * @return array<int, array{fieldid: string, path: string, name: string}>
     */
    public function getInteractiveDimensions(KReport $report, array $itemParams = []): array;
}
