<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Ai;

use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\KReports\KReportConfiguration;
use SpiceCRM\modules\KReports\ReportFormula\CustomFunction\JsonSchemaValueType;
use SpiceCRM\modules\KReports\ReportFormula\CustomFunction\PrebuiltFunctionExpression;
use SpiceCRM\modules\KReports\KReportFeatureRegistry;
use SpiceCRM\modules\KReports\ReportFormula\CustomFunction\KReportSqlGuard;
use SpiceCRM\modules\KReports\Plugins\Visualization\spicecharts\KSpiceChart;
use Throwable;

/**
 * checks the paths of a definition a report agent generated and runs it without saving
 */
class DefinitionPreview
{
    /**
     * the dictionary export
     */
    private DictionaryProvider $dictionary;

    /**
     * the conversion between bean and definition
     */
    private DefinitionMapper $mapper;

    /**
     * creates the helpers it works with
     */
    public function __construct()
    {
        $this->dictionary = new DictionaryProvider();
        $this->mapper = new DefinitionMapper();
    }

    /**
     * runs a definition on an unsaved report and returns its columns, the first rows by column name, the row count and the totals, or the error the query raised
     * @param object $definition
     * @return array{columns?: array, rows?: array, row_count?: int, totals?: array|null, error?: string}
     */
    public function run(object $definition): array
    {
        $report = BeanFactory::newBean('KReports');
        $this->mapper->applyToBean($report, $definition);
        $reportRunner = $report->createRunner();

        $names = [];
        $columns = [];
        foreach ((array)($definition->listfields ?? []) as $listField) {
            $listField = (object)$listField;
            if (empty($listField->fieldid)) continue;
            $names[$listField->fieldid] = $listField->name ?: $listField->fieldid;
            $columns[] = ['fieldid' => $listField->fieldid, 'name' => $names[$listField->fieldid], 'display' => $listField->display ?? 'yes'];
        }

        $db = DBManagerFactory::getInstance();
        try {
            $records = $report->getResults(['start' => 0, 'limit' => 20], reportRunner: $reportRunner);
            # a rejected statement does not throw, it only leaves its message on the connection
            if ($db->lastError()) {
                return ['error' => 'The query of the definition failed: ' . $db->lastError()];
            }
            $rowCount = $report->getResultCount(reportRunner: $reportRunner);
            $totals = null;
            if (!empty($reportRunner->queryBuilder->summarySelectString)) {
                $totals = $db->fetchByAssoc($db->query($reportRunner->queryBuilder->summarySelectString)) ?: null;
                if ($totals) $reportRunner->processFormulas($totals);
            }
        } catch (Throwable $e) {
            # the runner only names the failure, the reason stays on the connection
            return ['error' => trim($e->getMessage() . ' ' . ($db->lastDbError() ?: ''))];
        }

        # a failing list query still leaves the count query running, so a count without rows means the list query failed
        if (!is_array($records) || (empty($records) && (int)$rowCount > 0)) {
            return ['error' => 'The query of the definition failed. Check every path, field name, operator, sort and customsqlfunction.'];
        }

        return [
            'columns' => $columns,
            'rows' => array_map(fn($record) => $this->recordByColumnName($record, $names), $records),
            'row_count' => (int)$rowCount,
            'totals' => $totals ? $this->recordByColumnName($totals, $names) : null,
        ];
    }

    /**
     * every error of a definition: paths that do not resolve, features that are not installed or not configured as they offer, and the error of a test run; empty when the definition is fine
     * @param object $definition
     * @return string[]
     */
    public function validate(object $definition): array
    {
        $errors = $this->checkDefinition($definition);
        if (!empty($errors)) return $errors;

        $run = $this->run($definition);
        return isset($run['error']) ? [$run['error']] : [];
    }

