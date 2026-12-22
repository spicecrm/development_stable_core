<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFilter;

use SpiceCRM\modules\KReports\KReport;


/**
 * the dimensions of a report a click can filter by, and the interaction key of a row: the raw values of its dimensions by field path
 */
class InteractionKeys
{
    /**
     * the list fields of the report a filter can be built from: fields with a path that are not aggregated, have no custom SQL, fixed value or formula, and in a grouped report only the grouped fields
     * @param KReport $report
     * @param string[]|null $fieldIds only these fields, in this order; all list fields when null
     * @return array<int, array{fieldid: string, path: string, name: string}>
     */
    public static function getDimensions(KReport $report, ?array $fieldIds = null): array
    {
        $isGrouped = !empty(array_filter($report->getListFields(), fn(array $field): bool => ($field['groupby'] ?? '') == 'yes'));
        $fields = $fieldIds === null ? $report->getListFields() : array_filter(array_map(fn(string $fieldId): ?array => $report->getListField($fieldId), $fieldIds));

        $dimensions = [];
        foreach ($fields as $field) {
            if (!self::isDimension($field, $isGrouped)) continue;
            $dimensions[] = ['fieldid' => (string)$field['fieldid'], 'path' => (string)$field['path'], 'name' => (string)($field['name'] ?? '')];
        }
        return $dimensions;
    }

    /**
     * the interaction key of a row: the raw value of every dimension by its field path
     * @param array<int, array{fieldid: string, path: string}> $dimensions
     * @param array $row a row of the report as read from the database, by field id
     * @return array<string, mixed>
     */
    public static function getKey(array $dimensions, array $row): array
    {
        $key = [];
        foreach ($dimensions as $dimension) {
            $key[$dimension['path']] = $row[$dimension['fieldid']] ?? null;
        }
        return $key;
    }

    /**
     * the runtime filters that select the rows of an interaction key: equals per field path, isempty for an empty value
     * @param array<string, mixed> $key the raw values by field path
     * @return array<int, array{path: string, operator: string, value: mixed}>
     */
    public static function toFilters(array $key): array
    {
        $filters = [];
        foreach ($key as $path => $value) {
            $filters[] = ['path' => (string)$path, 'operator' => $value === null || $value === '' ? 'isempty' : 'equals', 'value' => $value ?? ''];
        }
        return $filters;
    }

    /**
     * whether a list field can be filtered by its raw value
     * @param array $field
     * @param bool $isGrouped whether the report groups its rows
     * @return bool
     */
    private static function isDimension(array $field, bool $isGrouped): bool
    {
        if (empty($field['path']) || !in_array($field['sqlfunction'] ?? '', ['', '-'], true)) return false;
        if (!empty($field['customsqlfunction']) || !empty($field['fixedvalue']) || !empty($field['formulavalue'])) return false;
        return !$isGrouped || ($field['groupby'] ?? '') == 'yes';
    }
}
