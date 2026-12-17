<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Administration;

use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;
use SpiceCRM\includes\SpiceUI\Loaders\SpiceUIJsonSchemasLoader;
use SpiceCRM\includes\utils\SecurityUtils;

/**
 * json columns of configuration tables that a configurator admin component edits with a json schema, a fixed one or the one whose id another column of the row holds: masks the properties the schema flags with x-sensitive when reading and restores them when an unchanged masked value is written back
 */
class ConfiguratorJsonSchemaHandler
{
    /**
     * the json schema keyword flagging a property whose value is masked
     */
    public const SENSITIVE_KEYWORD = 'x-sensitive';

    /**
     * the json schemas of the json columns of a table, keyed by column, taken from every configurator admin component editing the table
     * @param string $table
     * @return array<string, array{schemaField: string|null, schemaId: string|null}> the column of the row holding the schema id, or the fixed schema id
     */
    public static function getColumnSchemas(string $table): array
    {
        $db = DBManagerFactory::getInstance();
        $columnSchemas = [];

        $components = $db->query("SELECT componentconfig FROM sysuiadmincomponents WHERE component = 'AdministrationConfigurator' UNION ALL SELECT componentconfig FROM sysuicustomadmincomponents WHERE component = 'AdministrationConfigurator'");
        while ($component = $db->fetchByAssoc($components)) {
            $componentConfig = json_decode(html_entity_decode($component['componentconfig'] ?? ''), true);
            if (!is_array($componentConfig) || !self::editsTable((string)($componentConfig['dictionary'] ?? ''), $table)) continue;

            $columnSchemas = array_merge($columnSchemas, self::getFieldSchemas($componentConfig['fields'] ?? []));
        }

        return $columnSchemas;
    }