    /**
     * the errors found without running the definition: paths that do not resolve and presentation or chart settings the installed features do not offer
     * @param object $definition
     * @return string[]
     * @throws \Exception when the JSON schema of a JSON value cannot be read
     */
    public function checkDefinition(object $definition): array
    {
        return array_merge($this->checkPaths($definition), $this->checkPresentation($definition), $this->checkCharts($definition), $this->checkCustomSqlText($definition), $this->checkPrebuiltFunctions($definition));
    }

    /**
     * checks that every custom function is plain SQL text and not already base64 encoded, and that one on a date field shows its result as text
     * @param object $definition
     * @return string[]
     */
    private function checkCustomSqlText(object $definition): array
    {
        $errors = [];
        $dictionaries = [];
        foreach ((array)($definition->listfields ?? []) as $listField) {
            $listField = (array)$listField;
            $customSql = (string)($listField['customsqlfunction'] ?? '');
            if ($customSql === '') continue;

            $name = $listField['name'] ?? '';
            if (base64_decode($customSql, true) !== false) {
                $errors[] = "$name: customsqlfunction must be the plain SQL expression, not base64 or url encoded";
            }

            if ($this->isDateField($listField, $definition, $dictionaries) && ($listField['overridetype'] ?? '') !== 'text') {
                $errors[] = "$name: a custom function on a date field returns text, set overridetype \"text\"";
            }
        }
        return $errors;
    }

    /**
     * checks that every prebuilt custom function exists for the database, is not mixed with own SQL, a date period sits on a date field, and empty periods are filled only for a date period grouped by
     * @param object $definition
     * @return string[]
     * @throws \Exception when the JSON schema of a JSON value cannot be read
     */
    private function checkPrebuiltFunctions(object $definition): array
    {
        $errors = [];
        $dictionaries = [];
        $functions = KReportConfiguration::getCustomFunctions();
        foreach ((array)($definition->listfields ?? []) as $listField) {
            $listField = (array)$listField;
            $name = $listField['name'] ?? '';
            $function = $functions[(string)($listField['customfunction'] ?? '')] ?? null;
            $isFilling = ($listField['fillemptyperiods'] ?? '') === 'yes';

            $errors = array_merge($errors, $this->checkFunctionUse($listField, $name, $functions, 'customsqlfunction'));
            $isPeriod = ($function['phpformat'] ?? '') !== '';
            if ($isPeriod && !$this->isDateField($listField, $definition, $dictionaries)) $errors[] = "$name: the customfunction {$function['name']} needs a date or datetime field";
            if ($isFilling && !$isPeriod) $errors[] = "$name: fillemptyperiods needs a date period as customfunction";
            if ($isFilling && ($listField['groupby'] ?? '') !== 'yes') $errors[] = "$name: fillemptyperiods needs groupby \"yes\" on the column";
            $fillRange = (string)($listField['fillrange'] ?? '');
            if ($isFilling && $fillRange !== '' && !in_array($fillRange, array_map(fn($condition): string => (string)(((object)$condition)->reference ?? ''), (array)($definition->whereconditions ?? [])), true)) {
                $errors[] = "$name: fillrange $fillRange is no reference of a where condition";
            }
        }
        foreach ((array)($definition->whereconditions ?? []) as $condition) {
            $condition = (array)$condition;
            $errors = array_merge($errors, $this->checkFunctionUse($condition, 'where condition ' . ($condition['name'] ?? ''), $functions, 'customSqlQuery'));
        }
        return $errors;
    }

