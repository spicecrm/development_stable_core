<?php
/***** SPICE-KREPORTER-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\modules\KReports\KReport;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the export routes of the reporter core
 */
class KReportsExportController
{
    /**
     * the report as a csv file
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user lacks the export right on KReports or may not view the report
     * @throws NotFoundException when the report does not exist
     * @throws \Exception when the export fails
     */
    public function exportCsv(Request $req, Response $res, array $args): Response
    {
        self::checkExportAccess();
        return self::writeExport('kcsvexport', $args['id'], $req, $res);
    }

    /**
     * creates or updates a target list from the records of the report
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user lacks the export right on KReports or may not view the report
     * @throws NotFoundException when the report does not exist
     * @throws \Exception when the export fails
     */
    public function exportToTargetList(Request $req, Response $res, array $args): Response
    {
        self::checkExportAccess();
        return self::writeExport('ktargetlistexport', $args['id'], $req, $res);
    }

    /**
     * exports the report of the request with the given exporter and writes the result as the response: an array as json, a string as it is, an empty result as a 500
     * @param string $exporterId the id of the exporter in the feature registry
     * @param string $reportId
     * @param Request $req
     * @param Response $res
     * @return Response
     * @throws NotFoundException when the exporter is not installed or the report does not exist
     * @throws ForbiddenException when the user may not view the report
     * @throws \Exception when the export fails
     */
    public static function writeExport(string $exporterId, string $reportId, Request $req, Response $res): Response
    {
        /** @var KReport|false $report */
        $report = BeanFactory::getBean('KReports', $reportId);
        if (!$report) {
            throw new NotFoundException('Report not found.');
        }
        if (!$report->ACLAccess('view')) {
            throw new ForbiddenException('Not allowed to view the report.');
        }

        $result = $report->export($exporterId, self::getRequestParams($req));
        if (empty($result)) return $res->withStatus(500);

        $res->getBody()->write(is_array($result) ? json_encode($result) : (string)$result);
        return $res->withStatus(200);
    }

    /**
     * refuses the request when the user lacks the export right on KReports
     * @return void
     * @throws ForbiddenException when the user lacks the export right
     */
    public static function checkExportAccess(): void
    {
        if (!SpiceACL::getInstance()->checkAccess('KReports', 'export')) {
            throw new ForbiddenException('Forbidden to export reports.');
        }
    }

    /**
     * the query and body parameters of the request in one array, the body wins
     * @param Request $req
     * @return array
     */
    public static function getRequestParams(Request $req): array
    {
        return array_merge($req->getQueryParams(), (array) ($req->getParsedBody() ?? []));
    }
}
