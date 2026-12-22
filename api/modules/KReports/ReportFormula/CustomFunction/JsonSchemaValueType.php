<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFormula\CustomFunction;

use SpiceCRM\includes\SpiceUI\Loaders\SpiceUIJsonSchemasLoader;

/**
 * the report field type of a value read at a JSON path, taken from the property of the JSON schema the path points to
 */
class JsonSchemaValueType
{
    /**
     * the report type of the property at the path and, for a property with a domain validation, the name of the validation; null when the schema or the property is unknown
     * @param string $schemaId the id of the JSON schema
     * @param string $path the JSON path as the user entered it, e.g. reason, address.city or items[0].name
     * @return array{type: string, options?: string}|null
     * @throws \Exception when the schema cannot be read from the database
     */
    public static function resolve(string $schemaId, string $path): ?array
    {
        $jsonPath = PrebuiltFunctionExpression::toJsonPath($path);
        if ($schemaId === '' || $jsonPath === null) return null;

        $schema = SpiceUIJsonSchemasLoader::getSchemaDefinition($schemaId);
        $property = $schema ? self::findProperty($schema, substr($jsonPath, 2)) : null;
        return $property ? self::toReportType($property) : null;
    }

    /**
     * the schema of the property at the path, following the items of arrays for an index; null when a segment is not defined
     * @param object $schema
     * @param string $path the path without the leading $.
     * @return object|null
     */
    private static function findProperty(object $schema, string $path): ?object
    {
        $node = $schema;
        foreach (explode('.', $path) as $segment) {
            preg_match('/^([^\[]+)((\[\d+\])*)$/', $segment, $parts);
            $node = self::getProperties($node)[$parts[1] ?? ''] ?? null;
            for ($index = substr_count($parts[2] ?? '', '['); $node && $index > 0; $index--) {
                $node = is_object($node->items ?? null) ? $node->items : null;
            }
            if (!is_object($node)) return null;
        }
        return $node;
    }

    /**
     * the properties of an object schema, including the ones of its oneOf variants
     * @param object $node
     * @return array<string, object>
     */
    private static function getProperties(object $node): array
    {
        $properties = is_object($node->properties ?? null) ? (array)$node->properties : [];
        foreach (is_array($node->oneOf ?? null) ? $node->oneOf : [] as $variant) {
            if (is_object($variant->properties ?? null)) $properties += (array)$variant->properties;
        }
        return $properties;
    }

    /**
     * the report type of a property: int, float, bool, date, datetime, enum with the domain validation as options, else text
     * @param object $property
     * @return array{type: string, options?: string}
     */
    private static function toReportType(object $property): array
    {
        $validation = $property->{'x-domainvalidation'} ?? '';
        if (is_string($validation) && $validation !== '') return ['type' => 'enum', 'options' => $validation];

        return ['type' => match ($property->type ?? '') {
            'integer' => 'int',
            'number' => 'float',
            'boolean' => 'bool',
            'string' => match ($property->format ?? '') {
                'date' => 'date',
                'date-time' => 'datetime',
                default => 'text',
            },
            default => 'text',
        }];
    }
}