    /**
     * checks the prebuilt custom function of a column or condition: it exists, is not combined with own SQL and has a valid JSON path when it takes a parameter
     * @param array $item the list field or where condition
     * @param string $name how the errors name the item
     * @param array $functions the prebuilt custom functions by name
     * @param string $customSqlKey the property holding the own SQL of the item
     * @return string[]
     * @throws \Exception when the JSON schema cannot be read
     */
    private function checkFunctionUse(array $item, string $name, array $functions, string $customSqlKey): array
    {
        $functionName = (string)($item['customfunction'] ?? '');
        if ($functionName === '') return [];
        $function = $functions[$functionName] ?? null;
        if ($function === null) return ["$name: unknown customfunction $functionName, use one of " . implode(', ', array_keys($functions))];

        $errors = [];
        if (!empty($item[$customSqlKey])) $errors[] = "$name: set either customfunction or $customSqlKey, not both";
        if ($function['hasparameter'] && PrebuiltFunctionExpression::toJsonPath((string)($item['customfunctionparameter'] ?? '')) === null) {
            $errors[] = "$name: the customfunction $functionName needs the JSON path in customfunctionparameter, e.g. \"reason\" or \"address.city\"";
        }
        $schemaId = (string)($item['customfunctionschemaid'] ?? '');
        if ($schemaId !== '' && JsonSchemaValueType::resolve($schemaId, (string)($item['customfunctionparameter'] ?? '')) === null) {
            $errors[] = "$name: customfunctionschemaid $schemaId is no JSON schema or has no property at the path " . ($item['customfunctionparameter'] ?? '');
        }
        return $errors;
    }

    /**
     * whether the path of the list field ends on a date or datetime field: date fields are exported as type date, datetime fields as a string with the format in the description
     * @param array $listField
     * @param object $definition
     * @param array $dictionaries the dictionaries read so far, by module
     * @return bool
     */
    private function isDateField(array $listField, object $definition, array &$dictionaries): bool
    {
        $fieldDef = null;
        $this->checkPath((string)($listField['path'] ?? ''), (string)($definition->report_module ?? ''), $dictionaries, [], $fieldDef);
        return ($fieldDef->type ?? null) === 'date' || str_starts_with((string)($fieldDef->description ?? ''), 'Format YYYY-MM-DD');
    }

    /**
     * checks that the presentation is installed, listtype and plugin agree, the click filter switch is a boolean and the columns its settings name exist
     * @param object $definition
     * @return string[]
     */
    private function checkPresentation(object $definition): array
    {
        $params = json_decode(json_encode($definition->presentation_params ?? new \stdClass()), true) ?: [];
        $plugin = $params['plugin'] ?? '';
        $listType = $definition->listtype ?? '';
        if (KReportFeatureRegistry::getInstance()->getPresentation($listType) === null) {
            return ["listtype $listType: no installed presentation, use one of the presentation capabilities"];
        }
        if ($plugin !== $listType) return ["presentation_params.plugin $plugin must be the same as listtype $listType"];
        if (isset($params['interactionfilters']) && !is_bool($params['interactionfilters'])) {
            return ['presentation_params.interactionfilters must be true or false'];
        }

        $pluginData = $params['pluginData'] ?? [];
        $named = array_merge(
            [$pluginData['groupedViewProperties']['groupById'] ?? '', $pluginData['stopTreeAt'] ?? '', $pluginData['rowData'] ?? ''],
            array_column($pluginData['columnData'] ?? [], 'fieldid'),
            array_column($pluginData['valueData'] ?? [], 'fieldid'),
            array_column($pluginData['addRowData'] ?? [], 'fieldid')
        );

        return $this->unknownColumns($definition, $named, "presentation $listType");
    }

    /**
     * checks that every chart has an installed chart type, a dimension setting that type offers and columns that exist
     * @param object $definition
     * @return string[]
     */
    private function checkCharts(object $definition): array
    {
        $errors = [];
        $chartTypes = KReportFeatureRegistry::getInstance()->getChartTypes();
        $charts = json_decode(json_encode($definition->visualization_params->charts ?? []), true) ?: [];

        foreach ($charts as $index => $chart) {
            $label = 'chart ' . ($index + 1) . ' (' . ($chart['type'] ?? '') . ')';
            $dimensions = $chart['dimensions'] ?? [];
            $dataSeries = array_column($chart['dataseries'] ?? [], 'fieldid');
            $setting = KSpiceChart::dimensionSetting($dimensions, count($dataSeries));

            if (!isset($chartTypes[$chart['type'] ?? ''])) {
                $errors[] = "$label: no installed chart type";
            } elseif (!in_array($setting, $chartTypes[$chart['type']], true)) {
                $errors[] = "$label: its dimensions and dataseries make the dimension setting $setting, the type offers " . implode(', ', $chartTypes[$chart['type']]);
            }

            $errors = array_merge($errors, $this->unknownColumns($definition, array_merge(array_values($dimensions), $dataSeries), $label), $this->checkChartFunctions($definition, $chart, $label));
        }

        return $errors;
    }

