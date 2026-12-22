<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\KReports\ReportValidator\FormulaChecker;

/**
 * admin endpoint listing the report formulas the formula language refuses; the route is admin only, the work is done in FormulaChecker
 */
class KReportsFormulaCheckController
{
    /**
     * checks the formulas of all reports, without changing anything
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception when the reports cannot be read
     */
    public function check(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new FormulaChecker())->scanReports());
    }
}
