<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\includes\SystemExport\api\controllers\SystemExportController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('systemexport', '1.0');

$openAPI = new OpenApiResponse();

$streamParameter = [
    'in' => 'path',
    'description' => 'the name of a file stream of the system, upload or media, one of the streams of the manifest',
    'type' => ValidationMiddleware::TYPE_STRING,
    'example' => 'upload',
];

$routes = [
    [
        'method' => 'get',
        'route' => '/system/export/manifest',
        'class' => SystemExportController::class,
        'function' => 'getManifest',
        'description' => 'what the system consists of, for its transfer into another system, e.g. the import into a tenant: its version, the loaded packages and languages, every table with its number of rows, the file streams and the encryption passphrase its encrypted values need; only available to an administrator',
        'scope' => 'read',
        'options' => ['noAuth' => false, 'adminOnly' => true],
        'parameters' => [],
        'responses' => $openAPI->json('the manifest of the system. 403 when the user is no administrator')->object(
            $openAPI->property('version', ValidationMiddleware::TYPE_STRING, '2026.03.001', ['description' => 'the version of the system'], true),
            $openAPI->propertyArrayOf('packages', 'string', ['description' => 'the loaded packages, e.g. core, schedulerjobs', 'example' => ['core', 'schedulerjobs']], true),
            $openAPI->propertyArrayOf('languages', 'string', ['description' => 'the languages with translations, e.g. de_DE, en_us', 'example' => ['de_DE', 'en_us']], true),
            $openAPI->propertyArrayOfObjects('tables',
                $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'accounts', ['description' => 'the name of the table'], true),
                $openAPI->property('rows', 'integer', '1520', ['description' => 'the number of rows'], true),
                $openAPI->property('keyed', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'true when the table has an id column, its pages follow the id, else the position of the rows'], true)
            ),
            $openAPI->propertyArrayOf('streams', 'string', ['description' => 'the file streams with the files of the system: upload and media, those the system has', 'example' => ['upload', 'media']], true),
            $openAPI->property('passphrase', ValidationMiddleware::TYPE_STRING, '', ['description' => 'the encryption passphrase of the system, the encrypted values of its tables can only be read with it'], true)
        ),
    ],
    [
        'method' => 'get',
        'route' => '/system/export/tables/{table}',
        'class' => SystemExportController::class,
        'function' => 'getTableRows',
        'description' => 'a page of the rows of a table, unchanged: a table with an id column is paged by its id, any other one by the position of its rows; values that are no valid UTF-8, e.g. binary data, are base64 encoded; only available to an administrator',
        'scope' => 'read',
        'options' => ['noAuth' => false, 'adminOnly' => true],
        'parameters' => [
            'table' => [
                'in' => 'path',
                'description' => 'the name of the table',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'accounts',
            ],
            'after' => [
                'in' => 'query',
                'description' => 'the next of the previous page: the id of its last row, or for a table without id the number of rows read before; empty for the first page',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '0a5ef3b4-27c1-4f39-9a64-8f0b2d6c1e57',
            ],
            'limit' => [
                'in' => 'query',
                'description' => 'the number of rows of the page, at most 5000, the default',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => '2000',
            ],
        ],
        'responses' => $openAPI->json('the page of rows. 403 when the user is no administrator, 404 when the table does not exist')->object(
            $openAPI->property('rows', ValidationMiddleware::TYPE_ARRAY, '[{"id": "0a5ef3b4-27c1-4f39-9a64-8f0b2d6c1e57", "name": "ACME"}]', ['description' => 'the rows, each with all columns of the table'], true),
            $openAPI->property('encoded', ValidationMiddleware::TYPE_OBJECT, '{"3": ["content"]}', ['description' => 'the base64 encoded columns per index of a row in rows'], true),
            $openAPI->property('next', ValidationMiddleware::TYPE_STRING, '0a5ef3b4-27c1-4f39-9a64-8f0b2d6c1e57', ['description' => 'the after of the next page, null on the last page'], true)
        ),
    ],
    [
        'method' => 'get',
        'route' => '/system/export/files/{stream}',
        'class' => SystemExportController::class,
        'function' => 'listFiles',
        'description' => 'a page of the files of a file stream with their path and size, sorted by path; the files of the tenants of a multitenant platform are left out; only available to an administrator',
        'scope' => 'read',
        'options' => ['noAuth' => false, 'adminOnly' => true],
        'parameters' => [
            'stream' => $streamParameter,
            'after' => [
                'in' => 'query',
                'description' => 'the path of the last file of the previous page, empty for the first page',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '0a5ef3b4-27c1-4f39-9a64-8f0b2d6c1e57',
            ],
        ],
        'responses' => $openAPI->json('the page of files. 403 when the user is no administrator, 404 when the stream does not exist')->object(
            $openAPI->propertyArrayOfObjects('files',
                $openAPI->property('path', ValidationMiddleware::TYPE_STRING, '0a5ef3b4-27c1-4f39-9a64-8f0b2d6c1e57', ['description' => 'the path of the file below the root of the stream'], true),
                $openAPI->property('size', 'integer', '20480', ['description' => 'the size in bytes'], true)
            ),
            $openAPI->property('next', ValidationMiddleware::TYPE_STRING, '0a5ef3b4-27c1-4f39-9a64-8f0b2d6c1e57', ['description' => 'the after of the next page, null on the last page'], true)
        ),
    ],
    [
        'method' => 'get',
        'route' => '/system/export/files/{stream}/content',
        'class' => SystemExportController::class,
        'function' => 'getFile',
        'description' => 'the content of a file of a file stream as application/octet-stream; only available to an administrator',
        'scope' => 'read',
        'options' => ['noAuth' => false, 'adminOnly' => true],
        'parameters' => [
            'stream' => $streamParameter,
            'path' => [
                'in' => 'query',
                'description' => 'the path of the file below the root of the stream, as the file listing returns it',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => '0a5ef3b4-27c1-4f39-9a64-8f0b2d6c1e57',
            ],
        ],
        'responses' => [
            '200' => ['description' => 'the content of the file as application/octet-stream'],
            '400' => ['description' => 'the path leaves the stream or points into the files of the tenants'],
            '403' => ['description' => 'the user is no administrator'],
            '404' => ['description' => 'the stream or the file does not exist'],
        ],
    ],
];

$RESTManager->registerRoutes($routes);
