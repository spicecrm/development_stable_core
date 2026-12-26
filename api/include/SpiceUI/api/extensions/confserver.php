<?php

/*********************************************************************************
* This file is part of SpiceCRM. SpiceCRM is an enhancement of SugarCRM Community Edition
* and is developed by SpiceCRM Flexco. All rights are (c) 2016 by SpiceCRM Flexco.
* You can contact us at info@spicecrm.io
* 
* SpiceCRM is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version
* 
* The interactive user interfaces in modified source and object code versions
* of this program must display Appropriate Legal Notices, as required under
* Section 5 of the GNU Affero General Public License version 3.
* 
* In accordance with Section 7(b) of the GNU Affero General Public License version 3,
* these Appropriate Legal Notices must retain the display of the "Powered by
* SugarCRM" logo. If the display of the logo is not reasonably feasible for
* technical reasons, the Appropriate Legal Notices must display the words
* "Powered by SugarCRM".
* 
* SpiceCRM is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
* GNU General Public License for more details.
* You should have received a copy of the GNU General Public License
* along with this program.  If not, see <http://www.gnu.org/licenses/>.
********************************************************************************/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceUI\api\controllers\ConfServerController;
use SpiceCRM\includes\SpiceUI\SpiceUITemplateCatalog;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * restrict routes to authenticated users and only if the system acts as repository
 * also enable general unautohrized access if system is public repository
 */
if((SpiceConfig::getInstance()->config['configrepository']['public'] !== true) || SpiceConfig::getInstance()->config['configrepository']['enabled'] !== true) return;


$routes = [
    [
        'method'      => 'get',
        'route'       => '/config',
        'class'       => ConfServerController::class,
        'function'    => 'getAvailable',
        'description' => '',
        'options'     => ['noAuth' => true, 'adminOnly' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/config/repositoryitems',
        'class'       => ConfServerController::class,
        'function'    => 'getRepositoryItems',
        'description' => '',
        'options'     => ['noAuth' => true, 'adminOnly' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/config/repositorymodules',
        'class'       => ConfServerController::class,
        'function'    => 'getRepositoryModules',
        'description' => '',
        'options'     => ['noAuth' => true, 'adminOnly' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/config/{packages}/{version}',
        'class'       => ConfServerController::class,
        'function'    => 'getConfig',
        'description' => '',
        'options'     => ['noAuth' => true, 'adminOnly' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/config/language/{language}/{package}/{version}',
        'class'       => ConfServerController::class,
        'function'    => 'getLanguageLabels',
        'description' => '',
        'options'     => ['noAuth' => true, 'adminOnly' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/config/language/{language}',
        'class'       => ConfServerController::class,
        'function'    => 'getLanguageLabels',
        'description' => '',
        'options'     => ['noAuth' => true, 'adminOnly' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/config/packages/validate',
        'class'       => ConfServerController::class,
        'function'    => 'validatePackages',
        'description' => 'validate all packages',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/config/templates',
        'class'       => ConfServerController::class,
        'function'    => 'getTemplates',
        'description' => 'lists the active output, email and text message templates and the stylesheets of this package provider without their content. Returns an object with one array per type (outputtemplates, emailtemplates, textmessagetemplates, stylesheets), each entry {"id", "name", "module", "templateType", "language", "stylesheetId", "hash", "isEmpty"}; hash is the md5 hash of the content, isEmpty is true when there is no content.',
        'options'     => ['noAuth' => true, 'adminOnly' => false, 'validate' => true],
    ],
    [
        'method'      => 'get',
        'route'       => '/config/templates/{type}/{ids}',
        'class'       => ConfServerController::class,
        'function'    => 'getTemplateRecords',
        'description' => 'returns the complete active templates or stylesheets with the given ids as an array of rows, a stylesheet with its editor formats in "formats". Ids that are not found are left out.',
        'options'     => ['noAuth' => true, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'type' => [
                'in'          => 'path',
                'description' => 'the type of the entries',
                'type'        => ValidationMiddleware::TYPE_ENUM,
                'options'     => array_keys(SpiceUITemplateCatalog::TYPES),
                'required'    => true,
                'example'     => 'emailtemplates'
            ],
            'ids' => [
                'in'          => 'path',
                'description' => 'the ids of the entries, separated by commas',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'required'    => true,
                'example'     => '21408485-7376-4acf-80fc-7018865e4dfe,c9a9b36d-d0c3-4bb8-bca6-5db74780a548'
            ]
        ]
    ]
];

/**
 * register the Extension
 */
$RESTManager->registerExtension('configrepository', '1.0', [], $routes);
