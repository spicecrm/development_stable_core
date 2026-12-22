<?php
/***** SPICE-KREPORTER-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports;

use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\modules\KReports\ReportValidator\CustomSqlChecker;
use SpiceCRM\modules\KReports\ReportValidator\FormulaChecker;
use SpiceCRM\modules\KReports\ReportFormatter\ResultFormatter;
use SpiceCRM\modules\KReports\ReportFormatter\ResultFormat;
use SpiceCRM\modules\KReports\ReportRunner\SnapshotService;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;
use SpiceCRM\modules\KReports\Migration\KReportsChartMigration;

class KReport extends SpiceBean
{
    /**
     * the decoded JSON fields of the report with the raw value they were decoded from, so a field is decoded again only after it changed
     * @var array<string, array{raw: string, value: array}>
     */
    private array $decodedFields = [];

    /**
     * the list fields of the report, in the order they are stored
     * @return array<int, array<string, mixed>>
     */
    public function getListFields(): array
    {
        return $this->decodeField('listfields');
    }

    /**
     * the list fields of the report by their field id
     * @return array<string, array<string, mixed>>
     */
    public function getListFieldsById(): array
    {
        return array_column(array_filter($this->getListFields(), fn(array $listField): bool => isset($listField['fieldid'])), null, 'fieldid');
    }

    /**
     * the list field with the given id, or null when the report does not list it
     * @param string $fieldId
     * @return array<string, mixed>|null
     */
    public function getListField(string $fieldId): ?array
    {
        return $this->getListFieldsById()[$fieldId] ?? null;
    }

    /**
     * the where conditions of the report
     * @return array<int, array<string, mixed>>
     */
    public function getWhereConditions(): array
    {
        return $this->decodeField('whereconditions');
    }

    /**
     * the where groups of the report
     * @return array<int, array<string, mixed>>
     */
    public function getWhereGroups(): array
    {
        return $this->decodeField('wheregroups');
    }

    /**
     * the list fields of the union modules of the report
     * @return array<int, array<string, mixed>>
     */
    public function getUnionListFields(): array
    {
        return $this->decodeField('unionlistfields');
    }

    /**
     * the options of the report, e.g. the ACL check level or whether deleted records are shown
     * @return array<string, mixed>
     */
    public function getReportOptions(): array
    {
        return $this->decodeField('reportoptions');
    }

    /**
     * the settings of the presentation of the report
     * @return array<string, mixed>
     */
    public function getPresentationParams(): array
    {
        return $this->decodeField('presentation_params');
    }

    /**
     * the layout and the panels of the visualization of the report
     * @return array<string|int, mixed>
     */
    public function getVisualizationParams(): array
    {
        return $this->decodeField('visualization_params');
    }

    /**
     * the settings of the integration plugins of the report, e.g. drilldown links or the BigQuery export
     * @return array<string, mixed>
     */
    public function getIntegrationParams(): array
    {
        return $this->decodeField('integration_params');
    }

    /**
     * a report the current user may view, for every route that runs or shows a report
     * @param string $reportId
     * @return KReport
     * @throws NotFoundException when the report does not exist
     * @throws ForbiddenException when the user may not view the report
     */
    public static function getViewable(string $reportId): KReport
    {
        /** @var KReport|false $report */
        $report = $reportId !== '' ? BeanFactory::getBean('KReports', $reportId) : false;
        if (!$report) {
            throw new NotFoundException('report not found');
        }
        if (!$report->ACLAccess('view')) {
            throw new ForbiddenException('not allowed to view report');
        }
        return $report;
    }

    /**
     * the field name at the end of a field path, e.g. name of root:Accounts::field:name
     * @param string $path
     * @return string
     */
    public static function fieldNameFromPath(string $path): string
    {
        return substr($path, strrpos($path, ':') + 1);
    }

    /**
     * the formula text of a report field, null when the field has no formula
     * @param array $listField one entry of the list fields of a report
     * @return string|null
     */
    public static function decodeFormula(array $listField): ?string
    {
        if (empty($listField['formulavalue'])) return null;

        # stored base64 and url encoded since 2012, older reports hold the plain formula
        $decoded = base64_decode($listField['formulavalue'], true);

        return $decoded === false ? $listField['formulavalue'] : (rawurldecode($decoded) ?: $listField['formulavalue']);
    }

    /**
     * one JSON field of the bean decoded, which holds HTML entities; an empty or invalid value is an empty array
     * @param string $field the name of the bean field
     * @return array
     */
    private function decodeField(string $field): array
    {
        $raw = (string)($this->$field ?? '');
        if (($this->decodedFields[$field]['raw'] ?? null) !== $raw) {
            $decoded = $raw === '' ? null : json_decode(html_entity_decode($raw, ENT_QUOTES, 'UTF-8'), true);
            $this->decodedFields[$field] = ['raw' => $raw, 'value' => is_array($decoded) ? $decoded : []];
        }
        return $this->decodedFields[$field]['value'];
    }


    /**
     * whether the snapshots plugin is active for the report, so users may take snapshots of its data
     * @return bool
     */
    public function hasSnapshots(): bool
    {
        return ($this->getIntegrationParams()['activePlugins']['ksnapshots'] ?? 0) == 1;
    }

    /**
     * runs the report and stores its rows as a new snapshot
     * @return string the id of the snapshot
     * @throws \Exception when a date interval condition cannot be built
     */
    public function takeSnapshot(): string
    {
        return SnapshotService::take($this->createRunner());
    }

    /**
     * a new run of the report with its definition as it is now, for a caller that prepares it (e.g. with the conditions of a request) before passing it to getResults(); each run holds its own state
     * @return ReportRunner
     */
    public function createRunner(): ReportRunner
    {
        return new ReportRunner($this);
    }

    /**
     * runs the exporter with the given id on the report and returns what it produced: an array for a json answer, a string for a file, empty when the export failed
     * @param string $exporterId the id of the exporter in the feature registry, e.g. kcsvexport
     * @param array $requestParams the parameters of the request, e.g. the conditions the user set
     * @return array|string|false|null
     * @throws NotFoundException when the exporter is not installed
     * @throws \Exception when the export fails
     */
    public function export(string $exporterId, array $requestParams = []): mixed
    {
        $exporter = KReportFeatureRegistry::getInstance()->getExporter($exporterId);
        if (!$exporter) {
            throw new NotFoundException("The report export $exporterId is not installed.");
        }

        return $exporter->export($this->createRunner(), $requestParams);
    }

    /**
     * runs the report and returns its results, from the database or from a snapshot, raw or formatted for an output without frontend
     * @param array $parameters start, limit, additionalFilter, additionalGroupBy, interactionDimensions and the parameters of the query
     * @param string $snapshotId the snapshot to read, 0 or current for the database
     * @param ResultFormat $format
     * @param ReportRunner|null $reportRunner a run prepared by the caller, e.g. with the conditions of a request; a new run of the definition otherwise
     * @return array<int, array<string, mixed>>
     * @throws DatabaseException when the database refuses the query of the report
     * @throws \Exception when a date interval condition cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function getResults(array $parameters = [], string $snapshotId = '0', ResultFormat $format = ResultFormat::Raw, ?ReportRunner $reportRunner = null): array
    {
        $reportRunner ??= $this->createRunner();
        $rows = self::isSnapshot($snapshotId) ? SnapshotService::getRows($reportRunner, $snapshotId, $parameters) : $reportRunner->getRows($parameters);

        return match ($format) {
            ResultFormat::Raw => $rows,
            ResultFormat::Formatted => (new ResultFormatter($reportRunner))->formatRows($rows),
            ResultFormat::Translated => (new ResultFormatter($reportRunner))->translateEnums($rows),
        };
    }

    /**
     * the number of results of the report, from the database or from a snapshot; a string when the count query of the report delivers it
     * @param array $parameters additionalFilter, additionalGroupBy and the parameters of the query
     * @param string $snapshotId the snapshot to read, 0 or current for the database
     * @param ReportRunner|null $reportRunner a run prepared by the caller, e.g. with the conditions of a request; a new run of the definition otherwise
     * @return int|string
     * @throws \Exception when a date interval condition cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function getResultCount(array $parameters = [], string $snapshotId = '0', ?ReportRunner $reportRunner = null): int|string
    {
        if (self::isSnapshot($snapshotId)) return SnapshotService::getRowCount($snapshotId);
        return ($reportRunner ?? $this->createRunner())->getRowCount($parameters);
    }

    /**
     * whether the results are read from a snapshot instead of the database
     * @param string $snapshotId
     * @return bool
     */
    private static function isSnapshot(string $snapshotId): bool
    {
        return !in_array($snapshotId, ['', '0', 'current'], true);
    }

    /**
     * saves the report with its chart panels converted to SpiceCharts, refusing a sensitive field and custom SQL that reads a system, config, log or unknown table or a sensitive field; the report is not checked again when it runs
     * @param bool $notify
     * @param bool $fts_index_bean
     * @throws BadRequestException when a column or condition reads a sensitive field or uses custom SQL a report may not run, or a formula is not valid
     */
    function save($notify = true, $fts_index_bean = true)
    {
        $violations = (new CustomSqlChecker())->listViolations($this);
        if (!empty($violations)) {
            throw new BadRequestException('The report uses custom SQL that is not allowed: ' . implode('; ', $violations));
        }

        $formulaViolations = (new FormulaChecker())->listViolations($this->getListFields());
        if (!empty($formulaViolations)) {
            throw new BadRequestException('The report uses a formula that is not allowed: ' . implode('; ', array_map(fn(array $violation): string => "{$violation['field']}: {$violation['message']}", $formulaViolations)));
        }

        $this->visualization_params = KReportsChartMigration::convertVisualizationParams($this->visualization_params);
        parent::save($notify, $fts_index_bean);
    }

    /**
     * whether the current user may see the SQL the report generates: its author or an administrator
     * @return bool
     */
    public function canAnalyzeQuery(): bool
    {
        # isAdmin() honours an administrator working as a regular user, like the administration routes do
        return AuthenticationController::getInstance()->isAdmin() || $this->created_by === AuthenticationController::getInstance()->getCurrentUser()?->id;
    }

    /**
     * sets width, sequence and visibility of the list fields from the column layout of the viewer and saves the report; the fields are stored in their new sequence
     * @param array<int, array{dataIndex: string, width: int|string, sequence: int|string, isHidden: bool}> $columns the columns of the viewer, each naming its list field by dataIndex
     * @return void
     */
    public function saveListLayout(array $columns): void
    {
        $columnsByField = array_column($columns, null, 'dataIndex');
        $listFields = json_decode(html_entity_decode($this->listfields), true) ?: [];

        foreach ($listFields as $index => $listField) {
            $column = $columnsByField[$listField['fieldid']] ?? null;
            if (!$column) continue;

            $listFields[$index]['width'] = $column['width'];
            # the sequence is compared as a string, so a single digit gets a leading 0
            $listFields[$index]['sequence'] = str_pad((string)$column['sequence'], 2, '0', STR_PAD_LEFT);
            $listFields[$index]['display'] = $column['isHidden'] ? 'no' : 'yes';
        }

        usort($listFields, fn(array $one, array $other): int => $one['sequence'] < $other['sequence'] ? -1 : 1);

        $this->listfields = json_encode($listFields);
        $this->save();
    }
}
