<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder;

use SpiceCRM\modules\KReports\KReportConfiguration;
use SpiceCRM\modules\KReports\ReportFormula\CustomFunction\JsonSchemaValueType;
use SpiceCRM\modules\KReports\ReportFormula\CustomFunction\PrebuiltFunctionExpression;

use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * the SQL query of one module of a report, the root or one union: holds the definition, the join segments and the parts of the statement the builders produce
 */
class ReportQuery
{
    /**
     * the module the query selects from
     */
    public ?string $root_module = null;

    /**
     * the id of the union the query belongs to, root for the main module
     */
    public string $unionId = '';

    /**
     * the where conditions of the query
     */
    public ?array $whereArray = null;

    /**
     * additional filters by field id, e.g. the node of a tree
     */
    public array|string|null $whereAddtionalFilter = '';

    /**
     * the list fields of the query
     */
    public ?array $listArray = null;

    /**
     * the where groups of the query
     */
    public ?array $whereGroupsArray = null;

    /**
     * the fields of the query by field id, with their path, alias, type and functions
     */
    public ?array $fieldNameMap = null;

    /**
     * the field name map of the root query, which a union query needs to select the same columns, e.g. for currencies
     */
    public ?array $rootfieldNameMap = null;

    /**
     * the join type of every table path of the query
     */
    public ?array $tablePath = null;

    /**
     * the alias of the table of the root module
     */
    public ?string $rootGuid = null;

    /**
     * the join segments by path, with their alias, level and bean
     */
    public ?array $joinSegments = null;

    /**
     * the join segments of all queries of a union by alias
     */
    public ?array $unionJoinSegments = null;

    /**
     * the deepest level of a path of the query
     */
    public ?int $maxDepth = null;

    /**
     * whether the order clause uses the field ids, as a union needs it
     */
    public bool $orderByFieldID = false;

    /**
     * whether the group clause uses the field ids, as a union needs it
     */
    public bool $groupByFieldID = false;

    /**
     * the SELECT part of the statement
     */
    public ?string $selectString = null;

    /**
     * the SELECT part of the count statement
     */
    public ?string $countSelectString = null;

    /**
     * the SELECT part over the union subselect
     */
    public ?string $unionSelectString = null;

    /**
     * the FROM part of the statement
     */
    public ?string $fromString = null;

    /**
     * the WHERE part of the statement
     */
    public ?string $whereString = null;

    /**
     * the HAVING part of the statement
     */
    public ?string $havingString = null;

    /**
     * the GROUP BY part of the statement
     */
    public ?string $groupbyString = null;

    /**
     * additional fields to group by
     */
    public array|string|null $additionalGroupBy = null;

    /**
     * the ORDER BY part of the statement
     */
    public ?string $orderbyString = null;

    /**
     * whether the SQL functions of the list fields are applied
     */
    public bool $evalSQLFunctions = true;

    /**
     * the ACL check level: full, top or none
     */
    public string $authChecklevel = 'full';

    /**
     * whether deleted records are selected too
     */
    public bool $showDeleted = false;

    /**
     * the requested sort with sortid and sortseq
     */
    public array $sortOverride = [];

    /**
     * the sorts the user set in the list, in their sequence; null when the configured sorts apply
     * @var array<int, array{sortid: string, sortseq: string}>|null
     */
    public ?array $sortList = null;

    /**
     * whether only the additional group by fields group the query
     */
    public bool $exclusiveGroupinbgByAddParams = false;

    /**
     * all fields selected from the database
     */
    public array $fieldArray = [];

    /**
     * whether the query is grouped
     */
    public bool $isGrouped = false;

    /**
     * runtime filters on list fields of the report, resolved by a FilterSet, added to the where clause with AND
     */
    public array $adHocConditions = [];

    /**
     * the letters a join alias is built from, without those easily mistaken for each other
     */
    private const ALIAS_LETTERS = 'abcdefghjkmnpqrstwxyz';