    /**
     * the row with the sensitive properties of its json columns masked
     * @param array<string, mixed> $row
     * @param array<string, array{schemaField: string|null, schemaId: string|null}> $columnSchemas the json schemas keyed by column, see getColumnSchemas
     * @return array<string, mixed>
     */
    public static function maskRow(array $row, array $columnSchemas): array
    {
        foreach ($columnSchemas as $column => $columnSchema) {
            $value = self::decodeJson($row[$column] ?? null);
            $schema = self::selectSchema($columnSchema, $row);
            if ($value === null || $schema === null) continue;

            $row[$column] = json_encode(self::maskValue($value, $schema), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }

        return $row;
    }

    /**
     * the row to write with every masked sensitive property of its json columns that was not changed replaced by the stored value
     * @param string $table
     * @param string $id
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     * @throws \Exception
     */
    public static function restoreMaskedValues(string $table, string $id, array $row): array
    {
        $columnSchemas = array_intersect_key(self::getColumnSchemas($table), $row);
        if (empty($columnSchemas)) return $row;

        $db = DBManagerFactory::getInstance();
        $storedRow = $db->fetchByAssoc($db->query("SELECT * FROM $table WHERE id = '{$db->quote($id)}'"));
        if (!$storedRow) return $row;

        $storedRow = SpiceDictionary::getInstance()->decryptSensitiveFields($table, $storedRow);

        foreach ($columnSchemas as $column => $columnSchema) {
            $value = self::decodeJson($row[$column]);
            $storedValue = self::decodeJson($storedRow[$column] ?? null);
            # the schema the stored value was masked with, a changed schema id of the row does not apply to the stored value
            $schema = self::selectSchema($columnSchema, $storedRow);
            if ($value === null || $storedValue === null || $schema === null) continue;

            $row[$column] = json_encode(self::restoreValue($value, $storedValue, $schema), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }

        return $row;
    }

    /**
     * true when the dictionary of a configurator admin component is the one of the table
     * @param string $dictionaryName
     * @param string $table
     * @return bool
     */
    private static function editsTable(string $dictionaryName, string $table): bool
    {
        if (empty($dictionaryName)) return false;

        $definition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByName($dictionaryName);

        return ($definition['tablename'] ?? $dictionaryName) === $table;
    }

    /**
     * where the json fields of a configurator take their json schema from, keyed by field name: the column of the row holding the schema id (jsonschemafield) or a fixed schema id (jsonschema)
     * @param array<int, array{name?: string, type?: string, jsonschema?: string, jsonschemafield?: string}> $fields
     * @return array<string, array{schemaField: string|null, schemaId: string|null}>
     */
    private static function getFieldSchemas(array $fields): array
    {
        $fieldSchemas = [];

        foreach ($fields as $field) {
            if (($field['type'] ?? '') !== 'json' || empty($field['name'])) continue;
            if (empty($field['jsonschemafield']) && empty($field['jsonschema'])) continue;

            $fieldSchemas[$field['name']] = [
                'schemaField' => !empty($field['jsonschemafield']) ? $field['jsonschemafield'] : null,
                'schemaId' => !empty($field['jsonschemafield']) ? null : $field['jsonschema'],
            ];
        }

        return $fieldSchemas;
    }

    /**
     * the schema of a json column for a row: the one whose id the schema column of the row holds, or the fixed one, null when there is none
     * @param array{schemaField: string|null, schemaId: string|null} $columnSchema
     * @param array<string, mixed> $row
     * @return array|null
     */
    private static function selectSchema(array $columnSchema, array $row): ?array
    {
        $schemaId = $columnSchema['schemaField'] === null ? $columnSchema['schemaId'] : (string)($row[$columnSchema['schemaField']] ?? '');

        return empty($schemaId) ? null : self::getSchemaDefinition($schemaId);
    }

    /**
     * the parsed definition of the global or custom json schema with the given id, null when it is missing or not valid json
     * @param string $schemaId
     * @return array|null
     */
    private static function getSchemaDefinition(string $schemaId): ?array
    {
        static $schemas = null;
        $schemas ??= array_column(SpiceUIJsonSchemasLoader::getSchemas(), 'schema_definition', 'id');

        $definition = json_decode(html_entity_decode($schemas[$schemaId] ?? ''), true);

        return is_array($definition) ? $definition : null;
    }

    /**
     * the json object or list a column holds, null when it is empty or no valid json object or list
     * @param mixed $value
     * @return array|null
     */
    private static function decodeJson(mixed $value): ?array
    {
        if (!is_string($value) || $value === '') return null;

        $decoded = json_decode(html_entity_decode($value), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * the value with every property its schema flags as sensitive masked, nested objects and lists included
     * @param mixed $value
     * @param array $schema
     * @return mixed
     */
    private static function maskValue(mixed $value, array $schema): mixed
    {
        if (!empty($schema[self::SENSITIVE_KEYWORD]) && is_scalar($value) && $value !== '') {
            return SecurityUtils::maskSensitiveValue((string)$value);
        }

        if (!is_array($value)) return $value;

        foreach (self::getChildSchemas($value, $schema) as $key => $childSchema) {
            $value[$key] = self::maskValue($value[$key], $childSchema);
        }

        return $value;
    }

    /**
     * the written value with every sensitive property that still holds the mask of the stored value set back to the stored value, nested objects and lists included
     * @param mixed $value
     * @param mixed $storedValue
     * @param array $schema
     * @return mixed
     */
    private static function restoreValue(mixed $value, mixed $storedValue, array $schema): mixed
    {
        if (!empty($schema[self::SENSITIVE_KEYWORD]) && is_scalar($value) && is_scalar($storedValue)) {
            return $value === SecurityUtils::maskSensitiveValue((string)$storedValue) ? $storedValue : $value;
        }

        if (!is_array($value) || !is_array($storedValue)) return $value;

        foreach (self::getChildSchemas($value, $schema) as $key => $childSchema) {
            if (array_key_exists($key, $storedValue)) {
                $value[$key] = self::restoreValue($value[$key], $storedValue[$key], $childSchema);
            }
        }

        return $value;
    }

    /**
     * the schemas of the entries of an object or a list that the value holds, keyed like the value
     * @param array $value
     * @param array $schema
     * @return array<string|int, array>
     */
    private static function getChildSchemas(array $value, array $schema): array
    {
        if (array_is_list($value) && is_array($schema['items'] ?? null)) {
            return array_fill_keys(array_keys($value), $schema['items']);
        }

        return array_intersect_key(is_array($schema['properties'] ?? null) ? $schema['properties'] : [], $value);
    }
}