    /**
     * checks that no data series counts the rows of a column the query already counts or sums, which would show the number of rows instead of the value
     * @param object $definition
     * @param array $chart
     * @param string $label the chart, for the message
     * @return string[]
     */
    private function checkChartFunctions(object $definition, array $chart, string $label): array
    {
        $sqlFunctions = [];
        foreach ((array)($definition->listfields ?? []) as $listField) {
            $listField = (array)$listField;
            $sqlFunctions[(string)($listField['fieldid'] ?? '')] = strtoupper((string)($listField['sqlfunction'] ?? ''));
        }

        $errors = [];
        foreach ($chart['dataseries'] ?? [] as $series) {
            $sqlFunction = $sqlFunctions[$series['fieldid'] ?? ''] ?? '';
            if (strtoupper((string)($series['chartfunction'] ?? '')) === 'COUNT' && in_array($sqlFunction, ['COUNT', 'SUM'], true)) {
                $errors[] = "$label: the column {$series['fieldid']} is already aggregated with $sqlFunction, its chartfunction must be SUM, COUNT would count the rows";
            }
        }
        return $errors;
    }

    /**
     * one message per named column that is no fieldid of listfields
     * @param object $definition
     * @param array $fieldIds the fieldids a setting names, empty values are skipped
     * @param string $owner what names them, for the message
     * @return string[]
     */
    private function unknownColumns(object $definition, array $fieldIds, string $owner): array
    {
        $known = array_map(fn($listField): string => (string)(((object)$listField)->fieldid ?? ''), (array)($definition->listfields ?? []));
        $unknown = array_diff(array_filter($fieldIds, fn($fieldId): bool => !empty($fieldId)), $known);

        return array_map(fn($fieldId): string => "$owner: column $fieldId is no fieldid of listfields", array_values(array_unique($unknown)));
    }

    /**
     * checks the path of every list field, union list field and condition against the dictionary and returns one message per path that does not resolve
     * @param object $definition
     * @return string[]
     */
    public function checkPaths(object $definition): array
    {
        $errors = [];
        $dictionaries = [];
        $entries = array_merge((array)($definition->listfields ?? []), (array)($definition->whereconditions ?? []));

        foreach ((array)($definition->listfields ?? []) as $listField) {
            $listField = (object)$listField;
            # a formula column is calculated after the query, so the query cannot order by it
            if (($listField->path ?? '') === '' && !in_array($listField->sort ?? '-', ['-', ''], true)) {
                $errors[] = ($listField->name ?? $listField->fieldid ?? '') . ': a formula column cannot be sorted, sort on a column calculated in SQL (customsqlfunction) instead';
            }
        }

        $errors = array_merge($errors, $this->checkCustomSql($definition));

        # a union module has its conditions in the where group named by its unionid
        $unionIds = array_map(fn($unionModule): string => (string)(((object)$unionModule)->unionid ?? ''), (array)($definition->union_modules ?? []));
        foreach ((array)($definition->wheregroups ?? []) as $group) {
            $group = (object)$group;
            if (($group->unionid ?? 'root') !== 'root' && !in_array($group->unionid, $unionIds, true)) {
                $errors[] = 'where group ' . ($group->id ?? '') . ': its unionid is no unionid of union_modules';
            }
        }

        # the columns of the union modules are checked by the path of their own field
        foreach ((array)($definition->unionlistfields ?? []) as $unionListField) {
            $entries[] = (object)['path' => ((object)$unionListField)->unionfieldpath ?? ''];
        }

        foreach ($entries as $entry) {
            $path = ((object)$entry)->path ?? '';
            if ($path === '') continue;

            $error = $this->checkPath($path, $definition->report_module, $dictionaries, $unionIds);
            if ($error !== null) $errors[] = "$path: $error";
        }

        return array_values(array_unique($errors));
    }

