<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\interfaces;

use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * a presentation of a report (standard, grouped, tree, pivot ...), registered by its id in the feature registry
 */
interface PresentationInterface
{
    /**
     * the id reports store for this presentation in listtype and presentation_params.plugin, e.g. standard; a class of KReports more or custom with the id of a core class replaces it
     * @return string
     */
    public static function getId(): string;

    /**
     * the metadata the presentation adds to the presentation response of the report, e.g. its columns or groupings
     * @param ReportRunner $reportRunner the run of the report whose rows were read
     * @return array
     */
    public function getPresentationMetaData($reportRunner);

    /**
     * the data of the report as the presentation shows it, for an export; false when the presentation has no export of its own and the default export is used
     * @param ReportRunner $reportRunner a run of the report
     * @param string $dynamicols the columns as the user arranged them in the grid, as json
     * @param bool $renderFields whether the values are rendered for display
     * @param SpiceBean|null $parentBean the record the report runs for
     * @return array|false
     */
    public function getExportData($reportRunner, $dynamicols = '', $renderFields = true, $parentBean = null);
}
