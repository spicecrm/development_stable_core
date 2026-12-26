<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\Administration\api\controllers\PackageController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;

$routes = [
    [
        'method'      => 'get',
        'route'       => '/configuration/packages/repositories',
        'class'       => PackageController::class,
        'function'    => 'getRepositories',
        'description' => 'get the links to available repositories to retrieve packages from',
        'scope'       => 'read',
        'options'     => ['adminOnly' => true, 'aclAction' => 'operationsadvanced', 'validate' => true],
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/packages',
        'class'       => PackageController::class,
        'function'    => 'getPackages',
        'description' => 'get all packages',
        'scope'       => 'read',
        'options'     => ['adminOnly' => true, 'aclAction' => 'operationsadvanced', 'validate' => true]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/packages/templates[/{repository}]',
        'class'       => PackageController::class,
        'function'    => 'getTemplates',
        'description' => 'lists the output, email and text message templates and the stylesheets of a repository, compared with this system by the md5 hash of their content. Templates for a module this system does not have are left out. Returns an array of {"type": "outputtemplates"|"emailtemplates"|"textmessagetemplates"|"stylesheets", "id", "name", "module", "templateType", "language", "status": "new"|"identical"|"changed"|"unavailable", "localName"}. Fails with the error code templatesNotProvided when the repository does not offer templates.',
        'scope'       => 'read',
        'dictionaries' => ['outputtemplates', 'email_templates', 'textmessage_templates', 'sysuihtmlstylesheets', 'sysuihtmlformats'],
        'options'     => ['adminOnly' => true, 'aclAction' => 'operationsadvanced', 'validate' => true],
        'parameters'  => [
            'repository' => [
                'in' => 'path',
                'description' => 'the id of the repository, the default repository when left out',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false,
                'example' => 'b5feb33a-8ae4-11eb-b159-00fffe0c4f07'
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/configuration/packages/templates[/{repository}]',
        'class'       => PackageController::class,
        'function'    => 'loadTemplates',
        'description' => 'loads the selected templates and stylesheets from a repository, an entry existing with the same id is overwritten. Stylesheets used by the templates are loaded along when they are missing on this system. Returns {"templates", "stylesheets"} with the number of loaded entries.',
        'scope'       => 'edit',
        'dictionaries' => ['outputtemplates', 'email_templates', 'textmessage_templates', 'sysuihtmlstylesheets', 'sysuihtmlformats'],
        'options'     => ['adminOnly' => true, 'aclAction' => 'operationsadvanced', 'validate' => true],
        'parameters'  => [
            'repository' => [
                'in' => 'path',
                'description' => 'the id of the repository, the default repository when left out',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false,
                'example' => 'b5feb33a-8ae4-11eb-b159-00fffe0c4f07'
            ],
            'templates' => [
                'in' => 'body',
                'description' => 'the entries to load, an array of {"type", "id"} with the values of the list',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => true,
                'example' => [['type' => 'emailtemplates', 'id' => '21408485-7376-4acf-80fc-7018865e4dfe']]
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/packages/{repository}',
        'class'       => PackageController::class,
        'function'    => 'getPackages',
        'description' => 'get all packages for selected repository',
        'scope'       => 'read',
        'options'     => ['adminOnly' => true, 'aclAction' => 'operationsadvanced', 'validate' => true],
        'parameters'  => [
            'repository' => [
                'in' => 'path',
                'description' => 'the repository id to retrieve the package from',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false,
                'example' => 'b5feb33a-8ae4-11eb-b159-00fffe0c4f07'
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/packages/package/{package}[/{repository}]',
        'class'       => PackageController::class,
        'function'    => 'loadPackage',
        'description' => 'load a specific package from a specific repository',
        'scope'       => 'edit',
        'options'     => ['adminOnly' => true, 'aclAction' => 'operationsadvanced', 'validate' => true],
        'parameters'  => [
            'package' => [
                'in' => 'path',
                'description' => 'name of the package to retrieve ',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'opportunitymanagement'
            ],
            'repository' => [
                'in' => 'path',
                'description' => 'the repository id to retrieve the package from',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false,
                'example' => 'b5feb33a-8ae4-11eb-b159-00fffe0c4f07'
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/package/system',
        'class'       => PackageController::class,
        'function'    => 'reloadSystemPackage',
        'description' => 'reload system package file',
        'scope'       => 'edit',
        'options'     => ['adminOnly' => true, 'aclAction' => 'operationsadvanced']
    ],
    [
        'method'      => 'delete',
        'route'       => '/configuration/packages/package/{package}',
        'class'       => PackageController::class,
        'function'    => 'deletePackage',
        'description' => 'unload a specific package',
        'scope'       => 'delete',
        'options'     => ['adminOnly' => true, 'aclAction' => 'operationsadvanced', 'validate' => true],
        'parameters'  => [
            'package' => [
                'in' => 'path',
                'description' => 'the package name to remove from current configuration ',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'opportunitymanagement'
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/packages/language/{language}[/{repository}]',
        'class'       => PackageController::class,
        'function'    => 'loadLanguage',
        'description' => 'load a specific language into current configuration from a specific repository',
        'scope'       => 'edit',
        'options'     => ['adminOnly' => true, 'aclAction' => 'operationsadvanced', 'validate' => true],
        'parameters'  => [
            'language' => [
                'in' => 'path',
                'description' => 'the language name to add to current configuration ',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'de_DE'
            ],
            'repository' => [
                'in' => 'path',
                'description' => 'the repository id to get the package from',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false,
                'example' => 'b5feb33a-8ae4-11eb-b159-00fffe0c4f07'
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/configuration/packages/language/{language}',
        'class'       => PackageController::class,
        'function'    => 'deleteLanguage',
        'description' => 'remove a specific language and its translations from current configuration',
        'scope'       => 'delete',
        'options'     => ['adminOnly' => true, 'aclAction' => 'operationsadvanced', 'validate' => true],
        'parameters'  => [
            'language' => [
                'in' => 'path',
                'description' => 'the language name to remove from current configuration ',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'de_DE'
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/packages/repositories/metadata',
        'class'       => PackageController::class,
        'function'    => 'loadRepositoriesMetadata',
        'description' => 'load packages and version from all repositories for the system',
        'scope'       => 'read',
        'options'     => ['adminOnly' => true, 'aclAction' => 'operationsadvanced', 'validate' => true],
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('adminpackages', '1.0', [
    'system_package_visible' => SpiceConfig::getInstance()->get('systemvardefs.system_package_visible') == 1,
    'export_system_package_enabled' => SpiceConfig::getInstance()->get('systemvardefs.create_system_file_enabled') == 1
], $routes);

