<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Plugins\Integration\ktargetlistexport;

use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\modules\KReports\interfaces\ExporterInterface;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * creates a target list from the records of a report or changes the members of one
 */
class KTargetListExport implements ExporterInterface
{
    /**
     * ktargetlistexport: the target list export
     * @return string
     */
    public static function getId(): string
    {
        return 'ktargetlistexport';
    }

    /**
     * creates the target list (targetlist_action new) or changes its members (targetlist_action update), filtered by the where conditions the user changed
     * @param ReportRunner $reportRunner
     * @param array{whereConditions?: string, targetlist_action?: string, targetlist_name?: string, campaign_id?: string, allow_multiple_emails_per_target?: bool, targetlist_id?: string, targetlist_update_action?: string} $requestParams
     * @return array{prospectlist_id: string}
     * @throws BadRequestException when the action is unknown
     * @throws NotFoundException when the target list to update does not exist
     * @throws \Exception when the report query cannot be built or run
     */
    public function export(ReportRunner $reportRunner, array $requestParams): array|string|bool|null
    {
        if (isset($requestParams['whereConditions'])) {
            $reportRunner->whereOverride = json_decode(html_entity_decode(base64_decode($requestParams['whereConditions'])), true);
        }

        $exporter = new KTargetListExportWriter($reportRunner);
        return match ($requestParams['targetlist_action'] ?? '') {
            'new' => $exporter->create((string)($requestParams['targetlist_name'] ?? ''), (string)($requestParams['campaign_id'] ?? ''), !empty($requestParams['allow_multiple_emails_per_target'])),
            'update' => $exporter->update((string)($requestParams['targetlist_update_action'] ?? ''), (string)($requestParams['targetlist_id'] ?? '')),
            default => throw new BadRequestException('Unknown target list action.'),
        };
    }
}
