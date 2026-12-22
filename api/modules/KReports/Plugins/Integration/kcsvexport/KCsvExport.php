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

namespace SpiceCRM\modules\KReports\Plugins\Integration\kcsvexport;

use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\KReports\interfaces\ExporterInterface;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * exports the records of a report as a csv file
 */
class KCsvExport implements ExporterInterface
{
    /**
     * kcsvexport: the csv export
     * @return string
     */
    public static function getId(): string
    {
        return 'kcsvexport';
    }

    /**
     * the csv content of the report; sends the download headers with a file name built from the report name and the time
     * @param ReportRunner $reportRunner
     * @param array{dynamicoptions?: string, dynamicols?: string, parentbeanId?: string, parentbeanModule?: string} $requestParams
     * @return string
     */
    public function export(ReportRunner $reportRunner, array $requestParams): array|string|bool|null
    {
        $config = SpiceConfig::getInstance()->config['KReports'] ?? [];
        if (!empty($config['csvmemorylimit'])) ini_set('memory_limit', $config['csvmemorylimit']);
        if (!empty($config['csvmaxruntime'])) ini_set('max_execution_time', $config['csvmaxruntime']);

        if (isset($requestParams['dynamicoptions'])) {
            $reportRunner->whereOverride = json_decode(html_entity_decode($requestParams['dynamicoptions']), true);
        }

        $parentBean = null;
        if (isset($requestParams['parentbeanId']) && isset($requestParams['parentbeanModule'])) {
            /** @var SpiceBean $parentBean */
            $parentBean = BeanFactory::getBean($requestParams['parentbeanModule'], $requestParams['parentbeanId']);
        }

        $dynamicolsOverride = '';
        if (!empty($requestParams['dynamicols'])) {
            $dynamicolsOverride = html_entity_decode($requestParams['dynamicols'], ENT_QUOTES, 'UTF-8');
        }

        $filename = preg_replace("/(\W)/", "", $reportRunner->report->name . "_" . date("Ymd_His")) . ".csv";
        header('Content-type: application/ms-excel');
        header('Content-Disposition: attachment; filename=' . $filename);

        return KCsvExportWriter::build($reportRunner, $dynamicolsOverride, $parentBean);
    }
}
