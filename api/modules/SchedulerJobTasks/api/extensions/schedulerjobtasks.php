<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\SchedulerJobTasks\api\controllers\SchedulerJobTaskController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('schedulerjobs', '1.0');

$routes = [
    [
        'method' => 'get',
        'route' => '/module/SchedulerJobTasks/{id}/log',
        'class' => SchedulerJobTaskController::class,
        'function' => 'loadJobTaskLog',
        'description' => 'returns a job task log list',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of job',
                'required' => true
            ],
            'offset' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'description' => 'offset for the retrieve query',
                'required' => true
            ],
            'limit' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'description' => 'limit for the retrieve query',
                'required' => true
            ],
            'failedOnly' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'description' => 'show failed only ',
                'required' => false
            ],
            'fromDateTime' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_DATE,
                'description' => 'from date to filter',
                'required' => false
            ],
            'sortDirection' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'sort direction',
                'required' => false
            ],
        ]
    ],
    [
        'method' => 'post',
        'route' => '/module/SchedulerJobTasks/{id}/run',
        'class' => SchedulerJobTaskController::class,
        'function' => 'runJobTask',
        'description' => 'runs a scheduler job task immediately, outside of the schedule of its jobs, and waits until it is done',
        'mcpToolName' => 'run_scheduler_job_task',
        'scope' => 'edit',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'aclAction' => 'operationsbasic'],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of the scheduler job task to run',
                'example' => '3f2b7c1e-9a4d-4e8b-b6c2-7d1e0f5a9c34',
                'required' => true
            ]
        ],
        'responses' => [
            '200' => ['description' => 'true when the job task ran successfully, false when its class or method could not be called or the task reported a failure; the details are written to the job log. 403 when the user is no administrator and has no Administration ACL action operationsbasic'],
        ],
    ],
    [
        'method'      => 'get',
        'route'       => '/module/SchedulerJobTasks/classes',
        'class'       => SchedulerJobTaskController::class,
        'function'    => 'getSchedulerJobTaskClasses',
        'description' => 'Returns a list of classes that can be used for scheduler job tasks.',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
    ]
];

$RESTManager->registerRoutes($routes);
