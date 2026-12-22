<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\interfaces;

use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * an export of the data of a report (csv, excel, pdf, target list, BigQuery ...), registered by its id in the feature registry
 */
interface ExporterInterface
{
    /**
     * the id reports store for this export in integration_params, e.g. kcsvexport; a class of KReports more or custom with the id of a core class replaces it
     * @return string
     */
    public static function getId(): string;

    /**
     * exports the report; a file export writes its content and headers itself or returns it, a data export returns its result
     * @param ReportRunner $reportRunner a run of the report, already checked for view access
     * @param array $requestParams the query and body parameters of the request, e.g. dynamicoptions, dynamicols, parentbeanId, parentbeanModule
     * @return array|string|bool|null the response body: an array is sent as json, a string as it is, an empty result answers 500
     * @throws \Exception when the export fails
     */
    public function export(ReportRunner $reportRunner, array $requestParams): array|string|bool|null;
}
