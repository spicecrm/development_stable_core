<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\Activities\api\controllers\ActivityAssistantController;

$openAPI = new OpenApiResponse();

/**
 * the count of one value of a facet in the filter panel
 */
$countProperty = $openAPI->property('count', ValidationMiddleware::TYPE_NUMERIC, '3', ['description' => 'the number of assistant items with this value']);

/**
 * routes
 */
$routes = [
    [
        'method' => 'get',
        'route' => '/module/Activities/assistant/items',
        'class' => ActivityAssistantController::class,
        'function' => 'getItems',
        'description' => 'returns the open activities of the current user as owner or participant that match the assistant filter of their module, sorted by end date with items without end date last, together with the counts of the filter panel. The counts always cover all assistant items of the user, the selection only narrows the items. Only modules the user may list are searched.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'modules' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'comma separated modules the items are limited to',
                'example' => 'Calls,Tasks',
                'required' => false
            ],
            'due' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'comma separated due buckets the items are limited to: overdue, today, tomorrow, later, none (no end date)',
                'example' => 'overdue,today',
                'required' => false
            ],
            'parents' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'comma separated modules of the parent records the items are limited to, or none for items without parent',
                'example' => 'Accounts,none',
                'required' => false
            ],
            'roles' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'comma separated roles of the current user the items are limited to: owner, participant',
                'example' => 'owner',
                'required' => false
            ],
        ],
        'responses' => $openAPI->json('the matching assistant items and the counts of the filter panel')->object(
            $openAPI->property('total', ValidationMiddleware::TYPE_NUMERIC, '10', ['description' => 'the number of matching items']),
            $openAPI->propertyArrayOfObjects('items',
                $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '1e1a4002-43c9-eaca-74e2-585e9fe4feff', ['description' => 'the id of the record']),
                $openAPI->property('module', ValidationMiddleware::TYPE_STRING, 'Calls', ['description' => 'the module of the record']),
                $openAPI->property('date_start', ValidationMiddleware::TYPE_STRING, '2026-12-02T09:30:00Z', ['description' => 'the start in UTC, null when the record has none']),
                $openAPI->property('date_end', ValidationMiddleware::TYPE_STRING, '2026-12-02T10:00:00Z', ['description' => 'the end or due date in UTC, null when the record has none']),
                $openAPI->property('due', ValidationMiddleware::TYPE_STRING, 'today', ['description' => 'the due bucket in the time zone of the user: overdue, today, tomorrow, later or none']),
                $openAPI->property('role', ValidationMiddleware::TYPE_STRING, 'owner', ['description' => 'the role of the current user: owner or participant']),
                $openAPI->propertyArrayOfObjects('participants',
                    $openAPI->property('user_id', ValidationMiddleware::TYPE_GUID, '1', ['description' => 'the id of the user of a participating employee']),
                    $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'Christian Knoll', ['description' => 'the name of the user']),
                ),
                $openAPI->propertyArrayOf('parentmodules', ValidationMiddleware::TYPE_STRING, ['description' => 'the modules of the records the activity belongs to, each once']),
                $openAPI->propertyObject('data', $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'Follow up', ['description' => 'the record as returned by the module endpoints']))
            ),
            $openAPI->propertyObject('aggregations',
                $openAPI->propertyArrayOfObjects('modules', $openAPI->property('module', ValidationMiddleware::TYPE_STRING, 'Calls', ['description' => 'the module']), $countProperty),
                $openAPI->propertyArrayOfObjects('due', $openAPI->property('due', ValidationMiddleware::TYPE_STRING, 'overdue', ['description' => 'the due bucket']), $countProperty),
                $openAPI->propertyArrayOfObjects('parents', $openAPI->property('module', ValidationMiddleware::TYPE_STRING, 'Accounts', ['description' => 'the module of the parent records, an item with parents of several modules counts for each']), $countProperty),
                $openAPI->property('noparent', ValidationMiddleware::TYPE_NUMERIC, '1', ['description' => 'the number of items without parent']),
                $openAPI->propertyArrayOfObjects('roles', $openAPI->property('role', ValidationMiddleware::TYPE_STRING, 'participant', ['description' => 'the role of the user']), $countProperty)
            )
        ),
    ],
    [
        'method' => 'get',
        'route' => '/module/Activities/assistant/workload',
        'class' => ActivityAssistantController::class,
        'function' => 'getWeeklyLoad',
        'description' => 'returns the weekly load of the current user from Monday to Friday: per day the hours booked by the activities of the user with a start and an end (in any view and role, completed ones included, records longer than a day left out), the working time of the service calendar of the employee (or the one of the company code) and the absences of the employee, which leave no capacity on that day. Durations are in seconds.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'date' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_DATE,
                'description' => 'a date of the week, the current week when not given',
                'example' => '2026-12-02',
                'required' => false
            ],
        ],
        'responses' => $openAPI->json('the load of the week and its days')->object(
            $openAPI->property('week', ValidationMiddleware::TYPE_NUMERIC, '49', ['description' => 'the ISO week number']),
            $openAPI->property('booked', ValidationMiddleware::TYPE_NUMERIC, '59400', ['description' => 'the seconds booked in the week']),
            $openAPI->property('capacity', ValidationMiddleware::TYPE_NUMERIC, '115200', ['description' => 'the working seconds available in the week, absences subtracted']),
            $openAPI->property('scheduled', ValidationMiddleware::TYPE_NUMERIC, '136800', ['description' => 'the working seconds of the service calendar in the week']),
            $openAPI->property('absent', ValidationMiddleware::TYPE_NUMERIC, '21600', ['description' => 'the working seconds lost to absences in the week']),
            $openAPI->propertyArrayOfObjects('days',
                $openAPI->property('date', ValidationMiddleware::TYPE_DATE, '2026-12-02', ['description' => 'the day']),
                $openAPI->property('booked', ValidationMiddleware::TYPE_NUMERIC, '9000', ['description' => 'the seconds booked on the day']),
                $openAPI->property('appointments', ValidationMiddleware::TYPE_NUMERIC, '3', ['description' => 'the number of activities booked on the day']),
                $openAPI->property('scheduled', ValidationMiddleware::TYPE_NUMERIC, '28800', ['description' => 'the working seconds of the service calendar, 0 on a holiday']),
                $openAPI->property('absent', ValidationMiddleware::TYPE_NUMERIC, '0', ['description' => 'the working seconds lost to an absence']),
                $openAPI->property('capacity', ValidationMiddleware::TYPE_NUMERIC, '28800', ['description' => 'the working seconds available, 0 on a day of absence']),
                $openAPI->property('absence', ValidationMiddleware::TYPE_STRING, 'Vacation', ['description' => 'the type of the absence on the day, null when the user is present'])
            )
        ),
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('activityassistant', '1.0', [], $routes);
