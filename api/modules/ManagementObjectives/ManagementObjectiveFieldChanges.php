<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\ManagementObjectives;

/**
 * compares the values of a bean with the values it was loaded with, numbers by their value
 */
trait ManagementObjectiveFieldChanges
{
    /**
     * true when the field differs from the value the bean was loaded with; on a new bean when it has a value
     * @param string $field
     * @return bool
     */
    protected function isFieldChanged(string $field): bool
    {
        $before = $this->fetched_row[$field] ?? null;
        $after = $this->{$field} ?? null;
        if (self::isEmptyValue($before) || self::isEmptyValue($after)) {
            return self::isEmptyValue($before) !== self::isEmptyValue($after);
        }

        if (is_numeric($before) && is_numeric($after)) return (float)$before != (float)$after;
        return (string)$before !== (string)$after;
    }

    /**
     * the names of the given fields that differ from the values the bean was loaded with
     * @param string[] $fields
     * @return string[]
     */
    protected function getChangedFields(array $fields): array
    {
        return array_values(array_filter($fields, fn(string $field): bool => $this->isFieldChanged($field)));
    }

    /**
     * true for null and the empty string only, so "0" counts as a value
     * @param mixed $value
     * @return bool
     */
    public static function isEmptyValue(mixed $value): bool
    {
        return $value === null || $value === '';
    }
}
