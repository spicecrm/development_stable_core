<?php
namespace SpiceCRM\modules\Administration\api\controllers;

use SpiceCRM\modules\Administration\AdministrationAccess;
use SpiceCRM\modules\Administration\ConfiguratorJsonSchemaHandler;
use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryItems;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SpiceUI\SpiceUIConfLoader;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SecurityUtils;
use stdClass;

class ConfiguratorController{

    /**
     * loads the ACL action and component config of an admin component, standard or custom
     * @param string $adminComponentId
     * @return array{aclaction: string, componentconfig: string}
     * @throws NotFoundException when no admin component exists with the given id
     */
    private function getAdminComponent(string $adminComponentId): array
    {
        $db = DBManagerFactory::getInstance();
        $quotedId = $db->quote($adminComponentId);
        $component = $db->fetchOne("SELECT aclaction, componentconfig FROM sysuiadmincomponents WHERE id='{$quotedId}' UNION ALL SELECT aclaction, componentconfig FROM sysuicustomadmincomponents WHERE id='{$quotedId}'");

        if (!$component) {
            throw new NotFoundException('no item found with the given ID');
        }

        return $component;
    }

    /**
     * checks if an config exists if not create an stdclass
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     * @return mixed
     * @throws NotFoundException when the admin component does not exist
     * @throws Exception
     */

    public function checkForConfig( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $forbiddenCategories = ['dbconfig', 'dbconfigoption', 'host_name', 'ldap', 'tenant'];

        // get the item
        $item = $this->getAdminComponent((string) $args['admincomponentid']);

        if (!AdministrationAccess::hasACLAccess($req, $item['aclaction'])) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        // decode the componentConfig
        $componentconfig = json_decode(html_entity_decode($item['componentconfig']), true);

        // check for forbidden categories
        if (array_search($componentconfig['category'], $forbiddenCategories)) throw ( new ForbiddenException('Category not allowed.'));

        $configData = SpiceConfig::getInstance()->config[$componentconfig['category']];

        $retArray = [];
        foreach ($componentconfig['items'] as $configItem) {
            if(isset($configData[$configItem['name']])) {
                # a sensitive item is only masked, an encrypted one is stored encrypted and masked as well
                if (!empty($configItem['is_sensitive']) || !empty($configItem['encrypted'])) {
                    $retArray[$configItem['name']] = SecurityUtils::maskSensitiveValue($configData[$configItem['name']]);
                } else {
                    $retArray[$configItem['name']] = $configData[$configItem['name']];
                }
            }
        }

        /*
        $entries = $db->query("SELECT * FROM config WHERE category = '{$args['category']}'");
        while ($entry = $db->fetchByAssoc($entries)) {
            $retArray[$entry['name']] = $entry['value'];
        }
        */
        return $res->withJson(empty($retArray) ? (object)[] : $retArray);
    }

    /**
     * writes not forbidden categories to the database
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws NotFoundException when the admin component does not exist
     * @throws Exception
     */

    public function writeConfToDb( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $forbiddenCategories = ['dbconfig', 'dbconfigoption', 'host_name', 'ldap'];

        // get the item
        $item = $this->getAdminComponent((string) $args['admincomponentid']);

        if (!AdministrationAccess::hasACLAccess($req, $item['aclaction'])) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        // decode the componentConfig
        $componentconfig = json_decode(html_entity_decode($item['componentconfig']), true);


        // check for forbidden categories
        if (array_search($componentconfig['category'], $forbiddenCategories)) throw ( new ForbiddenException('Category not allowed.'));

        $postBody = $req->getParsedBody()['config'];

        foreach ($componentconfig['items'] as $item) {
            if(isset($postBody[$item['name']])){
                $name = $item['name'];
                $value = $postBody[$item['name']];
                // write sugar config
                SpiceConfig::getInstance()->config[$componentconfig['category']][$name] = $value;

                # an encrypted item is stored encrypted, SpiceConfig decrypts it when it reads the config table
                if (!empty($item['encrypted']) && $value !== '' && $value !== null) {
                    $value = SpiceConfig::encryptValue((string) $value);
                }

                // write to database
                $entry = $db->fetchByAssoc($db->query("SELECT * FROM config WHERE category='{$db->quote($componentconfig['category'])}' AND name='{$db->quote($name)}'"));
                if ($entry) {
                    $db->query("UPDATE config SET value='{$db->quote($value)}' WHERE category='{$db->quote($componentconfig['category'])}' AND name='{$db->quote($name)}'");
                } else {
                    $db->query("INSERT INTO config (category, name, value) VALUES('{$db->quote($componentconfig['category'])}', '{$db->quote($name)}', '{$db->quote($value)}')");
                }
            }
        }

        // clear the config cache and reload from DB
        SpiceCache::deleteByKey('dbconfig');
        SpiceConfig::getInstance()->reloadConfig(true);

        return $res->withJson($postBody);

    }