    /**
     * a random alias of 11 letters for a table joined into the query
     * @return string
     */
    public static function randomAlias(): string
    {
        $alias = '';
        $maxIndex = strlen(self::ALIAS_LETTERS) - 1;
        while (strlen($alias) < 11) {
            $alias .= self::ALIAS_LETTERS[mt_rand(0, $maxIndex)];
        }
        return $alias;
    }

    /**
     * keeps the definition of the query and its parameters
     * @param string|null $rootModule
     * @param array{evalSQLFunctions?: bool, listFields?: array|null, whereFields?: array|null, additionalFilter?: array|string|null, whereGroupFields?: array|null, additionalGroupBy?: array|string|null} $definition
     * @param array{authChecklevel?: string, showDeleted?: bool, sortid?: string, sortseq?: string, sorts?: array<int, array{sortid: string, sortseq: string}>, exclusiveGrouping?: bool} $addParams
     */
    public function __construct(?string $rootModule, array $definition, array $addParams = [])
    {
        $this->root_module = $rootModule;
        $this->listArray = $definition['listFields'] ?? [];
        $this->whereArray = $definition['whereFields'] ?? [];
        $this->whereAddtionalFilter = $definition['additionalFilter'] ?? '';
        $this->whereGroupsArray = $definition['whereGroupFields'] ?? [];
        $this->additionalGroupBy = $definition['additionalGroupBy'] ?? [];
        $this->evalSQLFunctions = $definition['evalSQLFunctions'] ?? true;

        if (isset($addParams['authChecklevel'])) $this->authChecklevel = $addParams['authChecklevel'];
        if (isset($addParams['showDeleted'])) $this->showDeleted = $addParams['showDeleted'];
        if (isset($addParams['sortid']) && isset($addParams['sortseq'])) {
            $this->sortOverride = ['sortid' => $addParams['sortid'], 'sortseq' => $addParams['sortseq']];
        }
        if (isset($addParams['sorts']) && is_array($addParams['sorts'])) $this->sortList = $addParams['sorts'];
        if (isset($addParams['exclusiveGrouping'])) $this->exclusiveGroupinbgByAddParams = $addParams['exclusiveGrouping'];
    }

    /**
     * builds all parts of the statement
     * @return void
     * @throws \Exception when a DateInterval for a month, quarter or year operator cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function buildQueryStrings(): void
    {
        $groupBy = new GroupByBuilder($this);
        $groupBy->checkGroupBy($this->additionalGroupBy);

        $joins = new JoinResolver($this);
        $joins->buildPath();
        $joins->buildFromString();

        $this->buildSelectString();
        (new WhereBuilder($this))->build();
        $this->buildOrderByString();
        $groupBy->build($this->additionalGroupBy);
    }

    /**
     * builds the select parts again, for a union with the join segments of all its queries
     * @param array|string $unionJoinSegments
     * @return void
     */
    public function buildSelectString(array|string $unionJoinSegments = ''): void
    {
        (new SelectBuilder($this))->build($unionJoinSegments);
    }

    /**
     * builds the order part again
     * @return void
     */
    public function buildOrderByString(): void
    {
        (new OrderByBuilder($this))->build();
    }

    /**
     * the table of a module
     * @param string|null $module
     * @return string|null
     */
    public function getTableForModule(?string $module): ?string
    {
        $thisModule = BeanFactory::getBean($module);
        return $thisModule->_tablename;
    }

    /**
     * the values a grouping maps to its buckets, only of the selected buckets when given, escaped for use inside a quoted SQL literal
     * @param string $grouping the id of the grouping
     * @param mixed $selectedMappings
     * @return array|string
     */
    public function getGroupingValues(string $grouping, mixed $selectedMappings = []): array|string
    {
        $db = DBManagerFactory::getInstance();

        $groupingValues = [];
        $groupingDetail = $db->fetchByAssoc($db->query("SELECT * FROM kreportgroupings WHERE id = " . $db->quoted($grouping)));
        $groupingMapping = json_decode(html_entity_decode($groupingDetail['mapping']), true);
        foreach ($groupingMapping['mappings'] as $mappingDetail) {
            if(!empty($selectedMappings) && !in_array($mappingDetail['mappingvalue'], $selectedMappings)){
                continue; //skip value
            }
            foreach ($mappingDetail['children'] as $mappedValue)
                $groupingValues[] =  $mappedValue;
        }
        return $this->escapeWhereValue($groupingValues);
    }

