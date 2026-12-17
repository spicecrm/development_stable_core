<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceFTSManager;

use DateTime;
use DateTimeZone;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SysModuleFilters\SysModuleFilters;
use SpiceCRM\includes\TimeDate;

/**
 * indexes the _activity object of a record of a module with an activity configuration: its dates, the views whose
 * filter it matches, the records it belongs to (parents) and the users working on it (employees)
 */
class SpiceFTSActivityBuilder
{
    /**
     * the object on the document holding the activity data
     */
    const INDEX_OBJECT = '_activity';

    /**
     * the views of the activity configuration, each with the field of the filter a record has to match to be shown there
     */
    const VIEW_FILTERS = [
        'activities' => 'activities_filter_id',
        'history' => 'history_filter_id',
        'assistant' => 'assistant_filter_id',
        'calendar' => 'calendar_filter_id'
    ];

    /**
     * the mapping of an indexed keyword
     */
    const KEYWORD_MAPPING = ['type' => 'keyword', 'index' => true];

    /**
     * the mapping of an indexed date, UTC in ISO format or as stored in the database
     */
    const DATE_MAPPING = ['type' => 'date', 'index' => true, 'format' => 'strict_date_optional_time||yyyy-MM-dd HH:mm:ss||yyyy-MM-dd||epoch_millis'];

    /**
     * the mapping properties the activity configuration adds to the index of the module, none if the module has no configuration
     * @param string $module
     * @return array
     */
    public static function getMappingProperties(string $module): array
    {
        if (!SpiceFTSActivityConfig::getConfig($module)) return [];

        return [
            self::INDEX_OBJECT => [
                'type' => 'object',
                'properties' => [
                    'date_start' => self::DATE_MAPPING,
                    'date_end' => self::DATE_MAPPING,
                    'views' => self::KEYWORD_MAPPING,
                    'parents' => [
                        'type' => 'nested',
                        'properties' => ['module' => self::KEYWORD_MAPPING, 'id' => self::KEYWORD_MAPPING]
                    ],
                    'employees' => [
                        'type' => 'nested',
                        'properties' => ['user_id' => self::KEYWORD_MAPPING, 'role' => self::KEYWORD_MAPPING]
                    ]
                ]
            ]
        ];
    }

    /**
     * the _activity object of the bean and the ids of the records its parents and employees are read from, so a change there reindexes the bean; empty if the module has no configuration
     * @param SpiceBean $bean
     * @return array{fields: array, relatedIds: string[]}
     */
    public static function getIndexFields(SpiceBean $bean): array
    {
        $config = SpiceFTSActivityConfig::getConfig($bean->_module);
        if (!$config) return ['fields' => [], 'relatedIds' => []];

        $relatedIds = [];
        $activity = array_filter([
            'date_start' => self::getDateValue($bean, $config['date_start']),
            'date_end' => self::getDateValue($bean, $config['date_end'])
        ]);
        $activity['views'] = self::getViews($bean, $config);
        $activity['parents'] = self::getParents($bean, $config['parents'], $relatedIds);
        $activity['employees'] = self::getEmployees($bean, $config['employees'], $relatedIds);

        return ['fields' => [self::INDEX_OBJECT => $activity], 'relatedIds' => array_keys($relatedIds)];
    }

    /**
     * the value of a date field of the bean in UTC ISO format, null when the field is not set or empty
     * @param SpiceBean $bean
     * @param string $fieldName
     * @return string|null
     */
    private static function getDateValue(SpiceBean $bean, string $fieldName): ?string
    {
        $value = empty($fieldName) ? '' : (string) $bean->$fieldName;
        if (empty($value) || str_starts_with($value, '0000-00-00')) return null;

        if (($bean->field_defs[$fieldName]['type'] ?? '') == 'date') return substr($value, 0, 10);

        $date = DateTime::createFromFormat(TimeDate::DB_DATETIME_FORMAT, $value, new DateTimeZone('UTC'));
        return $date ? $date->format('Y-m-d\TH:i:s\Z') : null;
    }

    /**
     * the views whose configured filter the bean matches; the scope own of a filter is not applied since it depends on the user searching
     * @param SpiceBean $bean
     * @param array $config
     * @return string[]
     */
    private static function getViews(SpiceBean $bean, array $config): array
    {
        $moduleFilters = new SysModuleFilters();

        $views = [];
        foreach (self::VIEW_FILTERS as $view => $filterField) {
            if (empty($config[$filterField])) continue;
            if ($moduleFilters->checkBeanForFilterIdMatch($config[$filterField], $bean, true)) $views[] = $view;
        }

        return $views;
    }

