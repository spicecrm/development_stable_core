<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceFTSManager;

use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * the activity configuration of the modules: date fields, the four view filters and the parent and employee paths,
 * kept in a global (sys) and a custom (syscustom) layer, the custom configuration of a module overriding the global one
 */
class SpiceFTSActivityConfig
{
    /**
     * the SpiceCache key holding the merged configurations of all modules
     */
    const CACHE_KEY = 'ftsActivityConfigs';

    /**
     * path type of a path that resolves to a record the activity belongs to
     */
    const PATHTYPE_PARENT = 'parent';

    /**
     * path type of a path that resolves to a user working on the activity
     */
    const PATHTYPE_EMPLOYEE = 'employee';

    /**
     * the roles an employee path can carry
     */
    const EMPLOYEE_ROLES = ['owner', 'participant'];

    /**
     * the columns holding the module filter of a view
     */
    const FILTER_FIELDS = ['activities_filter_id', 'history_filter_id', 'assistant_filter_id', 'calendar_filter_id'];

    /**
     * the configuration and path tables per scope, g = global, c = custom
     */
    const TABLES = [
        'g' => ['config' => 'sysactivityconfig', 'paths' => 'sysactivityconfigpaths'],
        'c' => ['config' => 'syscustomactivityconfig', 'paths' => 'syscustomactivityconfigpaths'],
    ];

    /**
     * the merged configurations of all modules for this request, keyed by module
     * @var array<string, array>|null
     */
    private static ?array $configs = null;

    /**
     * returns the configurations of all modules, keyed by module
     * @return array<string, array>
     * @throws \Exception when the configuration tables cannot be read
     */
    public static function getConfigs(): array
    {
        if (self::$configs === null) {
            $cached = SpiceCache::get(self::CACHE_KEY);
            self::$configs = is_array($cached) ? $cached : self::buildCache();
        }

        return self::$configs;
    }

    /**
     * returns the configuration of a module, null when the module has none
     * @param string $module
     * @return array|null
     * @throws \Exception when the configuration tables cannot be read
     */
    public static function getConfig(string $module): ?array
    {
        return self::getConfigs()[$module] ?? null;
    }

    /**
     * clears the cached configurations
     * @return void
     */
    public static function clearCache(): void
    {
        self::$configs = null;
        SpiceCache::clear(self::CACHE_KEY);
    }

    /**
     * reads the configurations of both layers and writes them to the cache, a custom configuration replacing the global one of the same module
     * @return array<string, array>
     * @throws \Exception when the configuration tables cannot be read
     */
    private static function buildCache(): array
    {
        $configs = [];

        foreach (self::TABLES as $scope => $tables) {
            foreach (self::readConfigRows($tables['config']) as $row) {
                $configs[$row['module']] = self::buildConfig($row, $scope, self::readPathRows($tables['paths'], $row['id']));
            }
        }

        SpiceCache::set(self::CACHE_KEY, $configs);

        return $configs;
    }

