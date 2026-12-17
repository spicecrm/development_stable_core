<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceFTSManager;

use Exception;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * builds and runs elastic queries on the _activity object across the modules with an activity configuration,
 * each module limited to its index and to the records the current user may see
 */
class SpiceFTSActivityQuery
{
    /**
     * the modules with an activity configuration that are indexed and that the current user may list, optionally only those with a filter for the view
     * @param string|null $view activities, history, assistant or calendar
     * @return string[]
     */
    public static function getModules(?string $view = null): array
    {
        $filterField = $view ? (SpiceFTSActivityBuilder::VIEW_FILTERS[$view] ?? null) : null;

        $modules = [];
        foreach (SpiceFTSActivityConfig::getConfigs() as $module => $config) {
            if ($filterField && empty($config[$filterField])) continue;
            if (!SpiceFTSHandler::getInstance()->indexInitialized($module)) continue;

            $acl = SpiceACL::getInstance();
            if (!$acl->checkAccess($module, 'list') && !$acl->checkAccess($module, 'listrelated')) continue;

            $modules[] = $module;
        }

        return $modules;
    }

    /**
     * the filter on the records shown in a view
     * @param string $view
     * @return array
     */
    public static function getViewFilter(string $view): array
    {
        return ['term' => [SpiceFTSActivityBuilder::INDEX_OBJECT . '.views' => $view]];
    }

    /**
     * the filter on the records a user works on, optionally only in the given roles
     * @param string $userId
     * @param string[] $roles owner, participant; empty for any role
     * @return array
     */
    public static function getEmployeeFilter(string $userId, array $roles = []): array
    {
        $path = SpiceFTSActivityBuilder::INDEX_OBJECT . '.employees';
        $must = [['term' => ["$path.user_id" => $userId]]];
        if (!empty($roles)) $must[] = ['terms' => ["$path.role" => array_values($roles)]];

        return ['nested' => ['path' => $path, 'ignore_unmapped' => true, 'query' => ['bool' => ['must' => $must]]]];
    }

    /**
     * the filter on the records that belong to a parent record
     * @param string $module
     * @param string $id
     * @return array
     */
    public static function getParentFilter(string $module, string $id): array
    {
        $path = SpiceFTSActivityBuilder::INDEX_OBJECT . '.parents';

        return ['nested' => ['path' => $path, 'ignore_unmapped' => true, 'query' => ['bool' => ['must' => [
            ['term' => ["$path.module" => $module]],
            ['term' => ["$path.id" => $id]]
        ]]]]];
    }

    /**
     * the filter on the records that belong to a parent record of the module
     * @param string $module
     * @return array
     */
    public static function getParentModuleFilter(string $module): array
    {
        $path = SpiceFTSActivityBuilder::INDEX_OBJECT . '.parents';

        return ['nested' => ['path' => $path, 'ignore_unmapped' => true, 'query' => ['term' => ["$path.module" => $module]]]];
    }

    /**
     * the filter on the records without any parent record
     * @return array
     */
    public static function getNoParentFilter(): array
    {
        $path = SpiceFTSActivityBuilder::INDEX_OBJECT . '.parents';

        return ['bool' => ['must_not' => [['nested' => ['path' => $path, 'ignore_unmapped' => true, 'query' => ['exists' => ['field' => "$path.id"]]]]]]];
    }

    /**
     * searches the indexes of the modules with the given filters applied to each module; the body adds size, sort, aggregations or a post filter
     * @param string[] $modules
     * @param array $filters
     * @param array $body
     * @return array the elastic response, empty hits when there is no module
     * @throws Exception when elastic cannot be reached
     */
    public static function search(array $modules, array $filters, array $body = []): array
    {
        if (empty($modules)) return ['hits' => ['total' => ['value' => 0], 'hits' => []], 'aggregations' => []];

        $moduleQueries = [];
        $indexes = [];
        foreach ($modules as $module) {
            $moduleQueries[] = self::getModuleQuery($module, $filters);
            $indexes[] = SpiceFTSUtils::getIndexNameForModule($module);
        }

        $body['query'] = ['bool' => ['should' => $moduleQueries, 'minimum_should_match' => 1]];

        return (new ElasticHandler())->queryArray('POST', join(',', $indexes) . '/_search', [], $body);
    }

    /**
     * the module a hit belongs to
     * @param array $hit
     * @return string
     */
    public static function getHitModule(array $hit): string
    {
        return (new ElasticHandler())->getHitModule($hit);
    }

    /**
     * the query of one module: its index, the access control filters of the current user and the given filters
     * @param string $module
     * @param array $filters
     * @return array
     */
    private static function getModuleQuery(string $module, array $filters): array
    {
        $moduleQuery = (new SpiceFTSBeanHandler($module))->getModuleSearchQuery('');

        $moduleQuery['bool']['filter']['bool']['must'][] = ['term' => ['_index' => SpiceFTSUtils::getIndexNameForModule($module)]];
        foreach ($filters as $filter) {
            $moduleQuery['bool']['filter']['bool']['must'][] = $filter;
        }

        return $moduleQuery;
    }
}