    public function checkForConfigByCategory( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $forbiddenCategories = ['dbconfig', 'dbconfigoption', 'host_name', 'ldap', 'tenant'];

        if (!AdministrationAccess::isAdministrator($req)) {
            throw ( new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        // check for forbidden categories
        if (array_search($args['category'], $forbiddenCategories)) throw ( new ForbiddenException('Category not allowed.'));

        $retArray = SpiceConfig::getInstance()->config[$args['category']] ?: new stdClass();

        return $res->withJson($retArray);
    }

    /**
     * writes not forbidden categories to the database
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function writeConfToDbByCategory( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $forbiddenCategories = ['dbconfig', 'dbconfigoption', 'host_name', 'ldap'];

        # header("Access-Control-Allow-Origin: *");
        if (!AdministrationAccess::isAdministrator($req)) {
            throw ( new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        // check for forbidden categories
        if (array_search($args['category'], $forbiddenCategories)) throw ( new ForbiddenException('Category not allowed.'));

        $postBody = $req->getParsedBody()['config'];

        foreach($postBody as $name => $value){
            // write sugar config
            SpiceConfig::getInstance()->config[$args['category']][$name] = $value;

            // write to database
            $entry = $db->fetchByAssoc($db->query("SELECT * FROM config WHERE category='{$db->quote($args['category'])}' AND name='{$db->quote($name)}'"));
            if($entry){
                $db->query("UPDATE config SET value='{$db->quote($value)}' WHERE category='{$db->quote($args['category'])}' AND name='{$db->quote($name)}'");
            } else {
                $db->query("INSERT INTO config (category, name, value) VALUES('{$db->quote($args['category'])}', '{$db->quote($name)}', '{$db->quote($value)}')");
            }
        }

        // clear the config cache and reload from DB
        SpiceCache::deleteByKey('dbconfig');
        SpiceConfig::getInstance()->reloadConfig(true);

        return $res->withJson($postBody);

    }

    /**
     * converts the arguments to an html decoded value
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function readConfig( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        if (!AdministrationAccess::isAdministrator($req)) {
            throw ( new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $retArray = [];

        // check that we have a dictionary entry
        $dictionaryDefinition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($args['table']);
        if(!$dictionaryDefinition){
            throw new NotFoundException('not a known table');
        }

        // check that it is a config table
        if($dictionaryDefinition['sysdictionary_contenttype'] != 'custom_config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'local_config'){
            throw new BadRequestException('not a config table');
        }

        // check that we have admin access (general admin or via the dictionary acl
        if (!AdministrationAccess::isAdministrator($req)) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }


        $entries = $db->query("SELECT * FROM {$args['table']}" . $this->buildEntriesFilter($args['table'], (string)($req->getQueryParams()['filter'] ?? '')));

        $sensitiveFields = array_column(
            array_filter(
                SpiceDictionaryItems::getInstance()->getItemsForDictionary($dictionaryDefinition['id']),
                fn($item) => $item['is_sensitive'] == 1
            ),
            'name'
        );

        $jsonColumnSchemas = ConfiguratorJsonSchemaHandler::getColumnSchemas($args['table']);

        while ($entry = $db->fetchByAssoc($entries)) {
            $entry = SpiceDictionary::getInstance()->decryptSensitiveFields($args['table'], $entry);
            $retArrayEntry = [];
            foreach ($entry as $key => $value) {
                if (!empty($value) && in_array($key, $sensitiveFields)) {
                    $retArrayEntry[$key] = SecurityUtils::maskSensitiveValue($value);
                } else {
                    $retArrayEntry[$key] = html_entity_decode($value ?? '');
                }
            }

            $retArray[] = ConfiguratorJsonSchemaHandler::maskRow($retArrayEntry, $jsonColumnSchemas);
        }

        return $res->withJson($retArray);

    }

    /**
     * builds the WHERE clause of an entries filter: a JSON object of column => value pairs combined with AND, only columns of the table's dictionary are used and values are escaped
     * @param string $table
     * @param string $filter
     * @return string
     */
    private function buildEntriesFilter(string $table, string $filter): string
    {
        $conditions = json_decode(html_entity_decode($filter), true);
        if (!is_array($conditions) || empty($conditions)) return '';

        $db = DBManagerFactory::getInstance();
        $columns = array_keys(SpiceDictionary::getInstance()->getDefsByTableName($table)['fields'] ?? []);
        $where = [];

        foreach ($conditions as $column => $value) {
            if (!in_array($column, $columns, true) || is_array($value)) continue;
            $where[] = $value === null ? "$column IS NULL" : "$column = '" . $db->quote((string)$value) . "'";
        }

        return empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);
    }

    /**
     * converts the arguments to an html decoded value
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws NotFoundException when the admin component or its dictionary does not exist
     * @throws Exception
     */
    public function readConfigById( Request $req, Response $res, $args ): Response {

        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        // get the adminAction
        $action = $this->getAdminComponent((string) $args['actionid']);
        $config = json_decode(html_entity_decode($action['componentconfig']), true);


        $retArray = [];

        // check that we have a dictionary entry
        $dictionaryDefinition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByName($config['dictionary']);
        if(!$dictionaryDefinition){
            throw new NotFoundException('not a known table');
        }

        // check that it is a config table
        if($dictionaryDefinition['sysdictionary_contenttype'] != 'custom_config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'local_config'){
            throw new BadRequestException('not a config table');
        }

        // check that we have admin access (general admin or via the dictionary acl
        if (!AdministrationAccess::hasACLAccess($req, $action['aclaction'])) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $entries = $db->query("SELECT * FROM {$dictionaryDefinition['tablename']}");

        $sensitiveFields = array_column(
            array_filter(
                SpiceDictionaryItems::getInstance()->getItemsForDictionary($dictionaryDefinition['id']),
                fn($item) => $item['is_sensitive'] == 1
            ),
            'name'
        );

        $jsonColumnSchemas = ConfiguratorJsonSchemaHandler::getColumnSchemas($dictionaryDefinition['tablename']);

        while ($entry = $db->fetchByAssoc($entries)) {
            $retArrayEntry = [];
            $entry = SpiceDictionary::getInstance()->decryptSensitiveFields($dictionaryDefinition['tablename'], $entry);
            foreach ($entry as $key => $value) {
                if (!empty($value) && in_array($key, $sensitiveFields)) {
                    $retArrayEntry[$key] = SecurityUtils::maskSensitiveValue($value);
                } else {
                    $retArrayEntry[$key] = html_entity_decode($value ?? '');
                }
            }

            $retArray[] = ConfiguratorJsonSchemaHandler::maskRow($retArrayEntry, $jsonColumnSchemas);
        }

        // process foregin entries
        $foreignkeys = [];
        foreach ($config['fields'] as $field){
            if(isset($field['foreign'])){
                // in case of dictionary
                if($field['foreign']['dictionary']){
                    $selectFields = $field['foreign']['value'] . ' value';
                    if($field['foreign']['display']) $selectFields .= ', ' . $field['foreign']['display'] . ' display';
                    $foreignkeys[$field['name']] = $db->fetchAll(" SELECT {$selectFields} FROM {$field['foreign']['dictionary']}") ?: [];
                }

                //in case of module
                if($field['foreign']['module']){
                    $seed = BeanFactory::getBean($field['foreign']['module']);
                    $items = $seed->get_full_list();
                    foreach ($items as $item){
                        $foreignkeys[$field['name']][] = ['value' => $item->id, 'display' => $item->get_summary_text()];
                    }
                }
            }
        }

        return $res->withJson(['entries' => $retArray, 'foreignkeys' => $foreignkeys]);

    }

    /**
     * checks the metadata and handles them
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function deleteConfig(Request $req, Response $res, $args): Response
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        // check that we have a dictionary entry
        $dictionaryDefinition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($args['table']);
        if(!$dictionaryDefinition){
            throw new NotFoundException('not a known table');
        }

        // check that it is a config table
        if($dictionaryDefinition['sysdictionary_contenttype'] != 'custom_config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'local_config'){
            throw new BadRequestException('not a config table');
        }

        // check that we have admin access (general admin or via the dictionary acl
        if (!AdministrationAccess::isAdministrator($req)) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        SystemDeploymentCR::deleteDBEntry($args['table'], $args['id'], $args['table']);

        SpiceCache::instance()->resetFull();

        return $res->withJson(['status' => 'success']);
    }

    /**
     * writes config to database
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function writeConfig( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        // check that we have a dictionary entry
        $dictionaryDefinition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($args['table']);
        if(!$dictionaryDefinition){
            throw new NotFoundException('not a known table');
        }

        // check that it is a config table
        if($dictionaryDefinition['sysdictionary_contenttype'] != 'custom_config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'local_config'){
            throw new BadRequestException('not a config table');
        }

        // check that we have admin access (general admin or via the dictionary acl
        if (!AdministrationAccess::isAdministrator($req)) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $postBody = $req->getParsedBody();

        // no error handling, fire and forget :)
        if (count($postBody['config']) > 0) {
            // make sure array is only 1 level
            foreach($postBody['config'] as $key => $val){
                if(is_array($val)){
                    $postBody['config'][$key] = json_encode($val);
                }
            }
            // make sure id field is there
            if(!isset($postBody['config']['id'])){
                $postBody['config']['id'] = $args['id'];
            }

            $postBody['config'] = ConfiguratorJsonSchemaHandler::restoreMaskedValues($args['table'], $args['id'], $postBody['config']);

            SystemDeploymentCR::writeDBEntry($args['table'], $args['id'], $postBody['config'], $args['table']);

            SpiceCache::instance()->resetFull();

        }

        return $res->withJson(['status' => 'success']);
    }

    /**
     * writes several rows of one config table
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the table is unknown
     * @throws BadRequestException when the table is no config table
     * @throws ForbiddenException when the user has no administration privileges
     * @throws Exception
     */
    public function writeConfigList(Request $req, Response $res, array $args): Response
    {
        $this->checkConfigTableAccess($req, $args['table']);

        $postBody = $req->getParsedBody();

        foreach ($postBody['config'] as $entry) {

            foreach($entry as $key => $val){
                if(!is_array($val)) continue;
                $entry[$key] = json_encode($val);
            }

            SystemDeploymentCR::writeDBEntry($args['table'], $entry['id'], $entry, $args['table']);
        }

        $this->resetCacheIfRequested($req);

        return $res->withJson(['status' => 'success']);
    }

    /**
     * deletes several rows of one config table
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the table is unknown
     * @throws BadRequestException when the table is no config table or the ids are no array
     * @throws ForbiddenException when the user has no administration privileges
     * @throws Exception
     */
    public function deleteConfigList(Request $req, Response $res, array $args): Response
    {
        $this->checkConfigTableAccess($req, $args['table']);

        $ids = json_decode((string)($req->getQueryParams()['ids'] ?? ''), true);
        if (!is_array($ids)) {
            throw new BadRequestException('ids must be a JSON array');
        }

        foreach ($ids as $id) {
            SystemDeploymentCR::deleteDBEntry($args['table'], (string)$id, $args['table']);
        }

        $this->resetCacheIfRequested($req);

        return $res->withJson(['status' => 'success']);
    }

    /**
     * checks that the table is a known config table and that the user may administrate it
     * @param Request $req
     * @param string $table
     * @return void
     * @throws NotFoundException when the table is unknown
     * @throws BadRequestException when the table is no config table
     * @throws ForbiddenException when the user has no administration privileges
     */
    private function checkConfigTableAccess(Request $req, string $table): void
    {
        $dictionaryDefinition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($table);
        if (!$dictionaryDefinition) {
            throw new NotFoundException('not a known table');
        }

        if (!in_array($dictionaryDefinition['sysdictionary_contenttype'], ['custom_config', 'config', 'local_config'])) {
            throw new BadRequestException('not a config table');
        }

        if (!AdministrationAccess::isAdministrator($req)) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }
    }