    /**
     * reads all configuration rows of one table
     * @param string $table
     * @return array[]
     * @throws \Exception when the table cannot be read
     */
    private static function readConfigRows(string $table): array
    {
        $db = DBManagerFactory::getInstance();
        $rows = [];

        $result = $db->query("SELECT * FROM $table");
        while ($row = $db->fetchByAssoc($result)) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * reads the path rows of one configuration, ordered by sequence
     * @param string $table
     * @param string $configId
     * @return array[]
     * @throws \Exception when the table cannot be read
     */
    private static function readPathRows(string $table, string $configId): array
    {
        $db = DBManagerFactory::getInstance();
        $configId = $db->quote($configId);
        $rows = [];

        $result = $db->query("SELECT * FROM $table WHERE activityconfig_id = '$configId' ORDER BY sequence");
        while ($row = $db->fetchByAssoc($result)) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * builds the configuration of a module from its row and its path rows
     * @param array $row
     * @param string $scope
     * @param array[] $pathRows
     * @return array{id: string, module: string, scope: string, date_end: string, date_start: string, activities_filter_id: string, history_filter_id: string, assistant_filter_id: string, calendar_filter_id: string, package: string, version: string, parents: array[], employees: array[]}
     */
    private static function buildConfig(array $row, string $scope, array $pathRows): array
    {
        $config = [
            'id' => $row['id'],
            'module' => $row['module'],
            'scope' => $scope,
            'date_end' => $row['date_end'] ?? '',
            'date_start' => $row['date_start'] ?? '',
            'package' => $row['package'] ?? '',
            'version' => $row['version'] ?? '',
            'parents' => [],
            'employees' => [],
        ];

        foreach (self::FILTER_FIELDS as $filterField) {
            $config[$filterField] = $row[$filterField] ?? '';
        }

        foreach ($pathRows as $pathRow) {
            $path = ['id' => $pathRow['id'], 'path' => $pathRow['path'], 'fieldname' => $pathRow['fieldname'] ?? '', 'name' => $pathRow['name'] ?? ''];

            if ($pathRow['pathtype'] == self::PATHTYPE_EMPLOYEE) {
                $config['employees'][] = array_merge($path, ['role' => $pathRow['role'] ?? '']);
            } else {
                $config['parents'][] = $path;
            }
        }

        return $config;
    }

    /**
     * saves the configuration of a module in the given layer and returns it as stored; changes are recorded in the active change request
     * @param string $module
     * @param array{scope: string, date_end?: string, date_start?: string, activities_filter_id?: string, history_filter_id?: string, assistant_filter_id?: string, calendar_filter_id?: string, package?: string, version?: string, parents?: array[], employees?: array[]} $data
     * @return array
     * @throws BadRequestException when the module, a filter or a path is not valid
     * @throws \Exception when the configuration cannot be written
     */
    public static function saveConfig(string $module, array $data): array
    {
        $scope = $data['scope'] == 'g' ? 'g' : 'c';
        $tables = self::TABLES[$scope];

        self::validateConfig($module, $data);

        $existing = self::readConfigRow($tables['config'], $module);
        $configId = $existing['id'] ?? SpiceUtils::createGuid();

        $record = [
            'id' => $configId,
            'module' => $module,
            'date_end' => $data['date_end'] ?? '',
            'date_start' => $data['date_start'] ?? '',
            'package' => ($data['package'] ?? '') ?: ($existing['package'] ?? ''),
            'version' => ($data['version'] ?? '') ?: ($existing['version'] ?? ''),
        ];

        foreach (self::FILTER_FIELDS as $filterField) {
            $record[$filterField] = $data[$filterField] ?? '';
        }

        SystemDeploymentCR::writeDBEntry($tables['config'], $configId, $record, $module, $existing ? SystemDeploymentCR::ACTION_UPDATE : SystemDeploymentCR::ACTION_INSERT);

        self::writePaths($tables['paths'], $configId, $module, $record, self::collectPathRecords($data));

        self::clearCache();
        self::requeueModule($module);

        return self::getConfig($module);
    }

    /**
     * deletes the configuration of a module in the given layer together with its paths; a global configuration of the module applies again afterwards
     * @param string $module
     * @param string $scope g for the global, c for the custom layer
     * @return void
     * @throws NotFoundException when the module has no configuration in that layer
     * @throws \Exception when the configuration cannot be deleted
     */
    public static function deleteConfig(string $module, string $scope): void
    {
        $tables = self::TABLES[$scope == 'g' ? 'g' : 'c'];

        $existing = self::readConfigRow($tables['config'], $module);
        if (!$existing) {
            throw new NotFoundException("No activity configuration for $module in this layer.");
        }

        foreach (self::readPathRows($tables['paths'], $existing['id']) as $pathRow) {
            SystemDeploymentCR::deleteDBEntry($tables['paths'], $pathRow['id'], $module);
        }
        SystemDeploymentCR::deleteDBEntry($tables['config'], $existing['id'], $module);

        self::clearCache();
        self::requeueModule($module);
    }

    /**
     * adds the _activity mapping to the existing index of an indexed module and queues all its records for the next indexing run, so they are indexed with the changed configuration
     * @param string $module
     * @return void
     * @throws \Exception when elastic cannot be reached
     */
    private static function requeueModule(string $module): void
    {
        if (empty(SpiceFTSUtils::getBeanIndexProperties($module))) return;

        (new ElasticHandler())->addMappingProperties($module, SpiceFTSActivityBuilder::getMappingProperties($module));
        SpiceFTSHandler::getInstance()->resetIndexModule($module);
    }

    /**
     * reads the configuration row of a module from one table, null when there is none
     * @param string $table
     * @param string $module
     * @return array|null
     * @throws \Exception when the table cannot be read
     */
    private static function readConfigRow(string $table, string $module): ?array
    {
        $db = DBManagerFactory::getInstance();
        $module = $db->quote($module);

        return $db->fetchOne("SELECT * FROM $table WHERE module = '$module'") ?: null;
    }

    /**
     * checks the module, the filters and the paths of a configuration
     * @param string $module
     * @param array $data
     * @return void
     * @throws BadRequestException when something is not valid
     * @throws \Exception when the module filters cannot be read
     */
    private static function validateConfig(string $module, array $data): void
    {
        if (!SpiceModules::getInstance()->moduleExists($module)) {
            throw new BadRequestException("The module $module does not exist.");
        }

        foreach (self::FILTER_FIELDS as $filterField) {
            if (!empty($data[$filterField]) && !self::isModuleFilter($module, $data[$filterField])) {
                throw new BadRequestException("The filter in $filterField is not a module filter of $module.");
            }
        }

        foreach ($data['parents'] ?? [] as $path) {
            self::validatePath($module, $path);
        }

        foreach ($data['employees'] ?? [] as $path) {
            self::validatePath($module, $path);
            if (!in_array($path['role'] ?? '', self::EMPLOYEE_ROLES)) {
                throw new BadRequestException('An employee path needs the role owner or participant.');
            }
        }
    }

    /**
     * checks that a path starts at the module and ends in a field
     * @param string $module
     * @param mixed $path
     * @return void
     * @throws BadRequestException when the path is not valid
     */
    private static function validatePath(string $module, $path): void
    {
        $pathString = is_array($path) ? ($path['path'] ?? '') : '';

        if (!str_starts_with($pathString, "root:$module::") || !preg_match('/::field:[^:]+$/', $pathString)) {
            throw new BadRequestException("The path $pathString does not start at $module or does not end in a field.");
        }
    }

    /**
     * returns whether a module filter exists for the module, global or custom
     * @param string $module
     * @param string $filterId
     * @return bool
     * @throws \Exception when the module filters cannot be read
     */
    private static function isModuleFilter(string $module, string $filterId): bool
    {
        $db = DBManagerFactory::getInstance();
        $module = $db->quote($module);
        $filterId = $db->quote($filterId);

        return (bool) $db->getOne("SELECT id FROM sysmodulefilters WHERE id = '$filterId' AND module = '$module' UNION SELECT id FROM syscustommodulefilters WHERE id = '$filterId' AND module = '$module'");
    }

    /**
     * turns the parents and employees of a configuration into path records in their order
     * @param array $data
     * @return array[]
     */
    private static function collectPathRecords(array $data): array
    {
        $records = [];

        foreach ([self::PATHTYPE_PARENT => $data['parents'] ?? [], self::PATHTYPE_EMPLOYEE => $data['employees'] ?? []] as $pathType => $paths) {
            foreach (array_values($paths) as $sequence => $path) {
                $records[] = [
                    'id' => self::isGuid($path['id'] ?? '') ? $path['id'] : SpiceUtils::createGuid(),
                    'pathtype' => $pathType,
                    'path' => $path['path'],
                    'fieldname' => $path['fieldname'] ?? '',
                    'name' => $path['name'] ?? '',
                    'role' => $pathType == self::PATHTYPE_EMPLOYEE ? $path['role'] : '',
                    'sequence' => $sequence,
                ];
            }
        }

        return $records;
    }

    /**
     * returns whether a value is a 36 character guid, so a path id from the client can be kept
     * @param mixed $value
     * @return bool
     */
    private static function isGuid($value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    /**
     * replaces the paths of a configuration: updates the kept ones, inserts the new ones and deletes the removed ones
     * @param string $table
     * @param string $configId
     * @param string $module
     * @param array $configRecord the configuration record, its package and version are carried to the paths
     * @param array[] $pathRecords
     * @return void
     * @throws \Exception when a path cannot be written
     */
    private static function writePaths(string $table, string $configId, string $module, array $configRecord, array $pathRecords): void
    {
        $existingIds = array_column(self::readPathRows($table, $configId), 'id');

        foreach ($pathRecords as $pathRecord) {
            $pathRecord = array_merge($pathRecord, ['activityconfig_id' => $configId, 'package' => $configRecord['package'], 'version' => $configRecord['version']]);
            $action = in_array($pathRecord['id'], $existingIds) ? SystemDeploymentCR::ACTION_UPDATE : SystemDeploymentCR::ACTION_INSERT;
            SystemDeploymentCR::writeDBEntry($table, $pathRecord['id'], $pathRecord, $module, $action);
        }

        foreach (array_diff($existingIds, array_column($pathRecords, 'id')) as $removedId) {
            SystemDeploymentCR::deleteDBEntry($table, $removedId, $module);
        }
    }
}
