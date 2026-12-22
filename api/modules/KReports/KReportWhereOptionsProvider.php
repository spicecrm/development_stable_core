<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports;

use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\LanguageManager;

/**
 * the where functions, where operators and enum options the report designer offers for conditions
 */
class KReportWhereOptionsProvider
{
    /**
     * the where functions for the designer selection, with an empty entry first and their labels translated
     * @return array<int, array{field: string, description: string}>
     * @throws \Exception when the system default language cannot be read
     */
    public function getWhereFunctions(): array
    {
        $labels = LanguageManager::loadDatabaseLanguage(SpiceLanguageManager::getCurrentLanguage());
        $functions = [['field' => '', 'description' => '-']];
        foreach (KReportConfiguration::getWhereFunctions() as $name => $function) {
            $functions[] = ['field' => $name, 'description' => $labels[$function['label']]['default'] ?? $function['label'] ?? $name];
        }
        return $functions;
    }

    /**
     * the where operators with their value count, the operators per where type, the where type per field type, and the prebuilt custom functions a column can use
     * @return array{operatorCount: array<string, int>, operatorTypes: array<string, string[]>, operatorAssignments: array<string, string>, customFunctions: array<int, array{name: string, label: string|null, fieldtypes: string[], isperiod: bool, hasparameter: bool}>}
     */
    public function getAllWhereOperators(): array
    {
        return [
            'operatorCount' => KReportConfiguration::getWhereOperatorCounts(),
            'operatorTypes' => KReportConfiguration::getWhereOperatorTypes(),
            'operatorAssignments' => KReportConfiguration::getWhereTypeAssignments(),
            'customFunctions' => array_map(fn(array $function): array => ['name' => $function['name'], 'label' => $function['label'], 'fieldtypes' => $function['fieldtypes'], 'isperiod' => $function['phpformat'] !== '', 'hasparameter' => $function['hasparameter']], array_values(KReportConfiguration::getCustomFunctions())),
        ];
    }

    /**
     * the options of the field at the end of the path for a condition, mapped to the buckets of the grouping when one is given
     * @param string $path the path of the field, e.g. root:Accounts::field:industry
     * @param string $grouping the id of a kreportgroupings record, empty for none
     * @param array $operators the operators passed to an option function of the field
     * @return array<int, array{value: string, text: string}>
     */
    public function getEnumOptions(string $path, string $grouping = '', array $operators = []): array
    {
        $pathArray = explode('::', $path);
        $fieldName = explode(':', $pathArray[count($pathArray) - 1])[1];
        $moduleNode = explode(':', $pathArray[count($pathArray) - 2]);

        $isRelated = $moduleNode[0] == 'link' || $moduleNode[0] == 'relate';
        $bean = $isRelated ? $this->getRelatedBean($moduleNode) : BeanFactory::getBean($moduleNode[1]);
        $options = $bean ? $this->getFieldOptions($bean, $fieldName, $operators, $isRelated) : [];

        return empty($grouping) ? $options : $this->applyGrouping($options, $grouping);
    }

    /**
     * a new bean of the module a link or relate node of a path leads to
     * @param string[] $moduleNode the node split at its colons: type, module and link or relate field name
     * @return SpiceBean|null
     */
    private function getRelatedBean(array $moduleNode): ?SpiceBean
    {
        $parentBean = BeanFactory::getBean($moduleNode[1]);
        $linkName = $moduleNode[2];
        if ($moduleNode[0] == 'relate') {
            return BeanFactory::getBean($parentBean->field_defs[$linkName]['module']) ?: null;
        }

        $parentBean->load_relationship($linkName);
        return BeanFactory::getBean($parentBean->$linkName->getRelatedModuleName()) ?: null;
    }

    /**
     * the options of an enum, parent type or user field; empty for any other type
     * @param SpiceBean $bean
     * @param string $fieldName
     * @param array $operators the operators passed to an option function of the field
     * @param bool $withFullUserNames whether users are offered with their full name and ordered by last name, as for related modules
     * @return array<int, array{value: string, text: string}>
     */
    private function getFieldOptions(SpiceBean $bean, string $fieldName, array $operators, bool $withFullUserNames): array
    {
        $fieldDef = $bean->field_defs[$fieldName] ?? [];
        switch ($fieldDef['kreporttype'] ?? null ?: $fieldDef['type'] ?? '') {
            case 'enum':
            case 'radioenum':
            case 'multienum':
                if (!empty($fieldDef['function']) && isset($fieldDef['function']['include'])) {
                    require_once($fieldDef['function']['include']);
                    $functionName = $fieldDef['function']['name'];
                    return $functionName($bean, $fieldName, '', 'KReporterOptions', $operators);
                }
                $options = [];
                foreach (SpiceLanguageManager::getDomainValidationValues($fieldDef['options'] ?? '') as $value => $text) {
                    if ($value !== '') $options[] = ['value' => $value, 'text' => !empty($text) ? $text : '-'];
                }
                return $options;
            case 'parent_type':
                # the type field is assumed to be the one of parent_name
                $options = [];
                foreach (SpiceLanguageManager::getDomainValidationValues($bean->field_defs['parent_name']['options'] ?? '') as $value => $text) {
                    $options[] = ['value' => $value, 'text' => $text];
                }
                return $options;
            case 'user_name':
            case 'username':
            case 'assigned_user_name':
                return $this->getUserOptions($withFullUserNames);
        }
        return [];
    }

    /**
     * the active user and every active user by user name
     * @param bool $withFullNames whether the text is the full name, ordered by last name, instead of the user name
     * @return array<int, array{value: string, text: string}>
     */
    private function getUserOptions(bool $withFullNames): array
    {
        $db = DBManagerFactory::getInstance();
        $options = [['value' => 'current_user_id', 'text' => 'active user']];
        $users = $db->query("SELECT id, user_name, first_name, last_name FROM users WHERE deleted = '0' AND status = 'Active'" . ($withFullNames ? ' ORDER BY last_name' : ''));
        while ($user = $db->fetchByAssoc($users)) {
            $fullName = trim($user['first_name'] . ' ' . $user['last_name']);
            $options[] = ['value' => $user['user_name'], 'text' => $withFullNames && !empty($user['last_name']) ? $fullName : $user['user_name']];
        }
        return $options;
    }

    /**
     * the options mapped to the buckets of the grouping: only the buckets and other when the grouping maps all other values, otherwise the buckets followed by the options no bucket takes
     * @param array<int, array{value: string, text: string}> $options
     * @param string $groupingId
     * @return array<int, array{value: string, text: string}>
     */
    private function applyGrouping(array $options, string $groupingId): array
    {
        $db = DBManagerFactory::getInstance();
        $grouping = $db->fetchByAssoc($db->query("SELECT mapping FROM kreportgroupings WHERE id = " . $db->quoted($groupingId)));
        $mapping = json_decode(html_entity_decode($grouping['mapping'] ?? ''), true) ?: ['mappings' => []];

        $buckets = [];
        foreach ($mapping['mappings'] as $bucket) {
            $buckets[] = ['value' => $bucket['mappingvalue'], 'text' => $bucket['mappingvalue']];
            if (!empty($mapping['others'])) continue;
            $options = array_filter($options, fn(array $option): bool => !in_array($option['value'], $bucket['children']));
        }

        return !empty($mapping['others']) ? [...$buckets, ['value' => 'other', 'text' => 'other']] : array_merge($buckets, $options);
    }
}
