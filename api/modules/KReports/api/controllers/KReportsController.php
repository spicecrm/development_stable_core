<?php
/***** SPICE-KREPORTER-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\SpiceACL\SpiceACL;
use SpiceCRM\modules\KReports\ReportRunner\SnapshotService;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\modules\KReports\KReport;


class KReportsController
{
    /**
     * saves width, sequence and visibility of the list fields from the column layout of the viewer
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit the report
     * @throws NotFoundException when the report does not exist
     */
    public function saveLayout(Request $req, Response $res, array $args): Response
    {
        /** @var KReport|false $report */
        $report = BeanFactory::getBean('KReports', $args['id']);
        if (!$report) {
            throw new NotFoundException('report not found');
        }
        if (!$report->ACLAccess('edit')) {
            throw new ForbiddenException('not allowed to edit report');
        }

        $layout = $req->getParsedBody()['layout'] ?? [];
        if (is_string($layout)) $layout = json_decode(html_entity_decode($layout), true);

        $report->saveListLayout(is_array($layout) ? $layout : []);
        return $res->withJson(['success' => true]);
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getSnapshots(Request $req, Response $res, array $args): Response{
        $requestParams = $req->getQueryParams();
        return $res->withJson(SnapshotService::getList($args['id'], ($requestParams['withCurrent'] ?? '') == 'true'));
    }

    /**
     * takes a snapshot of the current data of the report and answers {"snapshot": its id}
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the report does not exist
     * @throws ForbiddenException when the user may not view the report
     * @throws BadRequestException when snapshots are not active for the report
     * @throws \Exception when a date interval condition of the report cannot be built
     */
    public function takeSnapshot(Request $req, Response $res, array $args): Response
    {
        /** @var KReport|false $report */
        $report = BeanFactory::getBean('KReports', $args['id']);
        if (!$report) {
            throw new NotFoundException('report not found');
        }
        if (!$report->ACLAccess('view')) {
            throw new ForbiddenException('not allowed to view report');
        }
        if (!$report->hasSnapshots()) {
            throw new BadRequestException('snapshots are not active for this report');
        }

        return $res->withJson(['snapshot' => $report->takeSnapshot()]);
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function deleteSnapshot(Request $req, Response $res, array $args): Response{
        return $res->withJson(SnapshotService::delete($args['snapshotid']));
    }


    /**
     * the reports published for the given dashlet type whose name contains the search key
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not list reports
     */
    public function getPublishedKReports(Request $req, Response $res, array $args): Response{
        if (!SpiceACL::getInstance()->checkAccess('KReports', 'list', true))
            throw (new ForbiddenException("Forbidden to list in module KReports."))->setErrorCode('noModuleList');
        $db = DBManagerFactory::getInstance();
        $list = [];
        $type = $db->quote($args['type']);
        $params = $req->getQueryParams();
        $searchKey = $params['searchKey'] ? $db->quote($params['searchKey']) : '';
        $offset = $params['offset'] ? (int)$params['offset'] : 0;
        $limit = $params['limit'] ? (int)$params['limit'] : 40;
        $where = "deleted=0 AND integration_params LIKE '%\"$type\":\"on\"%' AND (integration_params LIKE '%\"kpublishing\":1%' OR integration_params LIKE '%\"kpublishing\":\"1\"%')";
        if ($searchKey != '') {
            $where .= " AND name LIKE '%$searchKey%'";
        }
        $query = "SELECT id, name, description, report_module, integration_params FROM kreports WHERE $where";
        $query = $db->limitQuery($query, $offset, $limit);
        while ($row = $db->fetchByAssoc($query)) $list[] = $row;
        return $res->withJson($list);
    }


    /**
     * load report categories for the ui loadtasks
     * @return array
     */
    public function getReportCategories() {
        $db = DBManagerFactory::getInstance();
        $list = [];
        $spice_config = SpiceConfig::getInstance()->config;
        if($spice_config['system']['no_table_exists_check'] === true || $db->tableExists('kreportcategories')) {
            $query = $db->query("SELECT * FROM kreportcategories WHERE deleted <> 1");
            while ($row = $db->fetchByAssoc($query)) $list[] = $row;
        }
        return $list;
    }
}
