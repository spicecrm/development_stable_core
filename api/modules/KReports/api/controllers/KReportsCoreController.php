<?php
/***** SPICE-KREPORTER-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\modules\KReports\KReportFeatureRegistry;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\KReports\KReportWhereOptionsProvider;
use SpiceCRM\modules\KReports\Plugins\Presentation\PresentationService;
use SpiceCRM\modules\KReports\Plugins\Visualization\VisualizationService;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the designer options for conditions and the presentation and visualization data of the report viewer
 */
class KReportsCoreController
{
    /**
     * the where operators with their value count, the operators per where type and the where type per field type
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getAllWhereOperators(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new KReportWhereOptionsProvider())->getAllWhereOperators());
    }

    /**
     * the where functions for the designer selection
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception when the system default language cannot be read
     */
    public function getWhereFunctions(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new KReportWhereOptionsProvider())->getWhereFunctions());
    }

    /**
     * the chart types the installed parts draw, with the dimension settings each is offered for, and the chart options they add
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getChartTypes(Request $req, Response $res, array $args): Response
    {
        $registry = KReportFeatureRegistry::getInstance();
        return $res->withJson(['types' => (object)$registry->getChartTypes(), 'options' => $registry->getChartOptions()]);
    }

    /**
     * the options of the field of the path for a condition, mapped to the buckets of a grouping when one is given
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getEnumOptions(Request $req, Response $res, array $args): Response
    {
        $params = $req->getQueryParams();
        $operators = json_decode(html_entity_decode($params['operators'] ?? ''), true);

        return $res->withJson((new KReportWhereOptionsProvider())->getEnumOptions($params['path'] ?? '', $params['grouping'] ?? '', is_array($operators) ? $operators : []));
    }

    /**
     * the presentation data of a report with the query parameters applied
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the report does not exist
     * @throws ForbiddenException when the user may not view the report
     * @throws \Exception when a date interval condition cannot be built
     */
    public function getPresentation(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new PresentationService())->getPresentation($args['id'], $req->getQueryParams()));
    }

    /**
     * the presentation data of a report with the query and body parameters applied, the body carrying the conditions, dynamic options and runtime filters
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException when the runtime filters cannot be read or are not allowed
     * @throws NotFoundException when the report does not exist
     * @throws ForbiddenException when the user may not view the report
     * @throws \Exception when a date interval condition cannot be built
     */
    public function getPresentationWithFilters(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new PresentationService())->getPresentation($args['id'], $this->getRequestParams($req)));
    }

    /**
     * the visualization items of a report with their data, with the query parameters applied
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the report does not exist
     * @throws ForbiddenException when the user may not view the report
     * @throws \Exception when a date interval condition cannot be built
     */
    public function getVisualization(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new VisualizationService())->getVisualization($args['id'], $req->getQueryParams()));
    }

    /**
     * the items of the visualization of a report with their position and size, and the settings of the charts rendered as placeholder while the data is loading
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view reports or the report
     * @throws NotFoundException when the report does not exist
     */
    public function getVisualizationLayout(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('KReports', 'view')) {
            throw new ForbiddenException('not allowed to view reports');
        }

        return $res->withJson((new VisualizationService())->getVisualizationLayout($args['id']));
    }

    /**
     * the visualization items of a report with their data, with the query and body parameters applied, the body carrying the conditions, dynamic options and runtime filters
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException when the runtime filters cannot be read or are not allowed
     * @throws NotFoundException when the report does not exist
     * @throws ForbiddenException when the user may not view the report
     * @throws \Exception when a date interval condition cannot be built
     */
    public function getVisualizationWithFilters(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new VisualizationService())->getVisualization($args['id'], $this->getRequestParams($req)));
    }

    /**
     * the query parameters of the request merged with its parsed body
     * @param Request $req
     * @return array
     */
    private function getRequestParams(Request $req): array
    {
        $queryParams = $req->getQueryParams();
        $body = $req->getParsedBody();

        return array_merge(is_array($queryParams) ? $queryParams : [], is_array($body) ? $body : []);
    }
}