    /**
     * all mapped values of a grouping when the "other" bucket is selected, escaped for use inside a quoted SQL literal
     * @param string $grouping the id of the grouping
     * @param mixed $selectedMappings
     * @return array|string
     */
    public function getGroupingOtherValues(string $grouping, mixed $selectedMappings = []): array|string
    {
        $db = DBManagerFactory::getInstance();

        $groupingValues = [];
        $groupingDetail = $db->fetchByAssoc($db->query("SELECT * FROM kreportgroupings WHERE id = " . $db->quoted($grouping)));
        $groupingMapping = json_decode(html_entity_decode($groupingDetail['mapping']), true);

        # check if "other" is selected. If so send back all mapped values and parse as NOT IN
        if(!empty($selectedMappings) && in_array('other', $selectedMappings)){
            foreach ($groupingMapping['mappings'] as $mappingDetail) {
                foreach ($mappingDetail['children'] as $mappedValue)
                    $groupingValues[] =  $mappedValue;
            }
        }
        return $this->escapeWhereValue($groupingValues);
    }

    /**
     * escapes a where value, or every entry of an array of values, for use inside a quoted SQL literal
     * @param mixed $value
     * @return string|array
     */
    public function escapeWhereValue(mixed $value): string|array
    {
        if (is_array($value)) {
            return array_map(fn($entry) => $this->escapeWhereValue($entry), $value);
        }
        return DBManagerFactory::getInstance()->quote($value);
    }

