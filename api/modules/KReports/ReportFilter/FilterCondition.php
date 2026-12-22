<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFilter;

/**
 * one runtime filter of a report: a field, named by its path or its field id, an operator and raw values as the database holds them
 */
class FilterCondition
{
    /**
     * where the filter comes from: definition, override, saved, interaction or context
     */
    public readonly string $source;

    /**
     * the path of the field, e.g. root:Accounts::field:industry, which identifies it in every report
     */
    public readonly ?string $path;

    /**
     * the id of the field inside one report
     */
    public readonly ?string $fieldid;

    /**
     * the where operator, e.g. equals
     */
    public readonly string $operator;

    /**
     * the value in database format, e.g. an enum key or 2026-11-30
     */
    public readonly mixed $value;

    /**
     * the upper value of a range in database format
     */
    public readonly mixed $valueto;

    /**
     * whether the filter is skipped when the report does not list its field, e.g. a filter a dashboard passes to all its dashlets
     */
    public readonly bool $optional;

    /**
     * keeps the filter
     * @param string $source definition, override, saved, interaction or context
     * @param array{path?: string|null, fieldid?: string|null, operator: string, value?: mixed, valueto?: mixed, optional?: bool} $filter
     */
    public function __construct(string $source, array $filter)
    {
        $this->source = $source;
        $this->path = $filter['path'] ?? null;
        $this->fieldid = $filter['fieldid'] ?? null;
        $this->operator = (string)$filter['operator'];
        $this->value = $filter['value'] ?? '';
        $this->valueto = $filter['valueto'] ?? '';
        $this->optional = filter_var($filter['optional'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}
