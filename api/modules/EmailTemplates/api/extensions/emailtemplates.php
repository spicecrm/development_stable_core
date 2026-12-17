<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\EmailTemplates\api\controllers\EmailTemplatesController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('emailtemplates', '1.0');

$openAPI = new OpenApiResponse();

$routes = [
    [
        'method'      => 'get',
        'route'       => '/module/EmailTemplates/{modulename}/load',
        'class'       => EmailTemplatesController::class,
        'function'    => 'loadEmailTemplate',
        'description' => 'loads an email template for specified module',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'modulename' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of parent module',
                'example' => 'Accounts',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/module/EmailTemplates/{id}/parse/{parentmodule}/{parentid}',
        'class'       => EmailTemplatesController::class,
        'function'    => 'formatEmail',
        'description' => 'formats the email',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => ''
            ],
            'parentmodule' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of parent module',
                'example' => 'Accounts',
                'required' => true
            ],
            'parentid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'if of parent bean',
                'example' => '2816ba5c-97e7-11eb-8c42-00fffe0c4f07',
                'required' => true
            ]
        ]
    ],

    [
        'method'      => 'get',
        'route'       => '/module/EmailTemplates/contentmethods',
        'class'       => EmailTemplatesController::class,
        'function'    => 'getContentMethods',
        'description' => 'the content methods an email template can name in its content_method field: the public methods of the classes implementing EmailTemplateContentMethodsI in the emailtemplatecontentmethods directories of the modules',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [],
        'responses'   => $openAPI->json('the content methods sorted by class and method, an empty list when there are none. 403 when the current user may not edit email templates')->arrayOfObjects(
            $openAPI->property('class', ValidationMiddleware::TYPE_STRING, 'SpiceCRM\\modules\\EmailTemplates\\emailtemplatecontentmethods\\AttachmentContentMethods', ['description' => 'the class with its namespace']),
            $openAPI->property('method', ValidationMiddleware::TYPE_STRING, 'attachParentAttachments', ['description' => 'the method of the class']),
            $openAPI->property('value', ValidationMiddleware::TYPE_STRING, 'SpiceCRM\\modules\\EmailTemplates\\emailtemplatecontentmethods\\AttachmentContentMethods->attachParentAttachments', ['description' => 'the value the content_method field of the template stores'])
        )
    ],
    [
        'method'      => 'get',
        'route'       => '/module/EmailTemplates/{id}/attachments/{parentmodule}/{parentid}',
        'class'       => EmailTemplatesController::class,
        'function'    => 'getTemplateAttachments',
        'description' => 'the files an email from the template carries for the record: the files attached to the template and the PDFs of its linked output templates rendered for the record',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the email template',
                'example' => '4af9813b-3509-4cf3-83f0-384dee365f97',
                'required' => true
            ],
            'parentmodule' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'module of the record the output templates are rendered for',
                'example' => 'Travels',
                'required' => true
            ],
            'parentid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the record the output templates are rendered for',
                'example' => 'b97e2eda-6f71-0385-c44e-8f12e05de6b8',
                'required' => true
            ]
        ],
        'responses'   => $openAPI->json('the files in the order they are attached, the template files first; an empty list when the template has none. 403 when the current user may not view the record; 404 when the template or the record does not exist')->arrayOfObjects(
            $openAPI->property('filename', ValidationMiddleware::TYPE_STRING, 'Expense Reports SpiceCRM.pdf', ['description' => 'the file name, the output template name with .pdf for a rendered output template']),
            $openAPI->property('file_mime_type', ValidationMiddleware::TYPE_STRING, 'application/pdf', ['description' => 'the mime type of the file']),
            $openAPI->property('filesize', ValidationMiddleware::TYPE_NUMERIC, '727672', ['description' => 'the size of the file in bytes']),
            $openAPI->property('file', ValidationMiddleware::TYPE_STRING, 'JVBERi0xLjcK...', ['description' => 'the base64 encoded content of the file'])
        )
    ],
   /* [
        'method'      => 'post',
        'route'       => '/module/EmailTemplates/{id}/livecompile/{parentmodule}/{parentid}',
        'class'       => EmailTemplatesController::class,
        'function'    => 'getEmailBody',
        'description' => 'gets the body of an email',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => ''
            ],
            'parentmodule' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of parent module',
                'example' => 'Accounts',
                'required' => true
            ],
            'parentid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'if of parent bean',
                'example' => '2816ba5c-97e7-11eb-8c42-00fffe0c4f07',
                'required' => true
            ],
            'html' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'html string',
                'example' => '',
                'required' => true
            ],
            'field' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'html field',
                'example' => '',
                'required' => false
            ]
        ]
    ],*/

];
$RESTManager->registerRoutes($routes);

