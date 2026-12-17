<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\MaintenanceCounters\api\controllers\MaintenanceCountersController;

$openAPI = new OpenApiResponse();

/**
 * routes
 */
$routes = [
    [
        'method' => 'post',
        'route' => '/module/MaintenanceCounters/{id}/readings',
        'class' => MaintenanceCountersController::class,
        'function' => 'addReading',
        'description' => 'stores a reading of a maintenance counter, e.g. from machine data (IoT, MES). A value lower than the previous reading is refused unless the reading is a counter reset, and a back-dated value higher than the following reading is refused unless that one is a counter reset (both answer 422). The counter takes the latest reading as its current value, recalculates its average usage per day and updates the next counter value, forecast date and task creation date of every plan on it. The readings of a counter are listed with GET /module/MaintenanceCounters/{id}/related/maintenancecounterreadings.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the counter',
                'example' => '7c1e2a40-5b3d-4f6e-9a8b-1c2d3e4f5a6b',
            ],
            'reading_value' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'description' => 'the value read from the counter',
                'example' => '41200',
                'required' => true,
            ],
            'date_reading' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'when the counter was read, in UTC, Y-m-d H:i:s; now when left out',
                'example' => '2026-09-14 08:30:00',
                'required' => false,
            ],
            'source' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'where the reading comes from: manual, task_step or api; api when left out',
                'example' => 'api',
                'required' => false,
            ],
            'is_reset' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'description' => 'true when the counter was reset or replaced, which allows a value lower than the previous reading',
                'example' => 'false',
                'required' => false,
            ],
        ],
        'responses' => $openAPI->json('the stored reading and the updated counter')->object(
            $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '3f2e1d0c-4b5a-6978-8a9b-0c1d2e3f4a5b', ['description' => 'the id of the stored reading']),
            $openAPI->property('current_value', ValidationMiddleware::TYPE_NUMERIC, '41200', ['description' => 'the current value of the counter, its latest reading by date']),
            $openAPI->property('date_last_reading', ValidationMiddleware::TYPE_DATETIME, '2026-09-14 08:30:00', ['description' => 'the date of the latest reading, in UTC']),
            $openAPI->property('avg_usage_per_day', ValidationMiddleware::TYPE_NUMERIC, '95', ['description' => 'the average usage per day over the usage window (config maintenance.usage_window_days, 90 days by default) since the last reset, 0 with fewer than two readings'])
        ),
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('maintenancecounters', '1.0', [], $routes);
