<?php
/***** SPICE-KREPORTER-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\modules\KReports\api\controllers\KReportsAIController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('kreportsai', '1.0');

$routes = [
    [
        'method'      => 'post',
        'route'       => '/module/KReports/generate',
        'class'       => KReportsAIController::class,
        'function'    => 'generateFromDescription',
        'description' => 'generate a new KReport from a free-text description using the GenerativeAI handler',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => false],
        'parameters'  => [
            'description' => [
                'in' => 'body',
                'description' => 'free text description of the report the user wants, required unless generated is passed',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Show me all accounts with open opportunities and the sum of the open opportunity amounts',
                'required' => false
            ],
            'generated' => [
                'in' => 'body',
                'description' => 'the report definition the report agent already generated in the assistant (json with report_module, name, description, listfields, wheregroups, whereconditions, integration_params, presentation_params, visualization_params, listtype, report_type, notes); saved without submitting the prompts again',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '{"report_module": "Accounts", "name": "Accounts by industry", "listfields": []}',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/KReports/{id}/modify',
        'class'       => KReportsAIController::class,
        'function'    => 'modifyFromDescription',
        'description' => 'modify an existing KReport from a free-text description of the desired changes, using the GenerativeAI handler',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => false],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'description' => 'id of the report to modify',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '3f2b5c1e-8a7d-4e21-9b0a-6c4d2e1f7a90',
                'required' => true
            ],
            'description' => [
                'in' => 'body',
                'description' => 'free text description of the changes the user wants, required unless generated is passed',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Also show the average opportunity amount and filter to only companycode DE01',
                'required' => false
            ],
            'generated' => [
                'in' => 'body',
                'description' => 'the changed report definition the report agent already generated in the assistant, in the shape of the generate route; saved without submitting the prompts again',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '{"report_module": "Accounts", "name": "Accounts by industry", "listfields": []}',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/module/KReports/ai/dictionary',
        'class'       => KReportsAIController::class,
        'function'    => 'getReportDictionary',
        'description' => 'for report agents: without modules, the names of all modules a report can be built on ({"available_modules": [...]}); with modules, the reportable fields of each of those modules keyed by module name - field names, types, enum keys with their labels and the link fields as {type: link, module: the module on the other side, cardinality: one or many, relationship_fields: the fields stored on a many-to-many relationship with their type}, without the fields a report cannot query; without modules also the report categories as report_categories [{id, name}]',
        'mcpToolName' => 'get_report_dictionary',
        'scope'       => 'read',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'modules' => [
                'in' => 'query',
                'description' => 'comma separated names of the modules whose reportable fields are returned, empty for the list of available modules',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Accounts,Opportunities',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/module/KReports/ai/capabilities',
        'class'       => KReportsAIController::class,
        'function'    => 'getReportCapabilities',
        'description' => 'for report agents: what the installed features of the reporter offer, keyed by feature id - every entry has area (the keys of the report definition it configures), instructions (how to fill them) and, where the system decides it, available (e.g. the chart types with their dimension settings, the layouts, the condition operators per field type, the formula functions, the reports a drilldown can open); read it before building a definition, a definition may only use what is listed here',
        'mcpToolName' => 'get_report_capabilities',
        'scope'       => 'read',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => []
    ],
    [
        'method'      => 'get',
        'route'       => '/module/KReports/{id}/ai/definition',
        'class'       => KReportsAIController::class,
        'function'    => 'getReportDefinition',
        'description' => 'for report agents: the current definition of an existing report in the shape the report agents generate - report_module, name, description, listfields, wheregroups, whereconditions, integration_params, presentation_params, listtype, report_type and visualization_params as {layout, chartheight, charts}',
        'mcpToolName' => 'get_report_definition',
        'scope'       => 'read',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'description' => 'id of the report',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '3f2b5c1e-8a7d-4e21-9b0a-6c4d2e1f7a90',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/KReports/ai/preview',
        'class'       => KReportsAIController::class,
        'function'    => 'previewReport',
        'description' => 'for report agents: runs a report definition without saving it and returns {columns: [{fieldid, name, display}], rows: the first 20 rows keyed by column name, row_count: the number of rows of the whole report, totals: the totals row keyed by column name or null} - or {error, path_errors: one message per path, presentation or chart setting that does not resolve or that the installed features do not offer} - or {error} with the reason when the query of the definition fails',
        'mcpToolName' => 'preview_report',
        'scope'       => 'read',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'definition' => [
                'in' => 'body',
                'description' => 'the report definition as json, in the shape the report agents generate (report_module, listfields, wheregroups, whereconditions, ...)',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '{"report_module": "Accounts", "listfields": [], "wheregroups": [], "whereconditions": []}',
                'required' => true
            ]
        ]
    ],
];

$RESTManager->registerRoutes($routes, 'kreportsai');
