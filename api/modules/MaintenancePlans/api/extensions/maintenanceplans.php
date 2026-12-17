<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\MaintenancePlans\api\controllers\MaintenancePlansController;

$openAPI = new OpenApiResponse();

/**
 * routes
 */
$routes = [
    [
        'method' => 'post',
        'route' => '/module/MaintenancePlans/{id}/schedule/{parentType}/{parentId}',
        'class' => MaintenancePlansController::class,
        'function' => 'scheduleTask',
        'description' => 'schedules a maintenance plan on a specific asset or equipment: creates a planned maintenance task of the plan for it on the given date, apart from the schedule of the plan: the next dates of the assignment of the plan to the asset or equipment stay as they are, and completing the task counts as an execution of that assignment. The task gets the steps, the responsible and the settings of the plan and a proposed slot in the service calendar, and its responsible is notified. A plan that is not active or has no active assignment to the asset or equipment, or an asset or equipment that is retired, disposed or deactivated answers 422.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the maintenance plan',
                'example' => '9286fdc5-3806-1fab-85e1-3f40492ed6ef',
            ],
            'parentType' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'the module of the asset or equipment the plan is scheduled on',
                'example' => 'CompanyCodeAssets',
            ],
            'parentId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the asset or equipment the plan is scheduled on',
                'example' => '0000149d-f781-4556-9061-294a31a2edb6',
            ],
            'date_planned' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'description' => 'the due date and time of the task, UTC, Y-m-d H:i:s',
                'example' => '2027-02-01 07:00:00',
                'required' => true,
            ],
        ],
        'responses' => $openAPI->json('the maintenance task created, with all its fields as the module record route returns them')->object(
            $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c', ['description' => 'the id of the task']),
            $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'Quarterly inspection', ['description' => 'its name, taken from the plan']),
            $openAPI->property('status', ValidationMiddleware::TYPE_STRING, 'planned', ['description' => 'its status, always planned']),
            $openAPI->property('date_planned', ValidationMiddleware::TYPE_DATETIME, '2027-02-01 07:00:00', ['description' => 'its due date and time, UTC'])
        ),
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('maintenanceplans', '1.0', [], $routes);
