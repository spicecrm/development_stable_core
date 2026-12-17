<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\SchedulerJobs\api\controllers\SchedulerJobController;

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
        'route' => '/module/SchedulerJobs/{id}/log',
        'class' => SchedulerJobController::class,
        'function' => 'loadJobLog',
        'description' => 'returns a job log list',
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
        'route' => '/module/SchedulerJobs/{id}/schedule',
        'class' => SchedulerJobController::class,
        'function' => 'scheduleJob',
        'description' => 'schedules a scheduler job: sets its next run date from its schedule, so the scheduler runs it then',
        'mcpToolName' => 'schedule_scheduler_job',
        'scope' => 'edit',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'aclAction' => 'operationsbasic'],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of the scheduler job to schedule',
                'example' => '9b1c2d3e-4f50-4172-8394-a5b6c7d8e9f0',
                'required' => true
            ],
        ],
        'responses' => [
            '200' => ['description' => 'true when the next run date of the job was set. 403 when the user is no administrator and has no Administration ACL action operationsbasic'],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/module/SchedulerJobs/{id}/run',
        'class' => SchedulerJobController::class,
        'function' => 'runJob',
        'description' => 'runs all tasks of a scheduler job immediately in their sequence, regardless of its next run date, and waits until they are done',
        'mcpToolName' => 'run_scheduler_job',
        'scope' => 'edit',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'aclAction' => 'operationsbasic'],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of the scheduler job to run',
                'example' => '9b1c2d3e-4f50-4172-8394-a5b6c7d8e9f0',
                'required' => true
            ]
        ],
        'responses' => [
            '200' => ['description' => 'true when all tasks of the job ran successfully, false when the job is already running or a task failed; the details are written to the job log. 403 when the user is no administrator and has no Administration ACL action operationsbasic'],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/module/SchedulerJobs/{id}/kill',
        'class' => SchedulerJobController::class,
        'function' => 'killJobProcess',
        'description' => 'stops a running scheduler job: kills its process, sets the job back to active and resets its running tasks to active',
        'mcpToolName' => 'kill_scheduler_job',
        'scope' => 'edit',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'aclAction' => 'operationsbasic'],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of the running scheduler job to stop',
                'example' => '9b1c2d3e-4f50-4172-8394-a5b6c7d8e9f0',
                'required' => true
            ]
        ],
        'responses' => [
            '200' => ['description' => 'always true, also when the job had no process to kill. 403 when the user is no administrator and has no Administration ACL action operationsbasic'],
        ],
    ],
    [
        'method'      => 'post',
        'route'       => '/module/SchedulerJobs/{beanId}/related/jobtasks',
        'class'       => SchedulerJobController::class,
        'function'    => 'addRelatedTasks',
        'description' => 'Add related bean',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => false],
        'parameters'  => [
            'beanId'   => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'GUID of the bean',
            ],
            ValidationMiddleware::ANONYMOUS_ARRAY => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_ARRAY,
                'subtype'     => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'An array with GUIDs of related beans',
            ],
        ],
    ]
];

$RESTManager->registerRoutes($routes);