    /**
     * the SQL expression of a field: its column, custom SQL, a reporter eval or a grouping CASE; registers the field in the field name map
     * @param string|null $path
     * @param string|null $field
     * @param string|null $fieldid
     * @param bool $link
     * @param string|null $sqlFunction
     * @param string|null $customSql base64 encoded custom SQL of a where condition
     * @return string|null
     * @throws \Exception when the JSON schema of a JSON value column cannot be read
     */
    public function getFieldExpression(?string $path, ?string $field, ?string $fieldid, bool $link = false, ?string $sqlFunction = '', ?string $customSql = ''): ?string
    {
        if ($path != '') {
            # normal processing
            $thisAlias = (isset($this->joinSegments[$path]['object']->field_defs[$field]['source']) && $this->joinSegments[$path]['object']->field_defs[$field]['source'] == 'custom_fields') ? $this->joinSegments[$path]['customjoin'] : $this->joinSegments[$path]['alias'];

            $thisModule = $this->joinSegments[$path]['object']->_module;

            # bugfix 2011-03-21 moved up to allow proper value handling in tree
            # get the field details
            $thisFieldIdEntry = $this->getListFieldEntryByFieldId($fieldid);
            $prebuiltFunction = $this->getPrebuiltFunction($thisFieldIdEntry);
            $fieldDefs = $this->joinSegments[$path]['object']->field_defs[$field] ?? [];
            $valueType = $this->getValueType($prebuiltFunction, $thisFieldIdEntry, $fieldDefs);


            # set the FieldName Map entries
            if (!isset($this->fieldNameMap[$fieldid]))
                $this->fieldNameMap[$fieldid] = array(
                    'fieldname' => $field,
                    'path' => $path,
                    # 2013-08-21 BUG #491 adding path alias ... required for custom fields
                    'pathalias' => $this->joinSegments[$path]['alias'],
                    'islink' => $link,
                    'sqlFunction' => $sqlFunction,
                    'customFunction' => (is_array($thisFieldIdEntry) && array_key_exists('customsqlfunction', $thisFieldIdEntry) ? $thisFieldIdEntry['customsqlfunction'] : ''),
                    'tablealias' => $thisAlias,
                    'fields_name_map_entry' => isset($valueType['options']) ? array_merge($fieldDefs, ['options' => $valueType['options']]) : $fieldDefs,
                    'type' => $valueType['type'],
                    'options' => $valueType['options'] ?? '',
                    'module' => $thisModule);

            if (!empty($customSql)) {
                $customSql = base64_decode($customSql);
                return '(' . preg_replace(array('/{t}/'), $thisAlias, $customSql) . ')';
            }

            if ($prebuiltFunction !== null) {
                return PrebuiltFunctionExpression::build($prebuiltFunction, $thisAlias, $field, (string)($thisFieldIdEntry['customfunctionparameter'] ?? ''));
            }

            # check for custom function
            if ($this->joinSegments[$path]['object']->field_defs[$field]['type'] == 'kreporter') {
                #2012-12-24 checkif eval is an array ... then we have to do more
                $thisEval = '';
                if (is_array($this->joinSegments[$path]['object']->field_defs[$field]['eval']))
                    $thisEval = $this->joinSegments[$path]['object']->field_defs[$field]['eval']['presentation']['eval'];
                else
                    $thisEval = $this->joinSegments[$path]['object']->field_defs[$field]['eval'];

                # 2010-12-06 add § for custom Fields to be evaluated
                # 2012-11-24 changed to pregreplace and also included {t}
                if (array_key_exists('customjoin', $this->joinSegments[$path]))
                    return '(' . preg_replace(array('/{t}/', '/§/', '/{tc}/'), array($this->joinSegments[$path]['alias'], $this->joinSegments[$path]['alias'], $this->joinSegments[$path]['customjoin'], $this->joinSegments[$path]['customjoin']), $thisEval) . ')';
                else
                    return '(' . preg_replace(array('/{t}/'), $thisAlias, $thisEval) . ')';
            } elseif (isset($thisFieldIdEntry['customsqlfunction']) && $thisFieldIdEntry['customsqlfunction'] != '') {
                {
                    #2012-11-28 srip unicode characters with the pregreplace [^(\x20-\x7F)]* from the string ..
                    #2013-01-22 changed to rawurldecode
                    #$functionRaw = preg_replace('/[^(\x20-\x7F)]*/', '', urldecode(base64_decode($thisFieldIdEntry['customsqlfunction'], true)));
                    $functionRaw = preg_replace('/[^(\x20-\x7F)]*/', '', rawurldecode(base64_decode($thisFieldIdEntry['customsqlfunction'], true)));

                    if (!$functionRaw)
                        $functionRaw = $thisFieldIdEntry['customsqlfunction'];

                    #2012-10-03 add support to use the field and table explicit using {f} & {t}
                    #2013-01-22 also replace {tc}with custom table
                    #$functionRaw = trim(preg_replace(array('/{t}/', '/{f}/', '/\$/'), array($thisAlias, $field, $thisAlias), $functionRaw));
                    #2013-02-20 change to set proper alias if field is a cstm field
                    #$functionRaw = trim(preg_replace(array('/{t}/', '/{tc}/', '/{f}/', '/\$/'), array($thisAlias, $this->joinSegments[$path]['customjoin'], $field, $thisAlias), $functionRaw));
                    $functionRaw = trim(preg_replace(array('/{t}/', '/{tc}/', '/{f}/'), array($this->joinSegments[$path]['alias'], $this->joinSegments[$path]['customjoin'], $field, $this->joinSegments[$path]['alias']), $functionRaw));
                    return '(' . $functionRaw . ')';
                }
            } else {
                return $this->wrapFieldGrouping($thisAlias, $field, $thisFieldIdEntry['grouping']);
            }
        } else
            return $fieldid;
    }

