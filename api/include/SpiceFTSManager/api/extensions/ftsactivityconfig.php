<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceFTSManager\api\controllers\FTSActivityConfigController;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

$openAPI = new OpenApiResponse();

/**
 * the tables the activity configuration is read from and written to
 */
$activityConfigTables = ['sysactivityconfig', 'syscustomactivityconfig', 'sysactivityconfigpaths', 'syscustomactivityconfigpaths'];

/**
 * the properties of one activity configuration as returned by the endpoints
 */
$activityConfigProperties = [
    $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '2f6b0c1e-4a7d-4d6b-9a51-1c2e3f4a5b6c', ['description' => 'the id of the configuration row']),
    $openAPI->property('module', ValidationMiddleware::TYPE_STRING, 'Calls', ['description' => 'the module the configuration is for']),
    $openAPI->property('scope', ValidationMiddleware::TYPE_STRING, 'c', ['description' => 'g for the global, c for the custom configuration; a custom configuration replaces the global one of the module']),
    $openAPI->property('date_end', ValidationMiddleware::TYPE_STRING, 'date_end', ['description' => 'the field holding the end or due date, empty when the records have none and are shown as open without due date']),
    $openAPI->property('date_start', ValidationMiddleware::TYPE_STRING, 'date_start', ['description' => 'the field holding the start date, empty if the module has none']),
    $openAPI->property('activities_filter_id', ValidationMiddleware::TYPE_STRING, '6c1d2e3f-4a5b-4c6d-8e7f-9a0b1c2d3e4f', ['description' => 'module filter of the records shown as open activities in the Activity Stream, empty for none']),
    $openAPI->property('history_filter_id', ValidationMiddleware::TYPE_STRING, '7d2e3f4a-5b6c-4d7e-9f8a-0b1c2d3e4f5a', ['description' => 'module filter of the records shown as history in the Activity Stream, empty for none']),
    $openAPI->property('assistant_filter_id', ValidationMiddleware::TYPE_STRING, '8e3f4a5b-6c7d-4e8f-a09b-1c2d3e4f5a6b', ['description' => 'module filter of the records shown in the Assistant, empty for none']),
    $openAPI->property('calendar_filter_id', ValidationMiddleware::TYPE_STRING, '', ['description' => 'module filter of the records shown in the Calendar, empty for none']),
    $openAPI->property('package', ValidationMiddleware::TYPE_STRING, 'core', ['description' => 'the package of the configuration']),
    $openAPI->property('version', ValidationMiddleware::TYPE_STRING, '2026.03.001', ['description' => 'the version of the configuration']),
    $openAPI->propertyArrayOfObjects('parents',
        $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '9f4a5b6c-7d8e-4f9a-b10c-2d3e4f5a6b7c', ['description' => 'the id of the path row']),
        $openAPI->property('path', ValidationMiddleware::TYPE_STRING, 'root:Calls::link:Calls:contacts::field:id', ['description' => 'the fts field path resolving to the records the activity belongs to']),
        $openAPI->property('fieldname', ValidationMiddleware::TYPE_STRING, 'id', ['description' => 'the field the path ends in']),
        $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'contact_ids', ['description' => 'the display name of the path'])
    ),
    $openAPI->propertyArrayOfObjects('employees',
        $openAPI->property('id', ValidationMiddleware::TYPE_GUID, 'a05b6c7d-8e9f-4a0b-c21d-3e4f5a6b7c8d', ['description' => 'the id of the path row']),
        $openAPI->property('path', ValidationMiddleware::TYPE_STRING, 'root:Calls::link:Calls:users::field:id', ['description' => 'the fts field path resolving to the users working on the activity']),
        $openAPI->property('fieldname', ValidationMiddleware::TYPE_STRING, 'id', ['description' => 'the field the path ends in']),
        $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'user_ids', ['description' => 'the display name of the path']),
        $openAPI->property('role', ValidationMiddleware::TYPE_STRING, 'participant', ['description' => 'owner or participant'])
    ),
];

/**
 * the module in the path of the module specific routes
 */
$moduleParameter = [
    'in' => 'path',
    'type' => ValidationMiddleware::TYPE_MODULE,
    'description' => 'the module of the activity configuration',
    'example' => 'Calls',
    'required' => true
];

/**
 * routes
 */