    /**
     * the records the bean belongs to, each once, resolved from the parent paths
     * @param SpiceBean $bean
     * @param array $paths
     * @param array $relatedIds the ids of the records a value was read from, collected as keys
     * @return array{module: string, id: string}[]
     */
    private static function getParents(SpiceBean $bean, array $paths, array &$relatedIds): array
    {
        $parents = [];
        foreach ($paths as $path) {
            foreach (self::resolvePath($bean, $path['path'], $relatedIds) as $record) {
                $parents[$record['module'] . '::' . $record['id']] = $record;
            }
        }

        return array_values($parents);
    }

    /**
     * the users working on the bean, each once with the role of the first path it was found on, resolved from the employee paths
     * @param SpiceBean $bean
     * @param array $paths
     * @param array $relatedIds the ids of the records a value was read from, collected as keys
     * @return array{user_id: string, role: string}[]
     */
    private static function getEmployees(SpiceBean $bean, array $paths, array &$relatedIds): array
    {
        # an owner path wins over a participant path for the same user
        usort($paths, fn($a, $b) => ($a['role'] == 'owner' ? 0 : 1) <=> ($b['role'] == 'owner' ? 0 : 1));

        $employees = [];
        foreach ($paths as $path) {
            foreach (self::resolvePath($bean, $path['path'], $relatedIds) as $record) {
                if ($record['module'] != 'Users' || isset($employees[$record['id']])) continue;
                $employees[$record['id']] = ['user_id' => $record['id'], 'role' => $path['role']];
            }
        }

        return array_values($employees);
    }

    /**
     * the records a path root:<module>::link:<module>:<link>::field:<field> leads to, each as module and id; the field is the id of the record or an id field whose module comes from its relate or parent field
     * @param SpiceBean $bean
     * @param string $path
     * @param array $relatedIds the ids of the records other than the bean a field other than their id was read from, collected as keys
     * @return array{module: string, id: string}[]
     */
    private static function resolvePath(SpiceBean $bean, string $path, array &$relatedIds): array
    {
        $beans = [$bean];
        $fieldName = '';

        foreach (array_slice(explode('::', $path), 1) as $segment) {
            $parts = explode(':', $segment);
            if ($parts[0] == 'link') $beans = self::followLink($beans, $parts[2] ?? '');
            if ($parts[0] == 'field') $fieldName = $parts[1] ?? '';
        }

        if (empty($fieldName)) return [];

        $records = [];
        foreach ($beans as $pathBean) {
            $id = $fieldName == 'id' ? $pathBean->id : (string) $pathBean->$fieldName;
            $module = self::getIdFieldModule($pathBean, $fieldName);
            if (empty($id) || empty($module)) continue;

            if ($pathBean !== $bean && $fieldName != 'id') $relatedIds[$pathBean->id] = true;
            $records[] = ['module' => $module, 'id' => $id];
        }

        return $records;
    }

    /**
     * the beans related to the given beans through the link, read without access control since every record has to be indexed
     * @param SpiceBean[] $beans
     * @param string $linkName
     * @return SpiceBean[]
     */
    private static function followLink(array $beans, string $linkName): array
    {
        $relatedBeans = [];

        foreach ($beans as $bean) {
            if (empty($linkName) || !$bean->load_relationship($linkName)) continue;

            $bean->$linkName->ignoreACL = true;
            foreach ($bean->get_linked_beans($linkName) as $relatedBean) {
                $relatedBeans[$relatedBean->id] = $relatedBean;
            }
        }

        return array_values($relatedBeans);
    }

    /**
     * the module of the record an id field points to: the bean's own module for its id, the parent type for the id of a parent field, the module of the relate field otherwise
     * @param SpiceBean $bean
     * @param string $fieldName
     * @return string|null
     */
    private static function getIdFieldModule(SpiceBean $bean, string $fieldName): ?string
    {
        if ($fieldName == 'id') return $bean->_module;

        foreach ($bean->field_defs as $fieldDef) {
            if (($fieldDef['id_name'] ?? '') != $fieldName) continue;

            if ($fieldDef['type'] == 'parent') {
                $typeField = $fieldDef['type_name'] ?? 'parent_type';
                return !empty($bean->$typeField) ? $bean->$typeField : null;
            }

            if (!empty($fieldDef['module'])) return $fieldDef['module'];
        }

        return $bean->field_defs[$fieldName]['module'] ?? null;
    }
}
