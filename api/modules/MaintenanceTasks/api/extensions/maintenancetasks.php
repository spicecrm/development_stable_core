<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\MaintenanceTasks\api\controllers\MaintenanceTasksController;
use SpiceCRM\modules\MaintenanceTasks\MaintenanceTask;

$openAPI = new OpenApiResponse();

/**
 * routes
 */
$routes = [
    [
        'method' => 'post',
        'route' => '/module/MaintenanceTasks/{id}/actions/{action}',
        'class' => MaintenanceTasksController::class,
        'function' => 'runAction',
        'description' => 'runs a lifecycle action on a maintenance task. schedule sets the execution slot (planned, deferred); unschedule takes it out of its slot back into the backlog of the planner board (planned, deferred); release records the release of a task that requires one; start sets it in progress and takes the asset offline if the task requires it (planned, deferred, after the release); pause needs a reason (in progress); resume continues it (paused); defer sets a new due date with a reason; skipplan cancels the task with a reason and moves the plan to its next due date; sign signs the task off with the signature of the current user as base64 JPEG and records who signed and when, an empty signature withdraws the sign-off (in progress, paused); complete checks the completion rules, sets result, effort and counter value done, locks the task and its steps, updates the plan assignment (last date, last counter value, next dates) and the asset (dates, maintenance state, status); cancel needs a reason (planned, deferred); reopen unlocks a completed task with a reason (administrators only). Every change is written to the audit trail of the task. An action the status does not allow, a missing reason or date and unmet completion rules answer 422; the details of a completion error list the labels of all rules not met.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the maintenance task',
                'example' => '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c',
            ],
            'action' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => array_keys(MaintenanceTask::ACTION_STATUSES),
                'description' => 'the action to run',
                'example' => 'start',
            ],
            'reason' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the reason, required for pause, defer, skipplan, cancel and reopen',
                'example' => 'waiting for spare parts',
                'required' => false,
            ],
            'date_scheduled_start' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'schedule: the start of the execution slot, UTC, Y-m-d H:i:s',
                'example' => '2027-02-01 07:00:00',
                'required' => false,
            ],
            'date_scheduled_end' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'schedule: the end of the execution slot, UTC, Y-m-d H:i:s; the start plus the planned duration when left out',
                'example' => '2027-02-01 09:00:00',
                'required' => false,
            ],
            'date_planned' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'defer: the new due date, UTC, Y-m-d H:i:s',
                'example' => '2027-02-08 00:00:00',
                'required' => false,
            ],
            'result' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'complete: passed, passed_with_findings or failed; proposed from the step results when left out and only allowed to be worse than the proposal',
                'example' => 'passed_with_findings',
                'required' => false,
            ],
            'signature' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'sign: the signature as base64 encoded JPEG without the data url prefix; empty withdraws the sign-off',
                'example' => '/9j/4AAQSkZJRgABAQAAAQABAAD...',
                'required' => false,
            ],
            'closing_remark' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'complete: the closing remark',
                'example' => 'belt replaced, next check in one month',
                'required' => false,
            ],
            'effort_hours' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'description' => 'complete: the effort in hours; the time in progress without pauses when left out',
                'example' => '2.5',
                'required' => false,
            ],
            'counter_value_done' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'description' => 'complete: the counter value at execution; the last counter reading step of the task, else the current counter value when left out',
                'example' => '61150',
                'required' => false,
            ],
        ],
        'responses' => $openAPI->json('the maintenance task after the action, in the format of the module record routes')->object(
            $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c', ['description' => 'the id of the task']),
            $openAPI->property('status', ValidationMiddleware::TYPE_STRING, 'completed', ['description' => 'the status after the action']),
            $openAPI->property('result', ValidationMiddleware::TYPE_STRING, 'passed_with_findings', ['description' => 'the result, set by complete'])
        ),
    ],
    [
        'method' => 'get',
        'route' => '/module/MaintenanceTasks/{id}/completioncheck',
        'class' => MaintenanceTasksController::class,
        'function' => 'getCompletionCheck',
        'description' => 'checks the completion rules of a maintenance task without changing it, for the live validation while the task is executed: the result proposed from the step results, the labels of all rules the task does not meet yet for the given result (required steps answered, not applicable only where allowed, a comment on every not OK check, evidence, sign-off, provider and provider report for external work, a result not better than the proposal), the hours worked and paused so far and the step counts.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the maintenance task',
                'example' => '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c',
            ],
            'result' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['passed', 'passed_with_findings', 'failed'],
                'description' => 'the result the user chose; the proposed result is checked when left out',
                'example' => 'failed',
                'required' => false,
            ],
        ],
        'responses' => $openAPI->json('the completion check of the task')->object(
            $openAPI->property('proposedResult', ValidationMiddleware::TYPE_STRING, 'passed_with_findings', ['description' => 'the result proposed from the steps: passed_with_findings when a step is a finding, else passed']),
            $openAPI->propertyArrayOf('violations', 'string', ['description' => 'the labels of the rules not met, e.g. MSG_MAINTENANCE_SIGNOFF_MISSING; empty when the task can be completed']),
            $openAPI->property('workedHours', ValidationMiddleware::TYPE_NUMERIC, '1.25', ['description' => 'the hours the task was in progress so far, without pauses']),
            $openAPI->property('pausedHours', ValidationMiddleware::TYPE_NUMERIC, '0.17', ['description' => 'the hours the task was paused']),
            $openAPI->property('steps', ValidationMiddleware::TYPE_NUMERIC, '9', ['description' => 'the number of steps']),
            $openAPI->property('answeredSteps', ValidationMiddleware::TYPE_NUMERIC, '9', ['description' => 'the number of steps with a result, not applicable included']),
            $openAPI->property('findings', ValidationMiddleware::TYPE_NUMERIC, '1', ['description' => 'the number of steps that are findings'])
        ),
    ],
    [
        'method' => 'get',
        'route' => '/module/MaintenanceTasks/{id}/plans/combined',
        'class' => MaintenanceTasksController::class,
        'function' => 'getCombinedPlans',
        'description' => 'lists the further plans a combined maintenance task covers besides its own plan, as the plan assignments of its asset or equipment: one join row of the relationship between the plan and the asset or equipment each, with the name of the plan. Empty for a task that covers only its own plan.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the maintenance task',
                'example' => '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c',
            ],
        ],
        'responses' => $openAPI->json('the combined plan assignments')->arrayOfObjects(
                $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '96b80c4c-3320-0d06-7a3e-6b1e53c5b24e', ['description' => 'the id of the plan assignment']),
                $openAPI->property('maintenanceplan_id', ValidationMiddleware::TYPE_GUID, '6ab44aba-5ab0-6a02-357f-6b1e53407a4c', ['description' => 'the id of the plan']),
                $openAPI->property('maintenanceplan_name', ValidationMiddleware::TYPE_STRING, 'Compressor daily inspection', ['description' => 'the name of the plan']),
                $openAPI->property('next_date', ValidationMiddleware::TYPE_STRING, '2026-12-14', ['description' => 'the next due date of the plan on the asset or equipment'])
        ),
    ],
    [
        'method' => 'get',
        'route' => '/module/MaintenanceTasks/{id}/plans/addable',
        'class' => MaintenanceTasksController::class,
        'function' => 'getAddablePlans',
        'description' => 'lists the plan assignments of the asset or equipment of a maintenance task whose plan can be added to the task: active, with an active plan, not yet covered by the task, without an open task of their own and carried out the same way (performer type, for external work the same resource). Empty once the task is started.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the maintenance task',
                'example' => '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c',
            ],
        ],
        'responses' => $openAPI->json('the plan assignments that can be added, one join row of the relationship between the plan and the asset or equipment each, with the name of the plan')->arrayOfObjects(
                $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '96b80c4c-3320-0d06-7a3e-6b1e53c5b24e', ['description' => 'the id of the plan assignment']),
                $openAPI->property('maintenanceplan_id', ValidationMiddleware::TYPE_GUID, '6ab44aba-5ab0-6a02-357f-6b1e53407a4c', ['description' => 'the id of the plan']),
                $openAPI->property('maintenanceplan_name', ValidationMiddleware::TYPE_STRING, 'Compressor daily inspection', ['description' => 'the name of the plan']),
                $openAPI->property('next_date', ValidationMiddleware::TYPE_STRING, '2026-12-14', ['description' => 'the next due date of the plan on the asset or equipment'])
        ),
    ],
    [
        'method' => 'post',
        'route' => '/module/MaintenanceTasks/{id}/plans/{assignmentid}',
        'class' => MaintenanceTasksController::class,
        'function' => 'addPlan',
        'description' => 'adds the plan of a plan assignment of the same asset or equipment to a maintenance task that is planned or deferred and not started: links the assignment, appends the steps of the plan and takes over its stricter execution rules (release, evidence, sign-off, asset offline). The assignment moves on to its next due date when the task is completed. A started task or a plan that cannot be added answers 422.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the maintenance task',
                'example' => '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c',
            ],
            'assignmentid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the plan assignment of the asset or equipment',
                'example' => '96b80c4c-3320-0d06-7a3e-6b1e53c5b24e',
            ],
        ],
        'responses' => $openAPI->empty('the plan was added to the task'),
    ],
    [
        'method' => 'post',
        'route' => '/module/MaintenanceTasks/{id}/plans/{assignmentid}/split',
        'class' => MaintenanceTasksController::class,
        'function' => 'splitPlan',
        'description' => 'takes a combined plan out of a maintenance task that is planned or deferred and not started: unlinks its assignment, removes its steps, recalculates the execution rules of the task from the plans it still covers and creates a task of its own for the plan on the planned date of the combined task. A started task or a plan that is not combined into the task answers 422.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the maintenance task',
                'example' => '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c',
            ],
            'assignmentid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the plan assignment of the asset or equipment',
                'example' => '96b80c4c-3320-0d06-7a3e-6b1e53c5b24e',
            ],
        ],
        'responses' => $openAPI->json('the new task of the plan')->object(
            $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '93486adc-ab4f-7d60-b195-6b1e55987045', ['description' => 'the id of the new task']),
            $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'Compressor daily inspection', ['description' => 'the name of the new task'])
        ),
    ],
    [
        'method' => 'get',
        'route' => '/module/MaintenanceTasks/{id}/referencefiles',
        'class' => MaintenanceTasksController::class,
        'function' => 'getReferenceFiles',
        'description' => 'lists the reference files of a maintenance task: those of its plans (the leading and the combined ones) and, by task step, those of the plan step each step comes from. Each entry holds the module and id of the plan or plan step, its linked documents that have a released file (opened through the byfield route of the document with file_released, i.e. its latest released revision) and its attached files (opened through the attachment route of the plan or plan step). Plans and steps without such files are left out.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the maintenance task',
                'example' => '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c',
            ],
        ],
        'responses' => $openAPI->json('the reference files of the task. Each reference files entry holds module and parentId of the plan or plan step, documents (id, name, filename, mimeType) and attachments (id, filename, mimeType)')->object(
            $openAPI->propertyArrayOf('plans', 'object', ['description' => 'the reference files of the plans of the task']),
            $openAPI->property('steps', 'object', '{}', ['description' => 'the reference files by the id of the task step'])
        ),
    ],
    [
        'method' => 'get',
        'route' => '/module/{parentType}/{parentId}/maintenanceoverview',
        'class' => MaintenanceTasksController::class,
        'function' => 'getParentOverview',
        'description' => 'the maintenance overview of an asset or equipment for its maintenance tab. state holds the maintenance state, the last and next maintenance date, the last completed task with its result and plans, the plans due on the next date and the open findings (findings of completed tasks no completed follow-up task closed) with the latest one. children lists the child records (for assets the linked child assets) with their maintenance state, for the roll-up. The tasks themselves are read through the related list of the link maintenancetasks.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'parentType' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'the module of the asset or equipment',
                'example' => 'CompanyCodeAssets',
            ],
            'parentId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the asset or equipment',
                'example' => '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c',
            ],
        ],
        'responses' => $openAPI->json('the maintenance overview of the asset or equipment')->object(
            $openAPI->property('state', 'object', '{}', ['description' => 'maintenanceState, lastMaintenanceDate, nextMaintenanceDate, lastTask (id, name, result, plans), nextPlans, openFindings and latestFinding (taskId, name, comment)']),
            $openAPI->propertyArrayOf('children', 'object', ['description' => 'the child records with id, module, name and maintenanceState'])
        ),
    ],
    [
        'method' => 'get',
        'route' => '/module/MaintenanceTasks/planner',
        'class' => MaintenanceTasksController::class,
        'function' => 'getPlannerBoard',
        'description' => 'the planner board of maintenance tasks for a period. backlog lists the planned and deferred tasks without a slot and without a provider appointment by due date. tasks lists the tasks (not cancelled) with a slot in the period, or without a slot but with a provider appointment in it, each with its conflicts: other tasks sharing an employee (resource or participant) whose slot overlaps, and absences of its employees on its day; conflicts are warnings and never block scheduling. Every task entry has id, name, task_number, status, priority, execution and maintenance type, parent (type, id, name), due date, slot, provider appointment and reference, planned duration in hours, resource (type, id, name) and participants (employees with id and name). lanes lists every resource and participating employee of these tasks and the lanes asked for, with module, id, name and availability, employees first. The availability of an employee comes from its service calendar (its own, else the one of its company code) and is keyed by day in the time zone of the user: hours, the working time slots (start and end, H:i) and the reason a day has none (holiday, non-working); it is null for a provider and for an employee without a service calendar. A conflict of type workingtime names an employee whose working time does not cover the slot. absences lists the absences of the employees of the lanes overlapping the period, except rejected and revoked ones, with id, employeeId, type, date_start and date_end. filterOptions lists the parent modules of the open tasks (parentTypes), and the company codes (id, name) and locations (id, name, companyCodeId) of the assets with open tasks, independent of the filter, to offer as filters. A company code or location filter shows the tasks of assets only. Only tasks the user may view are listed.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'start' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the start of the period, UTC, Y-m-d H:i:s',
                'example' => '2027-01-31 23:00:00',
                'required' => true,
            ],
            'end' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the end of the period, UTC, Y-m-d H:i:s, exclusive',
                'example' => '2027-02-07 23:00:00',
                'required' => true,
            ],
            'parenttype' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'only the tasks of assets or equipment of this module',
                'example' => 'CompanyCodeAssets',
                'required' => false,
            ],
            'companycode' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'only the tasks of assets (CompanyCodeAssets) of this company code',
                'example' => '8f5b3e6d-5ab2-a6f1-1b18-1b2bcdbdd176',
                'required' => false,
            ],
            'location' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'only the tasks of assets (CompanyCodeAssets) at this company code location',
                'example' => '00110415-df80-4c31-abad-2d584a0e6d33',
                'required' => false,
            ],
            'lanes' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'further lanes to show without a task in the period, comma separated as module:id; only Employees and Accounts are taken',
                'example' => 'Employees:8c1d2e3f-4a5b-6c7d-8e9f-0a1b2c3d4e5f,Accounts:c7840c92-f13c-be44-58f4-0cbbccc3ead3',
                'required' => false,
            ],
        ],
        'responses' => $openAPI->json('the planner board of the period')->object(
            $openAPI->propertyArrayOf('backlog', 'object', ['description' => 'the unscheduled tasks by due date']),
            $openAPI->propertyArrayOf('tasks', 'object', ['description' => 'the scheduled tasks of the period with their conflicts (type task or absence, id, name)']),
            $openAPI->propertyArrayOf('lanes', 'object', ['description' => 'the resources and participating employees with module, id and name']),
            $openAPI->propertyArrayOf('absences', 'object', ['description' => 'the absences of the employees with id, employeeId, type, date_start and date_end']),
            $openAPI->propertyObject('filterOptions',
                $openAPI->propertyArrayOf('parentTypes', 'string', ['description' => 'the parent modules of the open tasks']),
                $openAPI->propertyArrayOf('companyCodes', 'object', ['description' => 'the company codes of the assets with open tasks, with id and name']),
                $openAPI->propertyArrayOf('locations', 'object', ['description' => 'the locations of the assets with open tasks, with id, name and companyCodeId'])
            )
        ),
    ],
    [
        'method' => 'put',
        'route' => '/module/MaintenanceTasks/{id}/planner',
        'class' => MaintenanceTasksController::class,
        'function' => 'scheduleOnPlanner',
        'description' => 'schedules a planned or deferred maintenance task from the planner board: sets its resource, replaces its participating employees when participants is given, and sets its slot (the end defaults to the start plus the planned duration); the resources are notified. Answers the task entry of the board with the conflicts of the slot in the given period: other tasks sharing an employee whose slot overlaps and absences of its employees. Conflicts never block scheduling. A task that is not planned or deferred, or an end before the start, answers 422.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the maintenance task',
                'example' => '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c',
            ],
            'date_scheduled_start' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the start of the slot, UTC, Y-m-d H:i:s',
                'example' => '2027-02-01 05:00:00',
                'required' => true,
            ],
            'date_scheduled_end' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the end of the slot, UTC, Y-m-d H:i:s; the start plus the planned duration when left out',
                'example' => '2027-02-01 06:30:00',
                'required' => false,
            ],
            'resource_type' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'the module of the resource: an employee, a provider account, an org unit or a job position',
                'example' => 'Employees',
                'required' => true,
            ],
            'resource_id' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the resource',
                'example' => '8c1d2e3f-4a5b-6c7d-8e9f-0a1b2c3d4e5f',
                'required' => true,
            ],
            'participants' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'description' => 'the ids of the participating employees; left out keeps the current ones',
                'example' => ['8c1d2e3f-4a5b-6c7d-8e9f-0a1b2c3d4e5f'],
                'required' => false,
            ],
            'period_start' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the start of the period of the board the conflicts are checked in, UTC, Y-m-d H:i:s',
                'example' => '2027-01-31 23:00:00',
                'required' => true,
            ],
            'period_end' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the end of the period of the board, UTC, Y-m-d H:i:s, exclusive',
                'example' => '2027-02-07 23:00:00',
                'required' => true,
            ],
        ],
        'responses' => $openAPI->json('the scheduled task as the board shows it, with its conflicts')->object(
            $openAPI->property('id', 'string', '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c', ['description' => 'the id of the task']),
            $openAPI->propertyArrayOf('conflicts', 'object', ['description' => 'the conflicts of the slot with type (task or absence), id and name'])
        ),
    ],
    [
        'method' => 'get',
        'route' => '/module/MaintenanceTasks/{id}/planner/suggestions',
        'class' => MaintenanceTasksController::class,
        'function' => 'getPlannerSuggestions',
        'description' => 'the earliest free slot of each given employee for a maintenance task, at most five ordered by start: within the working time of the service calendar of the employee (its own, else the one of its company code), not on a holiday or an absence, not overlapping another scheduled task the employee works on (as resource or participant) and not in the past. The slot is as long as the planned duration of the task (an hour without one) and is searched from today up to the end of its due day, or over the next four weeks when it is due earlier. Employees without a service calendar get no suggestion. Each suggestion has employeeId, employeeName, start and end (UTC, Y-m-d H:i:s); an empty list when nobody has a free slot.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the maintenance task',
                'example' => '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c',
            ],
            'employees' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the ids of the employees to search, comma separated',
                'example' => '8c1d2e3f-4a5b-6c7d-8e9f-0a1b2c3d4e5f,19661a94-df63-4dec-b96e-9f48642b7e95',
                'required' => true,
            ],
        ],
        'responses' => $openAPI->json('the suggested slots ordered by start')->arrayOfObjects(
            $openAPI->property('employeeId', 'string', '19661a94-df63-4dec-b96e-9f48642b7e95', ['description' => 'the id of the employee']),
            $openAPI->property('employeeName', 'string', 'Anna Wagner', ['description' => 'the name of the employee']),
            $openAPI->property('start', 'string', '2026-12-14 07:00:00', ['description' => 'the start of the slot, UTC']),
            $openAPI->property('end', 'string', '2026-12-14 09:00:00', ['description' => 'the end of the slot, UTC'])
        ),
    ],
    [
        'method' => 'delete',
        'route' => '/module/MaintenanceTasks/{id}/planner',
        'class' => MaintenanceTasksController::class,
        'function' => 'unscheduleOnPlanner',
        'description' => 'takes a planned or deferred maintenance task out of its slot back into the backlog of the planner board; resource and participants stay. A task that is not planned or deferred answers 422.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the maintenance task',
                'example' => '5b0c7e1a-2f3d-4e6a-8b9c-0d1e2f3a4b5c',
            ],
        ],
        'responses' => $openAPI->empty('the task is back in the backlog'),
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('maintenancetasks', '1.0', [], $routes);
