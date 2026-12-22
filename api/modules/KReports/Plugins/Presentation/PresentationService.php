<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Plugins\Presentation;

use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\modules\KReports\KReport;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;
use SpiceCRM\modules\KReports\ReportRunner\RunRequest;
use SpiceCRM\modules\KReports\interfaces\InteractiveInterface;
use SpiceCRM\modules\KReports\KReportFeatureRegistry;

/**
 * the rows, the field metadata, the totals and the count of a report as its presentation shows them
 */
class PresentationService
{
    /**
     * the presentation data of a report, with the conditions, dynamic options, saved filter or runtime filters of the request applied, and the interaction key of every record when the request asks for them
     * @param string $reportId
     * @param array $requestParams the query or body parameters of the viewer request
     * @return array{records: array, metaData: array, reportmetadata: array, recordtotal?: array|false, count: int|string, interaction?: array{dimensions: array}}
     * @throws BadRequestException when the runtime filters cannot be read or are not allowed
     * @throws NotFoundException when the report does not exist
     * @throws ForbiddenException when the user may not view the report
     * @throws \Exception when a date interval condition cannot be built
     */
    public function getPresentation(string $reportId, array $requestParams): array
    {
        $report = KReport::getViewable($reportId);
        $reportRunner = $report->createRunner();
        $snapshotId = $requestParams['snapshotid'] ?? '0';

        $reportParams = RunRequest::apply($reportRunner, $requestParams, 0);
        $presentation = KReportFeatureRegistry::getInstance()->getPresentationForReport($reportRunner);
        if (!empty($reportParams['interactionKeys']) && $presentation instanceof InteractiveInterface) {
            $reportParams['interactionDimensions'] = $presentation->getInteractiveDimensions($reportRunner->report);
        }

        $data = ['records' => $report->getResults($reportParams, (string)$snapshotId, reportRunner: $reportRunner)];
        if (isset($reportParams['interactionDimensions'])) $data['interaction'] = ['dimensions' => $reportParams['interactionDimensions']];

        $linkArray = $reportRunner->buildLinkArray($reportRunner->queryBuilder->queryArray['root']['kQuery']->fieldArray);
        $data['metaData'] = array_merge(
            ['totalProperty' => 'count', 'root' => 'records', 'fields' => $this->getRecordFields($reportRunner, $linkArray)],
            $presentation?->getPresentationMetaData($reportRunner) ?? []
        );
        $data['reportmetadata'] = [
            'presentation_params' => $reportRunner->report->getPresentationParams(),
            'fields' => $this->getListFields($reportRunner, $linkArray),
        ];

        if ($reportRunner->queryBuilder->summarySelectString != '') {
            $db = DBManagerFactory::getInstance();
            $recordTotal = $db->fetchByAssoc($db->query($reportRunner->queryBuilder->summarySelectString));
            if (is_array($recordTotal)) {
                $reportRunner->processFormulas($recordTotal);
                $data['recordtotal'] = $recordTotal;
            }
        }

        $countParams = ['start' => $requestParams['start'], 'limit' => $requestParams['limit']];
        if (isset($reportParams['parentbean'])) $countParams['parentbean'] = $reportParams['parentbean'];
        if (isset($reportParams['filterSet'])) $countParams['filterSet'] = $reportParams['filterSet'];
        $data['count'] = $report->getResultCount($countParams, (string)$snapshotId, reportRunner: $reportRunner);

        return $data;
    }

    /**
     * the name, the type for sorting and the link of every column of the records
     * @param ReportRunner $reportRunner
     * @param array $linkArray the link information by field id
     * @return array<int, array{name: string, type: string, linkInfo?: string}>
     */
    private function getRecordFields(ReportRunner $reportRunner, array $linkArray): array
    {
        $fields = [];
        foreach ($reportRunner->queryBuilder->queryArray['root']['kQuery']->fieldArray as $fieldId => $fieldName) {
            $field = ['name' => $fieldName, 'type' => $this->getSortType($reportRunner->fieldNameMap[$fieldId] ?? [])];
            if (isset($linkArray[$fieldId])) $field['linkInfo'] = json_encode($linkArray[$fieldId]);
            $fields[] = $field;
        }
        return $fields;
    }

    /**
     * the type a column is sorted by: the override type when set, string for a custom or SQL function, otherwise from the field type
     * @param array $fieldMap the entry of the field in the field name map of the run
     * @return string integer, number, category or string
     */
    private function getSortType(array $fieldMap): string
    {
        $hasOverrideType = strlen($fieldMap['overridetype'] ?? '') > 1;
        if (!$hasOverrideType && (($fieldMap['customFunction'] ?? '') != '' || ($fieldMap['sqlFunction'] ?? '') != '')) return 'string';

        return match ($hasOverrideType ? $fieldMap['overridetype'] : ($fieldMap['type'] ?? '')) {
            'int', 'currencyint' => 'integer',
            'currency', 'percentage', 'number', 'float' => 'number',
            'category' => 'category',
            default => 'string',
        };
    }

    /**
     * the list fields of the report with their renderer, type and link for the viewer
     * @param ReportRunner $reportRunner
     * @param array $linkArray the link information by field id
     * @return array[]
     */
    private function getListFields(ReportRunner $reportRunner, array $linkArray): array
    {
        $fields = [];
        foreach ($reportRunner->report->getListFields() as $listField) {
            $fieldId = $listField['fieldid'];
            $fields[] = [
                'fieldid' => $fieldId,
                'fieldname' => $listField['fieldname'],
                'fieldrenderer' => $reportRunner->fieldTypes()->getRenderer($reportRunner->getFieldTypeById($fieldId), $fieldId),
                'name' => $listField['name'],
                'type' => !empty($listField['overridetype']) && $listField['overridetype'] != '-' ? $listField['overridetype'] : $reportRunner->fieldNameMap[$fieldId]['type'],
                # the domain validation of an enum whose options do not come from the field, e.g. a JSON value typed by its schema
                'options' => $reportRunner->fieldNameMap[$fieldId]['options'] ?? '',
                'display' => $listField['display'],
                'width' => $listField['width'],
                'path' => $listField['path'],
                'sort' => $listField['sort'],
                'sortpriority' => $listField['sortpriority'] ?? '',
                'link' => $listField['link'],
                'linkinfo' => $linkArray[$fieldId] ?? [],
                'component' => $listField['component'],
            ];
        }
        return $fields;
    }
}
