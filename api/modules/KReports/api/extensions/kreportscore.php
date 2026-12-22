<?php
/***** SPICE-KREPORTER-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\KReports\api\controllers\KReportsCoreController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('reporting', '1.0');

$openAPI = new OpenApiResponse();

/**
 * the body of a run of the presentation or the visualization with runtime filters
 */
$runParameters = [
    'id' => [
        'in' => 'path',
        'description' => 'the id of the report',
        'type' => ValidationMiddleware::TYPE_GUID,
        'example' => '004fa7fd-1967-53cd-bd84-9684cf3b0721',
        'required' => true,
    ],
    'start' => [
        'in' => 'body',
        'description' => 'the offset of the first row',
        'type' => ValidationMiddleware::TYPE_NUMERIC,
        'example' => 0,
        'required' => false,
    ],
    'limit' => [
        'in' => 'body',
        'description' => 'the number of rows, all rows of the presentation and 1000 rows for the visualization when it is 0 or missing',
        'type' => ValidationMiddleware::TYPE_NUMERIC,
        'example' => 50,
        'required' => false,
    ],
    'sort' => [
        'in' => 'body',
        'description' => 'the field id to sort by when dir is given, otherwise a json list of property and direction',
        'type' => ValidationMiddleware::TYPE_STRING,
        'example' => '[{"property": "k8e700d6965745cf48751bd3c993e1a3a", "direction": "ASC"}]',
        'required' => false,
    ],
    'dir' => [
        'in' => 'body',
        'description' => 'the sort direction when sort is a field id',
        'type' => ValidationMiddleware::TYPE_STRING,
        'example' => 'asc',
        'required' => false,
    ],
    'whereConditions' => [
        'in' => 'body',
        'description' => 'the user-editable where conditions of the report with the values the user set, as json, matched by fieldid',
        'type' => ValidationMiddleware::TYPE_STRING,
        'example' => '[{"fieldid": "k4bb7777781da531fa5721b11f204ebf5", "operator": "equals", "value": "Banking", "valuekey": "Banking"}]',
        'required' => false,
    ],
    'dynamicoptionsfromurl' => [
        'in' => 'body',
        'description' => 'base64 encoded json of dynamic options from the url that override where conditions, matched by fieldid or reference',
        'type' => ValidationMiddleware::TYPE_STRING,
        'example' => '',
        'required' => false,
    ],
    'dynamicoptions' => [
        'in' => 'body',
        'description' => 'json of dynamic options from a drilldown that override where conditions, matched by fieldid',
        'type' => ValidationMiddleware::TYPE_STRING,
        'example' => '',
        'required' => false,
    ],
    'blockDynamicoptions' => [
        'in' => 'body',
        'description' => 'ignore the dynamic options',
        'type' => ValidationMiddleware::TYPE_BOOL,
        'example' => false,
        'required' => false,
    ],
    'filter' => [
        'in' => 'body',
        'description' => 'the id of a saved filter of the report whose conditions replace the where conditions',
        'type' => ValidationMiddleware::TYPE_GUID,
        'example' => '71bbe40e-8bf7-11eb-917e-42010a84004c',
        'required' => false,
    ],
    'parentbeanId' => [
        'in' => 'body',
        'description' => 'the id of the record the report runs for, used by parent conditions',
        'type' => ValidationMiddleware::TYPE_GUID,
        'example' => '6b192296-8bf7-11eb-917e-42010a84004c',
        'required' => false,
    ],
    'parentbeanModule' => [
        'in' => 'body',
        'description' => 'the module of the record the report runs for',
        'type' => ValidationMiddleware::TYPE_STRING,
        'example' => 'Accounts',
        'required' => false,
    ],
    'snapshotid' => [
        'in' => 'body',
        'description' => 'the id of a snapshot of the report to read the rows from instead of running it; runtime filters do not apply to a snapshot',
        'type' => ValidationMiddleware::TYPE_STRING,
        'example' => '0',
        'required' => false,
    ],
    'filters' => [
        'in' => 'body',
        'description' => 'runtime filters added to the conditions of the report with AND, e.g. from a click: each names a list field of the report by path (or fieldid), an operator (equals, notequal, oneof, oneofnot, greater, greaterequal, less, lessequal, between, starts, contains, isempty, isnotempty, isnull) and raw database values; a field the report does not list or another operator answers 400, unless the filter is marked optional (a filter a dashboard passes to all its dashlets), which is then left out',
        'type' => ValidationMiddleware::TYPE_ARRAY,
        'example' => '[{"path": "root:Accounts::field:industry", "operator": "equals", "value": "Banking", "optional": false}]',
        'required' => false,
    ],
    'interactionkeys' => [
        'in' => 'body',
        'description' => 'return with every record or chart value its interaction key, the raw values of its dimensions by field path, and the dimensions the keys are built from',
        'type' => ValidationMiddleware::TYPE_BOOL,
        'example' => true,
        'required' => false,
    ],
];