    /**
     * checks the custom SQL of every list field against the rules of the KReporter, one message per column and violation
     * @param object $definition
     * @return string[]
     */
    private function checkCustomSql(object $definition): array
    {
        $rootTable = BeanFactory::newBean($definition->report_module ?? '')->_tablename ?? null;
        return KReportSqlGuard::listFieldViolations(json_decode(json_encode($definition->listfields ?? []), true) ?: [], $rootTable);
    }

    /**
     * walks one report path hop by hop through the dictionary, null when it resolves, otherwise the reason it does not
     * @param string $path
     * @param string $rootModule
     * @param array $dictionaries the exported dictionaries per module, filled as modules are needed
     * @param string[] $unionIds the unionids of the union modules, a union path names one as union<unionid>
     * @param object|null $fieldDef set to the exported definition of the field the path ends on
     * @return string|null
     */
    private function checkPath(string $path, string $rootModule, array &$dictionaries, array $unionIds = [], ?object &$fieldDef = null): ?string
    {
        $module = null;
        $fields = null;

        foreach (explode('::', $path) as $segment) {
            $parts = explode(':', $segment);
            switch ($parts[0]) {
                case 'root':
                    if ($parts[1] !== $rootModule) return "the path must start with root:$rootModule";
                    $module = $rootModule;
                    $fields = $this->dictionary->getModuleDictionary($module, $dictionaries);
                    break;
                case 'link':
                    if (($parts[1] ?? null) !== $module) return "the link segment must name the module of the hop before, $module";
                    $link = $fields->{$parts[2] ?? ''} ?? null;
                    if (!is_object($link) || ($link->type ?? null) !== 'link') return "$module has no link " . ($parts[2] ?? '');
                    $module = $link->module;
                    $fields = $this->dictionary->getModuleDictionary($module, $dictionaries);
                    break;
                case 'relationship':
                    # the fields of the relationship hang on the link this segment follows
                    $link = $this->dictionary->getModuleDictionary($parts[1] ?? '', $dictionaries)->{$parts[2] ?? ''} ?? null;
                    if (!is_object($link) || empty($link->relationship_fields)) return 'the link ' . ($parts[2] ?? '') . ' has no relationship fields';
                    $fields = (object)array_fill_keys(array_keys((array)$link->relationship_fields), true);
                    break;
                case 'field':
                    if (!isset($fields->{$parts[1] ?? ''})) return "$module has no reportable field " . ($parts[1] ?? '');
                    $fieldDef = is_object($fields->{$parts[1]}) ? $fields->{$parts[1]} : null;
                    break;
                case 'unionroot':
                    # the next segment, union<unionid>:<Module>, names the union module
                    break;
                default:
                    if ($module === null && in_array(substr($parts[0], 5), $unionIds, true) && str_starts_with($parts[0], 'union') && !empty($parts[1])) {
                        $module = $parts[1];
                        $fields = $this->dictionary->getModuleDictionary($module, $dictionaries);
                        break;
                    }
                    return "unknown path segment {$parts[0]}";
            }
        }

        return null;
    }

    /**
     * keys a result row by the column names of the report instead of the field ids, leaving out the internal id and path columns
     * @param array $record
     * @param array<string, string> $names column name per field id
     * @return array
     */
    private function recordByColumnName(array $record, array $names): array
    {
        $row = [];
        foreach ($names as $fieldId => $name) {
            if (array_key_exists($fieldId, $record)) $row[$name] = $record[$fieldId];
        }
        return $row;
    }
}
