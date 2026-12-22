<?php
/***** SPICE-KREPORTER-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\KReports\api\controllers\KReportsExportController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('kreportsexport', '1.0');

$routes = [
    [
        'method'      => 'post',
        'route'       => '/module/KReports/{id}/plugins/kcsvexport/export',
        'class'       => KReportsExportController::class,
        'function'    => 'exportCsv',
        'description' => 'the records of the report as a csv file download (content type application/ms-excel, attachment named after the report and the time of the export); needs the export right on KReports and view access to the report. Answers 500 when the export produced no content',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the report',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '19d0f7d0-bd6b-4aa5-9e1b-49a23d1ffc13',
                'required' => true
            ],
            'dynamicoptions' => [
                'in' => 'query',
                'description' => 'the where conditions as the user changed them in the report, as json',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '[{"fieldid":"kfffe1b3abb463fe214eb46254e451e47","operator":"equals","value":"Closed Won"}]',
                'required' => false
            ],
            'dynamicols' => [
                'in' => 'query',
                'description' => 'the columns as the user arranged them in the grid, as json',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '[{"dataIndex":"k1","width":120,"sequence":1,"isHidden":false}]',
                'required' => false
            ],
            'parentbeanId' => [
                'in' => 'query',
                'description' => 'the id of the record the report runs for, together with parentbeanModule',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '7d3a3e8c-2b61-4b2f-9f31-1a8c0b6e4d55',
                'required' => false
            ],
            'parentbeanModule' => [
                'in' => 'query',
                'description' => 'the module of the record the report runs for',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Campaigns',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/KReports/{id}/plugins/ktargetlistexport/export',
        'class'       => KReportsExportController::class,
        'function'    => 'exportToTargetList',
        'description' => 'creates a target list from the records of the report or, with the extended target list export, updates one; needs the export right on KReports and view access to the report. Answers the result of the export as json (the core answers 1), 500 when it produced none',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the report',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '19d0f7d0-bd6b-4aa5-9e1b-49a23d1ffc13',
                'required' => true
            ],
            'whereConditions' => [
                'in' => 'body',
                'description' => 'the where conditions as the user changed them in the report, as base64 encoded json',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'W10=',
                'required' => false
            ],
            'targetlist_action' => [
                'in' => 'body',
                'description' => 'new to create a target list, update to change one (extended export only)',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'new',
                'required' => false
            ],
            'targetlist_name' => [
                'in' => 'body',
                'description' => 'the name of the new target list',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Won opportunities 2026',
                'required' => false
            ],
            'campaign_id' => [
                'in' => 'body',
                'description' => 'the campaign the new target list is linked to (extended export only)',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'a4f0c2de-5b7e-4f1a-9a0c-3c2d1e0f9b88',
                'required' => false
            ],
            'allow_multiple_emails_per_target' => [
                'in' => 'body',
                'description' => 'whether a target may be added once per email address (extended export only)',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'example' => false,
                'required' => false
            ],
            'targetlist_id' => [
                'in' => 'body',
                'description' => 'the target list to update (extended export only)',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '5c1e8f20-3d4b-4a6e-8f7a-0b9c2d1e3f44',
                'required' => false
            ],
            'targetlist_update_action' => [
                'in' => 'body',
                'description' => 'how the target list is updated: rep (replace), add or sub (remove) (extended export only)',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'rep',
                'required' => false
            ],
        ]
    ]
];

$RESTManager->registerRoutes($routes);
