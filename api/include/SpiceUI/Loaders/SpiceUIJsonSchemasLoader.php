<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceUI\Loaders;

use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

class SpiceUIJsonSchemasLoader
{

    /**
     * get all JSON schemas merged from sysjsonschemas (scope g) and syscustomjsonschemas (scope c)
     */
    public static function getSchemas(): array
    {
        $db = DBManagerFactory::getInstance();
        $schemas = [];

        $res = $db->query("SELECT sysjsonschemas.*, 'g' AS scope FROM sysjsonschemas");
        while ($row = $db->fetchByAssoc($res)) {
            $schemas[] = $row;
        }

        $res = $db->query("SELECT syscustomjsonschemas.*, 'c' AS scope FROM syscustomjsonschemas");
        while ($row = $db->fetchByAssoc($res)) {
            $schemas[] = $row;
        }

        return $schemas;
    }

    /**
     * the parsed definition of a JSON schema defined in the system, a custom schema wins over a global one with the same id
     * @param string $schemaId
     * @return object|null null when the schema does not exist or is not valid JSON
     * @throws \Exception when the schema cannot be read from the database
     */
    public static function getSchemaDefinition(string $schemaId): ?object
    {
        $db = DBManagerFactory::getInstance();
        $quotedId = $db->quote($schemaId);
        $definition = $db->getOne("SELECT schema_definition FROM syscustomjsonschemas WHERE id = '$quotedId'")
            ?: $db->getOne("SELECT schema_definition FROM sysjsonschemas WHERE id = '$quotedId'");

        $schema = !empty($definition) ? json_decode($definition) ?? json_decode(html_entity_decode($definition)) : null;
        return is_object($schema) ? $schema : null;
    }

    /**
     * the object schema as a role sees it, the same way system-json-object renders it: hidden properties are left out, displayed ones are marked readOnly and never required
     * @param object $schema
     * @param string $role a role the schema does not define sees nothing
     * @return object the schema itself without a role or when the schema defines none
     */
    public static function filterByRole(object $schema, string $role): object
    {
        $roles = $schema->{'x-roles'} ?? null;
        if ($role === '' || !is_array($roles) || !$roles) return $schema;

        $access = [];
        foreach ($roles as $candidate) {
            if (($candidate->name ?? '') === $role) $access = (array)($candidate->access ?? []);
        }

        return self::reduceObject($schema, $access, $access['*'] ?? 'none');
    }

    /**
     * whether a property is a section, an object with fields of its own rather than an address or a relate value
     * @param object $definition
     * @return bool
     */
    public static function isSection(object $definition): bool
    {
        return ($definition->type ?? '') === 'object' && !in_array($definition->format ?? '', ['relate', 'address'], true);
    }

    /**
     * whether a property is a table, a list of rows with fields of their own
     * @param object $definition
     * @return bool
     */
    public static function isTable(object $definition): bool
    {
        return ($definition->type ?? '') === 'array' && ($definition->items->type ?? '') === 'object';
    }

    /**
     * the object schema with its properties reduced to the access of a role, only editable ones stay required
     * @param object $schema
     * @param array<string, string> $access the access of the role per scope
     * @param string $inherited the access of the properties without a scope of their own
     * @return object
     */
    private static function reduceObject(object $schema, array $access, string $inherited): object
    {
        $properties = [];
        foreach ((array)($schema->properties ?? []) as $name => $definition) {
            $visible = self::reduceProperty($definition, $access, $inherited);
            if ($visible) $properties[$name] = $visible;
        }

        $reduced = clone $schema;
        $reduced->properties = (object)$properties;
        $reduced->required = array_values(array_filter($schema->required ?? [], fn(string $name): bool => isset($properties[$name]) && self::isEditable($properties[$name])));

        return $reduced;
    }

    /**
     * a property reduced to the access of a role: a section or table is shown while one of its fields is, the rows of a table the role may not edit itself are fixed
     * @param object $definition
     * @param array<string, string> $access
     * @param string $inherited
     * @return object|null null when the property is hidden
     */
    private static function reduceProperty(object $definition, array $access, string $inherited): ?object
    {
        $ownAccess = self::getOwnAccess($definition, $access, $inherited);

        if (self::isSection($definition)) {
            $section = self::reduceObject($definition, $access, $ownAccess);
            return (array)$section->properties ? $section : null;
        }

        $reduced = clone $definition;
        if (self::isTable($definition)) {
            $reduced->items = self::reduceObject($definition->items, $access, $ownAccess);
            $columns = (array)$reduced->items->properties;
            if (!$columns) return null;

            $hasEditableColumn = (bool)array_filter($columns, fn(object $column): bool => self::isEditable($column));
            if ($hasEditableColumn && $ownAccess === 'edit') return $reduced;

            # a role that cannot add rows cannot be asked for a number of them
            unset($reduced->minItems);
            $reduced->{$hasEditableColumn ? 'x-fixed-rows' : 'readOnly'} = true;
            return $reduced;
        }

        if ($ownAccess === 'none') return null;
        if ($ownAccess === 'display') {
            unset($reduced->minItems);
            $reduced->readOnly = true;
        }

        return $reduced;
    }

    /**
     * the access of a role to a property: the highest one of the scopes of the property, the inherited one without a scope
     * @param object $definition
     * @param array<string, string> $access
     * @param string $inherited
     * @return string edit, display or none
     */
    private static function getOwnAccess(object $definition, array $access, string $inherited): string
    {
        $scopes = is_array($definition->{'x-scope'} ?? null) ? $definition->{'x-scope'} : [];
        if (!$scopes) return $inherited;

        $granted = array_map(fn(string $scope): string => $access[$scope] ?? 'none', $scopes);
        if (in_array('edit', $granted, true)) return 'edit';

        return in_array('display', $granted, true) ? 'display' : 'none';
    }

    /**
     * whether a property can be edited, a section when one of its fields can
     * @param object $definition
     * @return bool
     */
    private static function isEditable(object $definition): bool
    {
        if (!self::isSection($definition)) return ($definition->readOnly ?? false) !== true;

        return (bool)array_filter((array)($definition->properties ?? []), fn(object $property): bool => self::isEditable($property));
    }

}
