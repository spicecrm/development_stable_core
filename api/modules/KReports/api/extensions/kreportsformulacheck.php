<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\KReports\api\controllers\KReportsFormulaCheckController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('kreportsformulacheck', '1.0');

$routes = [
    [
        'method'      => 'get',
        'route'       => '/module/KReports/formulas/check',
        'class'       => KReportsFormulaCheckController::class,
        'function'    => 'check',
        'description' => 'checks the formulas of all reports against the formula language, without changing anything. Returns {"reports": number of reports read, "formulas": number of formula fields found, "refused": [{"reportid", "report", "fieldid", "field", "formula", "message"}]}, one entry per formula that is refused when the report is saved and that is not calculated when the report runs',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'scope'       => 'read',
    ],
];

$RESTManager->registerRoutes($routes);
