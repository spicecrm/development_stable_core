<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Ai;

use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinition;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\KReports\ReportFormula\CustomFunction\KReportSqlGuard;
use SpiceCRM\modules\KReports\api\controllers\KReportsController;
use Throwable;

/**
 * the dictionary of the reportable modules and the report categories in the shape the report agents read them
 */
class DictionaryProvider
{
    /**
     * exports the dictionary and domain definitions for active modules, as defined in
     * SpiceDictionary, so the AI can reference real field/relationship/enum names instead of
     * guessing them; when $moduleNames is given, only those modules are exported, to keep the
     * prompt scoped to what is actually relevant instead of dumping the entire instance
     * @param array|null $moduleNames restrict export to these module names, or null for all
     * @return array
     */
    public function export(?array $moduleNames = null): array
    {
        $export = [];

        foreach (SpiceDictionaryDefinitions::getInstance()->getDefinitions('a') as $definition) {
            if ($definition['sysdictionary_type'] !== 'module') continue;

            $moduleName = SpiceModules::getInstance()->getModuleByDictionaryDefinitionId($definition['id']);
            if (!$moduleName) continue;
            if ($moduleNames !== null && !in_array($moduleName, $moduleNames, true)) continue;

            try {
                $fields = (new SpiceDictionaryDefinition($definition['id']))->exportFields();
                $fields = $this->stripNonReportableFields($fields, $definition['name'], (string)($definition['tablename'] ?? ''));
                $export[$moduleName] = $this->describeLinkFields($this->describeCategoryFields($fields, $definition['name']), $moduleName);
            } catch (Throwable $e) {
                continue;
            }
        }

        return $export;
    }

    /**
     * lists the names of all active modules in this instance, without their field definitions,
     * so the AI can be asked which of them are actually relevant to a description before the
     * (comparatively large) per-module dictionary export is generated and sent
     * @return array
     */
    public function getModuleNames(): array
    {
        $modules = [];

        foreach (SpiceDictionaryDefinitions::getInstance()->getDefinitions('a') as $definition) {
            if ($definition['sysdictionary_type'] !== 'module') continue;

            $moduleName = SpiceModules::getInstance()->getModuleByDictionaryDefinitionId($definition['id']);
            if ($moduleName) $modules[] = $moduleName;
        }

        return $modules;
    }

    /**
     * the report categories a report can be assigned to, with id and name
     * @return array<array{id: string, name: string}>
     */
    public function getReportCategories(): array
    {
        return array_map(fn($category) => ['id' => $category['id'], 'name' => $category['name']], (new KReportsController())->getReportCategories());
    }

    /**
     * the exported reportable dictionary of a module, read once per check
     * @param string $module
     * @param array $dictionaries
     * @return object
     */
    public function getModuleDictionary(string $module, array &$dictionaries): object
    {
        $dictionaries[$module] ??= (object)($this->export([$module])[$module] ?? []);
        return $dictionaries[$module];
    }

    /**
     * describes the columns of a category tree field: a categories field has no column of its own but one per level, <field>_id1 for the top level down to <field>_id4
     * @param object $exportedFields
     * @param string $dictionaryName the name of the dictionary definition, e.g. HCMMeasure
     * @return object
     * @throws \Exception when the dictionary definition cannot be built
     */
    private function describeCategoryFields(object $exportedFields, string $dictionaryName): object
    {
        $moduleFields = SpiceDictionary::getInstance()->getDefs($dictionaryName)['fields'] ?? [];

        foreach ($moduleFields as $fieldName => $fieldDef) {
            if (($fieldDef['type'] ?? null) !== 'category' || !isset($exportedFields->$fieldName)) continue;
            if (!preg_match('/^(.+)_id(\\d)$/', $fieldName, $match)) continue;

            $exportedFields->$fieldName->description = "level {$match[2]} of the category tree field {$match[1]} (level 1 is the top): holds the id of the category, the report shows its name. "
                . "There is no column {$match[1]}: report each level as a column of its own.";
        }

        return $exportedFields;
    }