$routes = [

    [
        'method' => 'get',
        'route' => '/module/KReports/core/whereoperators/all',
        'class' => KReportsCoreController::class,
        'function' => 'getAllWhereOperators',
        'description' => 'the where operators the report designer offers per field type, and the prebuilt custom functions a column can use',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'responses' => $openAPI->json('the operator and custom function configuration of the report designer')->object(
            $openAPI->property('operatorCount', ValidationMiddleware::TYPE_OBJECT, '{"between": 2, "equals": 1, "thisyear": 0}', ['description' => 'how many values each where operator takes']),
            $openAPI->property('operatorTypes', ValidationMiddleware::TYPE_OBJECT, '{"date": ["equals", "between", "thisyear"]}', ['description' => 'the where operators offered per where type, in their order']),
            $openAPI->property('operatorAssignments', ValidationMiddleware::TYPE_OBJECT, '{"datetime": "date", "varchar": "varchar"}', ['description' => 'the where type of each field type']),
            $openAPI->propertyArrayOfObjects('customFunctions',
                $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'month', ['description' => 'the key of the function a list field stores in customfunction']),
                $openAPI->property('label', ValidationMiddleware::TYPE_STRING, 'LBL_MONTH', ['description' => 'the label of the function']),
                $openAPI->propertyArrayOf('fieldtypes', ValidationMiddleware::TYPE_STRING, ['description' => 'the field types the function is offered for, empty for all', 'example' => ['date', 'datetime']]),
                $openAPI->property('isperiod', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'whether the function groups a date by a period, so empty periods can be filled'])
            )
        ),
    ],
    [
        'method' => 'get',
        'route' => '/module/KReports/core/wherefunctions',
        'class' => KReportsCoreController::class,
        'function' => 'getWhereFunctions',
        'description' => 'get the where functions',
        'options' => ['noAuth' => false, 'adminOnly' => false],
    ],
    [
        'method' => 'get',
        'route' => '/module/KReports/core/charttypes',
        'class' => KReportsCoreController::class,
        'function' => 'getChartTypes',
        'description' => 'the chart types the installed parts of the reporter draw, with the dimension settings each is offered for, and the chart options they add',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'responses' => $openAPI->json('the chart types and options the report designer offers')->object(
            $openAPI->property('types', ValidationMiddleware::TYPE_OBJECT, '{"Column": ["111", "10N", "21N", "221"], "Pie": ["111", "10N"]}', ['description' => 'the dimension settings by chart type: 111 one dimension with one series, 10N values without a dimension, 21N one dimension with several values, 221 two dimensions']),
            $openAPI->propertyArrayOf('options', ValidationMiddleware::TYPE_STRING, ['description' => 'the chart options the installed parts add: waterfall, combo', 'example' => ['combo', 'waterfall']])
        ),
    ],
    [
        'method' => 'get',
        'route' => '/module/KReports/core/enumoptions',
        'class' => KReportsCoreController::class,
        'function' => 'getEnumOptions',
        'description' => 'get the enum options',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'path' => [
                'in' => 'query',
                'description' => 'get options values for field within the path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '',
                'required' => true
            ],
            'grouping' => [
                'in' => 'query',
                'description' => 'handle grouping for the field if grouping exists',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false
            ],
            'operators' => [
                'in' => 'query',
                'description' => 'json string used for multienums',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false
            ],
        ]
    ],




    [
        'method' => 'get',
        'route' => '/module/KReports/{id}/presentation',
        'class' => KReportsCoreController::class,
        'function' => 'getPresentation',
        'description' => 'build the query to retrieve results displayed in presentation',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'start' => [
                'in' => 'query',
                'description' => 'offset for database query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => 0,
                'required' => false,
            ],
            'limit' => [
                'in' => 'query',
                'description' => 'limit for database query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => 50,
                'required' => false,
            ],
            'dir'=> [
                'in' => 'query',
                'description' => 'sort direction asc |desc',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'asc',
                'required' => false,
            ],
            'sort' => [
                'in' => 'query',
                'description' => 'json string containing property and sort direction combinations',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '',
                'required' => false,
            ],
            'whereConditions' => [
                'in' => 'query',
                'description' => 'json string containing the were conditions',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 0,
                'required' => false,
            ],
            'dynamicoptionsfromurl' => [
                'in' => 'query',
                'description' => 'url encoded string containing dynamic options to override where clause',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '',
                'required' => false,
            ],
        ]
    ],
    [
        'method' => 'post',
        'route' => '/module/KReports/{id}/presentation/dynamicoptions',
        'class' => KReportsCoreController::class,
        'function' => 'getPresentationWithFilters',
        'description' => 'alias of POST /module/KReports/{id}/presentation, kept for one release',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'start' => [
                'in' => 'query',
                'description' => 'offset for database query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => 0,
                'required' => false,
            ],
            'limit' => [
                'in' => 'query',
                'description' => 'limit for database query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => 50,
                'required' => false,
            ],
            'dir'=> [
                'in' => 'query',
                'description' => 'sort direction asc |desc',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'asc',
                'required' => false,
            ],
            'sort' => [
                'in' => 'query',
                'description' => 'json string containing property and sort direction combinations',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '',
                'required' => false,
            ],
            'whereConditions' => [
                'in' => 'query',
                'description' => 'json string containing the were conditions',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 0,
                'required' => false,
            ],
            'dynamicoptionsfromurl' => [
                'in' => 'query',
                'description' => 'url encoded string containing dynamic options to override where clause',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '',
                'required' => false,
            ],
            'dynamicoptions' => [
                'in' => 'body',
                'description' => 'an url encoded string containing parameters to pass to the report being loaded',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '- to do -',
                'required' => false
            ],
            'blockDynamicoptions' => [
                'in' => 'body',
                'description' => 'tell if dynamicoptions should be considered or not',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'example' => false,
                'required' => false
            ],
            'filter' => [
                'in' => 'body',
                'description' => 'id of a kreporter filter to load with the report',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '71bbe40e-8bf7-11eb-917e-42010a84004c',
                'required' => false
            ],
            'parentbeanId' => [
                'in' => 'body',
                'description' => 'id of the parent bean (drilldown capability)',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '6b192296-8bf7-11eb-917e-42010a84004c',
                'required' => false
            ],
            'parentbeanModule' => [
                'in' => 'body',
                'description' => 'module name of the parent bean (drilldown capability)',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Contacts',
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/module/KReports/{id}/presentation',
        'class' => KReportsCoreController::class,
        'function' => 'getPresentationWithFilters',
        'description' => 'runs the report with the conditions, saved filter and runtime filters of the body and returns the rows its presentation shows; with interactionkeys every record carries its interaction key',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => $runParameters,
        'responses' => $openAPI->json('the rows of the report as the presentation shows them, with their field metadata, totals and count')->object(
            $openAPI->property('records', ValidationMiddleware::TYPE_ARRAY, '[{"k8e700d6965745cf48751bd3c993e1a3a": "Banking", "interactionkey": {"root:Accounts::field:industry": "Banking"}}]', ['description' => 'the rows by field id with raw database values; interactionkey only when asked for']),
            $openAPI->property('metaData', ValidationMiddleware::TYPE_OBJECT, '{"totalProperty": "count", "root": "records", "fields": []}', ['description' => 'the columns of the records with their sort type and link']),
            $openAPI->property('reportmetadata', ValidationMiddleware::TYPE_OBJECT, '{"presentation_params": {}, "fields": []}', ['description' => 'the presentation settings and the list fields of the report']),
            $openAPI->property('recordtotal', ValidationMiddleware::TYPE_OBJECT, '{"k9c7003b0ca5b5171a453778e463fcf7": "1200"}', ['description' => 'the totals of the summary functions, only for a report that has them']),
            $openAPI->property('count', ValidationMiddleware::TYPE_NUMERIC, '29', ['description' => 'the number of rows of the report with the filters applied']),
            $openAPI->property('interaction', ValidationMiddleware::TYPE_OBJECT, '{"dimensions": [{"fieldid": "k8e700d6965745cf48751bd3c993e1a3a", "path": "root:Accounts::field:industry", "name": "Industry"}]}', ['description' => 'the dimensions the interaction keys are built from, only when asked for'])
        ),
    ],

    [
        'method' => 'get',
        'route' => '/module/KReports/{id}/visualization/layout',
        'class' => KReportsCoreController::class,
        'function' => 'getVisualizationLayout',
        'description' => 'get the items of the visualization of a report without running it: their plugin, position and size, and the settings of the charts a client renders as placeholder while the data of the visualization is loading',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the report',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => 'd7fbee83-103d-92f8-5780-6ad70e79c2bf'
            ]
        ],
        'responses' => $openAPI->json('the items of the visualization in the order of the layout')->arrayOfObjects(
            $openAPI->property('plugin', ValidationMiddleware::TYPE_STRING, 'spicecharts', ['description' => 'the visualization plugin the item is rendered with']),
            $openAPI->propertyObject('layout',
                $openAPI->property('top', ValidationMiddleware::TYPE_STRING, '0%'),
                $openAPI->property('left', ValidationMiddleware::TYPE_STRING, '50%'),
                $openAPI->property('height', ValidationMiddleware::TYPE_STRING, '100%'),
                $openAPI->property('width', ValidationMiddleware::TYPE_STRING, '50%')
            ),
            $openAPI->property('uid', ValidationMiddleware::TYPE_STRING, 'kdd0a9473b41bd1401492f030303ccc55', ['description' => 'the id of the item in the visualization params']),
            $openAPI->property('data', ValidationMiddleware::TYPE_OBJECT, '{"title": "Sales Pipeline", "dimensional": 1, "type": "Column"}', ['description' => 'the settings of the chart without values, as returned with the data of the visualization; null for a plugin that renders no placeholder'])
        )
    ],
    [
        'method' => 'get',
        'route' => '/module/KReports/{id}/visualization',
        'class' => KReportsCoreController::class,
        'function' => 'getVisualization',
        'description' => '',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'start' => [
                'in' => 'query',
                'description' => 'offset for database query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => 0,
                'required' => false,
            ],
            'limit' => [
                'in' => 'query',
                'description' => 'limit for database query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => 50,
                'required' => false,
            ],
            'dir'=> [
                'in' => 'query',
                'description' => 'sort direction asc |desc',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'asc',
                'required' => false,
            ],
            'sort' => [
                'in' => 'query',
                'description' => 'json string containing property and sort direction combinations',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '',
                'required' => false,
                'options' => ['asc', 'desc']
            ],
            'whereConditions' => [
                'in' => 'query',
                'description' => 'json string containing the were conditions',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 0,
                'required' => false,
            ],
            'dynamicoptionsfromurl' => [
                'in' => 'query',
                'description' => 'url encoded string containing dynamic options to override where clause',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '',
                'required' => false,
            ],
        ]
    ],
    [
        'method' => 'post',
        'route' => '/module/KReports/{id}/visualization/dynamicoptions',
        'class' => KReportsCoreController::class,
        'function' => 'getVisualizationWithFilters',
        'description' => 'alias of POST /module/KReports/{id}/visualization, kept for one release',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'start' => [
                'in' => 'query',
                'description' => 'offset for database query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => 0,
                'required' => false,
            ],
            'limit' => [
                'in' => 'query',
                'description' => 'limit for database query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => 50,
                'required' => false,
            ],
            'dir'=> [
                'in' => 'query',
                'description' => 'sort direction asc |desc',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'asc',
                'required' => false,
            ],
            'sort' => [
                'in' => 'query',
                'description' => 'json string containing property and sort direction combinations',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '',
                'required' => false,
            ],
            'whereConditions' => [
                'in' => 'query',
                'description' => 'json string containing the were conditions',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 0,
                'required' => false,
            ],
            'dynamicoptionsfromurl' => [
                'in' => 'query',
                'description' => 'url encoded string containing dynamic options to override where clause',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '',
                'required' => false,
            ],
            'dynamicoptions' => [
                'in' => 'body',
                'description' => 'an url encoded string containing parameters to pass to the report being loaded',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '- to do -',
                'required' => false
            ],
            'blockDynamicoptions' => [
                'in' => 'body',
                'description' => 'tell if dynamicoptions should be considered or not',
                'type' => 'bool',
                'example' => false,
                'required' => false
            ],
            'filter' => [
                'in' => 'body',
                'description' => 'id of a kreporter filter to load with the report',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '71bbe40e-8bf7-11eb-917e-42010a84004c',
                'required' => false
            ],
            'parentbeanId' => [
                'in' => 'body',
                'description' => 'id of the parent bean (drilldown capability)',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '6b192296-8bf7-11eb-917e-42010a84004c',
                'required' => false
            ],
            'parentbeanModule' => [
                'in' => 'body',
                'description' => 'module name of the parent bean (drilldown capability)',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Contacts',
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/module/KReports/{id}/visualization',
        'class' => KReportsCoreController::class,
        'function' => 'getVisualizationWithFilters',
        'description' => 'runs the report with the conditions, saved filter and runtime filters of the body and returns the items of its visualization with their data; with interactionkeys the values of a SpiceCharts chart carry their interaction keys',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => $runParameters,
        'responses' => $openAPI->json('the items of the visualization in the order of the layout')->arrayOfObjects(
            $openAPI->property('plugin', ValidationMiddleware::TYPE_STRING, 'spicecharts', ['description' => 'the visualization plugin the item is rendered with']),
            $openAPI->property('layout', ValidationMiddleware::TYPE_OBJECT, '{"top": "0%", "left": "0%", "height": "100%", "width": "100%"}', ['description' => 'the position and size of the item']),
            $openAPI->property('uid', ValidationMiddleware::TYPE_STRING, 'kdd0a9473b41bd1401492f030303ccc55', ['description' => 'the id of the item in the visualization params']),
            $openAPI->property('data', ValidationMiddleware::TYPE_OBJECT, '{"type": "Column", "items": [{"label": "Banking", "value": 3, "key": {"root:Accounts::field:industry": "Banking"}}], "interaction": {"dimensions": []}}', ['description' => 'the chart data as the plugin renders it; for SpiceCharts with interactionkeys a key on every item, categoryKeys next to the categories, a key on every series of a second dimension, and the dimensions']),
            $openAPI->property('params', ValidationMiddleware::TYPE_OBJECT, '{}', ['description' => 'the settings of the item from the report definition'])
        ),
    ],

];

$RESTManager->registerRoutes($routes);