$routes = [
    [
        'method' => 'get',
        'route' => '/configuration/activities',
        'class' => FTSActivityConfigController::class,
        'function' => 'getActivityConfigs',
        'scope' => 'read',
        'dictionaries' => $activityConfigTables,
        'description' => 'returns the activity configuration of every module that has one: date fields, the module filters of the four views (Activities, History, Assistant, Calendar) and the parent and employee paths',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [],
        'responses' => $openAPI->json('the activity configurations of all configured modules, the custom configuration of a module in place of its global one')->arrayOfObjects(...$activityConfigProperties),
    ],
    [
        'method' => 'get',
        'route' => '/configuration/activities/{module}',
        'class' => FTSActivityConfigController::class,
        'function' => 'getActivityConfig',
        'scope' => 'read',
        'dictionaries' => $activityConfigTables,
        'description' => 'returns the activity configuration of one module; 404 when the module has none',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'module' => $moduleParameter,
        ],
        'responses' => $openAPI->json('the activity configuration of the module, the custom one if the module has one, otherwise the global one')->object(...$activityConfigProperties),
    ],
    [
        'method' => 'post',
        'route' => '/configuration/activities/{module}',
        'class' => FTSActivityConfigController::class,
        'function' => 'saveActivityConfig',
        'scope' => 'edit',
        'dictionaries' => $activityConfigTables,
        'description' => 'saves the activity configuration of one module in the global or the custom layer and returns it as stored; paths missing from the request are deleted. The changes are recorded in the active change request. 400 when the module does not exist, a filter is not a module filter of the module, a path does not start at the module or an employee path has no valid role',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'module' => $moduleParameter,
            'scope' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['g', 'c'],
                'description' => 'g stores the configuration in the global, c in the custom layer',
                'example' => 'c',
                'required' => true
            ],
            'date_end' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the field holding the end or due date, empty when the records have none and are shown as open without due date',
                'example' => 'date_end',
                'required' => false
            ],
            'date_start' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the field holding the start date, empty if the module has none',
                'example' => 'date_start',
                'required' => false
            ],
            'activities_filter_id' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'module filter of the records shown as open activities in the Activity Stream, empty for none',
                'example' => '6c1d2e3f-4a5b-4c6d-8e7f-9a0b1c2d3e4f',
                'required' => false
            ],
            'history_filter_id' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'module filter of the records shown as history in the Activity Stream, empty for none',
                'example' => '7d2e3f4a-5b6c-4d7e-9f8a-0b1c2d3e4f5a',
                'required' => false
            ],
            'assistant_filter_id' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'module filter of the records shown in the Assistant, empty for none',
                'example' => '8e3f4a5b-6c7d-4e8f-a09b-1c2d3e4f5a6b',
                'required' => false
            ],
            'calendar_filter_id' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'module filter of the records shown in the Calendar, empty for none',
                'example' => '',
                'required' => false
            ],
            'package' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the package of the configuration; when empty the package of the stored configuration is kept',
                'example' => 'core',
                'required' => false
            ],
            'version' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the version of the configuration; when empty the version of the stored configuration is kept',
                'example' => '2026.03.001',
                'required' => false
            ],
            'parents' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'description' => 'the parent paths in their order, each {id, path, fieldname, name}; a path starts at the module (root:<module>::) and ends in a field',
                'example' => '[{"id":"9f4a5b6c-7d8e-4f9a-b10c-2d3e4f5a6b7c","path":"root:Calls::field:parent_id","fieldname":"parent_id","name":"parent_id"}]',
                'required' => false
            ],
            'employees' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'description' => 'the employee paths in their order, each {id, path, fieldname, name, role} with role owner or participant',
                'example' => '[{"id":"a05b6c7d-8e9f-4a0b-c21d-3e4f5a6b7c8d","path":"root:Calls::field:assigned_user_id","fieldname":"assigned_user_id","name":"assigned_user_id","role":"owner"}]',
                'required' => false
            ],
        ],
        'responses' => $openAPI->json('the activity configuration of the module as stored')->object(...$activityConfigProperties),
    ],
    [
        'method' => 'delete',
        'route' => '/configuration/activities/{module}/{scope}',
        'class' => FTSActivityConfigController::class,
        'function' => 'deleteActivityConfig',
        'scope' => 'delete',
        'dictionaries' => $activityConfigTables,
        'description' => 'deletes the activity configuration of one module in one layer together with its paths; a global configuration of the module applies again afterwards. 404 when the module has no configuration in that layer',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'module' => $moduleParameter,
            'scope' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['g', 'c'],
                'description' => 'g deletes the global, c the custom configuration',
                'example' => 'c',
                'required' => true
            ],
        ],
        'responses' => $openAPI->empty('the configuration and its paths are deleted'),
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('ftsactivityconfig', '1.0', [], $routes);
