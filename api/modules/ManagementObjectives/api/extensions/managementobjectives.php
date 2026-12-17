<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\ManagementObjectives\api\controllers\ManagementObjectivesController;

$RESTManager = RESTManager::getInstance();
$RESTManager->registerExtension('managementobjectives', '1.0');

$openAPI = new OpenApiResponse();

$routes = [
    [
        'method'      => 'post',
        'route'       => '/module/ManagementObjectives/{id}/derive',
        'class'       => ManagementObjectivesController::class,
        'function'    => 'derive',
        'description' => 'derives a company objective to employees: for every employee an objective contributing to the company objective, with its name, perspective, type, direction and unit, is added to the draft plan of the employee that overlaps the period of the company plan; an employee without such a plan gets a new draft plan for that period with the superior as manager. Plans that are no drafts or already hold an objective contributing to the company objective are skipped and listed. Open to the assigned user of the company plan, HR and administrators while the company plan is not closed',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'id'          => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'the id of the company objective',
                'example'     => '3f2a1b4c-5d6e-4f70-8a9b-0c1d2e3f4a5b',
            ],
            'employeeIds' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_ARRAY,
                'required'    => true,
                'description' => 'the ids of the employees the objective is derived to',
                'example'     => '["0045d3c1-81c2-4693-9603-a32f7ed2fbed", "386f8a15-509c-4dd5-bb69-96bb1bc3ce93"]',
            ],
        ],
        'responses'   => $openAPI->json('the employees an objective was created for, and the employees that were skipped with the reason: notFound (no such employee), notDraft (the plan of the employee is no draft) or exists (the plan already holds a contributing objective). 400 when the objective is no company objective, 403 when the current user may not plan the company plan, 404 when the objective does not exist, 422 when the company plan is closed')->object(
            $openAPI->propertyArrayOfObjects('created',
                $openAPI->property('employee_id', ValidationMiddleware::TYPE_GUID, '0045d3c1-81c2-4693-9603-a32f7ed2fbed', [], true),
                $openAPI->property('employee_name', ValidationMiddleware::TYPE_STRING, 'Maya Santoso'),
                $openAPI->property('plan_id', ValidationMiddleware::TYPE_GUID, '7c1e2d3f-4a5b-4c7d-8e9f-0a1b2c3d4e5f', ['description' => 'the plan of the employee the objective was added to'], true),
                $openAPI->property('objective_id', ValidationMiddleware::TYPE_GUID, '9a1b2c3d-4e5f-4a6b-8c7d-1e2f3a4b5c6d', ['description' => 'the new objective'], true),
            ),
            $openAPI->propertyArrayOfObjects('skipped',
                $openAPI->property('employee_id', ValidationMiddleware::TYPE_GUID, '386f8a15-509c-4dd5-bb69-96bb1bc3ce93', [], true),
                $openAPI->property('employee_name', ValidationMiddleware::TYPE_STRING, 'Jonas Berger'),
                $openAPI->property('plan_id', ValidationMiddleware::TYPE_GUID, '1b2c3d4e-5f6a-4b7c-8d9e-0f1a2b3c4d5e'),
                $openAPI->property('plan_status', ValidationMiddleware::TYPE_STRING, 'agreed'),
                $openAPI->property('reason', ValidationMiddleware::TYPE_STRING, 'notDraft', [], true),
            ),
        ),
    ],
];

$RESTManager->registerRoutes($routes);
