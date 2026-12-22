<?php

/* * *******************************************************************************
* This file is part of KReporter. KReporter is an enhancement developed
* by SpiceCRM Flexco. All rights are (c) 2016 by SpiceCRM Flexco.
*
* This Version of the KReporter is licensed software and may only be used in
* alignment with the License Agreement received with this Software.
* This Software is copyrighted and may not be further distributed without
* witten consent of SpiceCRM Flexco.
*
* You can contact us at info@kreporter.org
******************************************************************************* */

namespace SpiceCRM\modules\KReports\Plugins\prototypes;

use SpiceCRM\modules\KReports\KReport;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\modules\KReports\ReportFilter\InteractionKeys;
use SpiceCRM\modules\KReports\interfaces\InteractiveInterface;
use SpiceCRM\modules\KReports\interfaces\PresentationInterface;

/**
 * base of the presentations: no metadata of its own and no export of its own, so the default export is used; every presentation shows the records of the report, so a click on a record can filter by its dimensions
 */
abstract class KReportPresentationPlugin implements PresentationInterface, InteractiveInterface
{
    /**
     * the list fields of the report a click on a record can filter by
     * @param KReport $report
     * @param array $itemParams not used by presentations
     * @return array<int, array{fieldid: string, path: string, name: string}>
     */
    public function getInteractiveDimensions(KReport $report, array $itemParams = []): array
    {
        return InteractionKeys::getDimensions($report);
    }

    /**
     * the presentation adds no metadata
     * @param ReportRunner $reportRunner
     * @return array
     */
    public function getPresentationMetaData($reportRunner)
    {
        return [];
    }

    /**
     * the presentation has no export of its own
     * @param ReportRunner $reportRunner
     * @param string $dynamicols
     * @param bool $renderFields
     * @param SpiceBean|null $parentBean
     * @return array|false
     */
    public function getExportData($reportRunner, $dynamicols = '', $renderFields = true, $parentBean = null)
    {
        return false;
    }
}