    /**
     * resets the whole system cache unless the query parameter resetCache is false
     * @param Request $req
     * @return void
     * @throws Exception
     */
    private function resetCacheIfRequested(Request $req): void
    {
        if (filter_var($req->getQueryParams()['resetCache'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
            SpiceCache::instance()->resetFull();
        }
    }

    /**
     * loads clears the default config
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function loadDefaultConfig( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        if (!AdministrationAccess::isAdministrator($req)) {
            throw ( new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $params = $req->getQueryParams();

        $loader = new SpiceUIConfLoader();
        $route = $loader->routebase;
        $packages = explode(",", $params['packages']);
        $versions = (!empty($params['versions']) ? $params['versions'] : "*");
        $endpoint = implode("/", [$route, implode(",", $packages), $versions]);
        $results = $loader->loadDefaultConf($endpoint, ['route' => $route, 'packages' => $packages, 'versions' => $versions]);
        $loader->cleanDefaultConf();
        return $res->withJson($results);
    }

    /**
     * Gets the object repository items as string, comma separated.
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function getObjectRepositoryItems( Request $req, Response $res, $args ): Response {
        $db = DBManagerFactory::getInstance();

        $db->query('SET SESSION group_concat_max_len = 1000000;');
        $sql = 'SELECT CONCAT("\'", group_concat(item ORDER BY item SEPARATOR "\',\'"), "\'") FROM (SELECT component item FROM sysuiobjectrepository UNION SELECT component item FROM sysuicustomobjectrepository UNION SELECT module item FROM sysuimodulerepository UNION SELECT module item FROM sysuicustommodulerepository) x;';

        $dbResult = $db->query( $sql );
        $row = $db->fetchByAssoc( $dbResult );

        return $res->withJson([ 'repostring' => array_pop( $row ) ]);
    }

}