    /**
     * replaces the schema of every link field with what a report path needs: the module on the other side, whether the link returns one or many records, and for a many-to-many link the fields stored on the relationship itself
     * @param object $exportedFields
     * @param string $moduleName
     * @return object
     */
    private function describeLinkFields(object $exportedFields, string $moduleName): object
    {
        $bean = BeanFactory::getBean($moduleName);
        if (!$bean) return $exportedFields;

        foreach ($bean->field_defs as $fieldName => $fieldDef) {
            if (($fieldDef['type'] ?? null) !== 'link' || !isset($exportedFields->$fieldName)) continue;
            if (!$bean->load_relationship($fieldName)) continue;

            $link = $bean->$fieldName;
            $relatedModule = $link->getRelatedModuleName();
            if (!$relatedModule) continue;

            $description = ['type' => 'link', 'module' => $relatedModule, 'cardinality' => $link->getType()];
            $relationship = $link->getRelationshipObject();
            $relationshipFields = $this->relationshipFields($relationship);
            if (!empty($relationshipFields)) $description['relationship_fields'] = $relationshipFields;
            $description += $this->joinTableNames($relationship, $link->getSide() == REL_LHS);

            $exportedFields->$fieldName = (object)$description;
        }

        return $exportedFields;
    }

    /**
     * the join table of a many-to-many relationship, its key column for the module of the link and for the related module, and the table of the related module, so a report can query them in SQL
     * @param object $relationship
     * @param bool $isLeftSide true when the module of the link is the left side of the relationship
     * @return array<string, string>
     */
    private function joinTableNames(object $relationship, bool $isLeftSide): array
    {
        if ($relationship->type !== 'many-to-many' || !$relationship->getRelationshipTable()) return [];

        return [
            'join_table' => $relationship->getRelationshipTable(),
            'join_key' => $isLeftSide ? $relationship->join_key_lhs : $relationship->join_key_rhs,
            'related_join_key' => $isLeftSide ? $relationship->join_key_rhs : $relationship->join_key_lhs,
            'related_table' => $isLeftSide ? $relationship->rhs_table : $relationship->lhs_table,
        ];
    }

    /**
     * the columns of the join table of a many-to-many relationship a report can read, with their database type, without the keys and the bookkeeping columns
     * @param object $relationship
     * @return array<string, string>
     */
    private function relationshipFields(object $relationship): array
    {
        # the relationship exposes its definition only through __get, so isset()/empty() on it would always fail
        $joinTable = $relationship->type === 'many-to-many' ? $relationship->getRelationshipTable() : false;
        if (!$joinTable) return [];

        $excluded = ['id', 'deleted', 'date_entered', 'date_modified', 'created_by', 'modified_user_id', $relationship->join_key_lhs, $relationship->join_key_rhs];
        $fields = [];
        foreach (DBManagerFactory::getInstance()->get_columns($joinTable) as $columnName => $column) {
            if (in_array($columnName, $excluded, true)) continue;
            $fields[$columnName] = $column['type'] ?? 'varchar';
        }

        return $fields;
    }

    /**
     * removes the fields a report cannot query from an exported field set: non-db fields except the links the joins follow, fields marked reportable false and the sensitive fields of the table
     * @param object $exportedFields
     * @param string $dictionaryName the name of the dictionary definition, e.g. HCMMeasure, not the module name
     * @param string $tableName the table of the module, whose definition flags the sensitive fields that are removed as well
     * @return object
     * @throws \Exception when the dictionary definition cannot be built
     */
    private function stripNonReportableFields(object $exportedFields, string $dictionaryName, string $tableName): object
    {
        $moduleFields = SpiceDictionary::getInstance()->getDefs($dictionaryName)['fields'] ?? [];

        foreach (array_keys(get_object_vars($exportedFields)) as $fieldName) {
            $fieldDef = $moduleFields[$fieldName] ?? [];

            $isNonDb = ($fieldDef['source'] ?? null) === 'non-db' && ($fieldDef['type'] ?? null) !== 'link';
            $isUnreportable = ($fieldDef['reportable'] ?? true) === false;
            $isSensitive = KReportSqlGuard::isSensitiveField($tableName, $fieldName);

            if ($isNonDb || $isUnreportable || $isSensitive) {
                unset($exportedFields->$fieldName);
            }
        }

        return $exportedFields;
    }
}