    /**
     * the type of the values of a field: its own type, text for a prebuilt function, the type of the JSON schema property for a JSON value with a schema
     * @param array|null $prebuiltFunction the prebuilt function the column uses
     * @param array|false|null $listField the list field of the column, false or null for a field that is no column
     * @param array $fieldDefs the definition of the field in its bean
     * @return array{type: string, options?: string} options holds the domain validation of an enum
     * @throws \Exception when the JSON schema cannot be read
     */
    private function getValueType(?array $prebuiltFunction, array|false|null $listField, array $fieldDefs): array
    {
        if ($prebuiltFunction === null) return ['type' => ($fieldDefs['kreporttype'] ?? '') ?: ($fieldDefs['type'] ?? '')];

        # a prebuilt function gives text, e.g. the key of a date period like 2026-03, unless the JSON schema types the value
        $schemaId = (string)($listField['customfunctionschemaid'] ?? '');
        if (!$prebuiltFunction['hasparameter'] || $schemaId === '') return ['type' => 'text'];
        return JsonSchemaValueType::resolve($schemaId, (string)($listField['customfunctionparameter'] ?? '')) ?? ['type' => 'text'];
    }

    /**
     * the prebuilt custom function of syskreportcustomfunctions a list field uses, for the database of the installation; null without one or for an unknown function
     * @param array|false|null $listField the list field entry of the column
     * @return array{name: string, fieldtypes: string[], sqlexpression: string, phpformat: string, label: string|null}|null
     */
    public function getPrebuiltFunction(array|false|null $listField): ?array
    {
        $name = is_array($listField) ? (string)($listField['customfunction'] ?? '') : '';
        if ($name === '') return null;
        return KReportConfiguration::getCustomFunctions()[$name] ?? null;
    }

    /**
     * wraps a field into a CASE statement that maps its values to the buckets of the given grouping
     * @param string|null $alias
     * @param string|null $field
     * @param string|null $grouping
     * @return string
     */
    private function wrapFieldGrouping(?string $alias, ?string $field, ?string $grouping = ''): string
    {
        $db = DBManagerFactory::getInstance();

        $fieldVal = $alias . '.' . $field;

        if (empty($grouping))
            return $fieldVal;

        $groupingString = '';
        $groupingDetail = $db->fetchByAssoc($db->query("SELECT * FROM kreportgroupings WHERE id = " . $db->quoted($grouping)));
        $groupingMapping = json_decode(html_entity_decode($groupingDetail['mapping']), true);
        foreach ($groupingMapping['mappings'] as $mappingDetail) {
            foreach ($mappingDetail['children'] as $mappedValue)
                $groupingString .= "WHEN " . $db->quoted($mappedValue) . " THEN " . $db->quoted($mappingDetail['mappingvalue']) . " ";
        }

        if ($groupingString != '') {
            $groupingString .= 'ELSE ' . ($groupingMapping['others'] ? "'other'" : $fieldVal);
            return 'CASE ' . $fieldVal . ' ' . $groupingString . ' END';
        }

        return $fieldVal;
    }

    /**
     * the field name of a field id, empty when the field is not part of the query
     * @param string|null $fieldid
     * @return string
     */
    public function getFieldNameByFieldId(?string $fieldid): string
    {
        return isset($this->fieldNameMap[$fieldid]) ? $this->fieldNameMap[$fieldid]['fieldname'] : '';
    }

    /**
     * the path of a field id, empty when the field is not part of the query
     * @param string|null $fieldid
     * @return string
     */
    public function getFieldPathByFieldId(?string $fieldid): string
    {
        return isset($this->fieldNameMap[$fieldid]) ? $this->fieldNameMap[$fieldid]['path'] : '';
    }

    /**
     * the list field, or else the where condition, of a field id; false when the report has none
     * @param string|null $fieldid
     * @return array|false
     */
    public function getListFieldEntryByFieldId(?string $fieldid): array|false
    {
        foreach ($this->listArray as $thisIndex => $listFieldEntry) {
            if ($listFieldEntry['fieldid'] == $fieldid)
                return $listFieldEntry;
        }
        # 2013-05-16 ... bug #480 since we might query for fields that are not in the report
        # those fields are created dynamically in the pivot for the grid ...
        # there the formatter set in the Pivot Paraeters is then used
        # if we do not find the field return false
        foreach ($this->whereArray as $thisIndex => $listFieldEntry) {
            if ($listFieldEntry['fieldid'] == $fieldid)
                return $listFieldEntry;
        }

        return false;
    }
}
