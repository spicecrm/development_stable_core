<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\KReports\api\controllers\KReportsChartMigrationController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('kreportschartmigration', '1.0');

$routes = [
    [
        'method'      => 'get',
        'route'       => '/module/KReports/charts/migrate',
        'class'       => KReportsChartMigrationController::class,
        'function'    => 'preview',
        'description' => 'lists the chart panels of all reports the conversion to SpiceCharts would change (Google Charts and Highcharts panels, old render types of data series), without changing anything; answers converted (report, panel, plugin and type before), reports and panels',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'scope'       => 'read',
        'dictionaries' => ['kreports'],
    ],
    [
        'method'      => 'post',
        'route'       => '/module/KReports/charts/migrate',
        'class'       => KReportsChartMigrationController::class,
        'function'    => 'migrate',
        'description' => 'converts the chart panels of all reports to SpiceCharts, the only chart plugin of the reporter: Google Charts and Highcharts panels and the old render types of data series; answers the converted panels like the preview',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'scope'       => 'edit',
        'dictionaries' => ['kreports'],
    ],
];

$RESTManager->registerRoutes($routes);
