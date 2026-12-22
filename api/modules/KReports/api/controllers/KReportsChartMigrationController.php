<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\KReports\Migration\KReportsChartMigration;

/**
 * admin endpoints converting the chart panels of all reports to SpiceCharts; the work is done in KReportsChartMigration
 */
class KReportsChartMigrationController
{
    /**
     * lists what the conversion would change, without changing anything
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function preview(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new KReportsChartMigration())->preview());
    }

    /**
     * converts the chart panels of all reports
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function migrate(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new KReportsChartMigration())->migrate());
    }
}
