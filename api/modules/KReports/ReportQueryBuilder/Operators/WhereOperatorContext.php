<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder\Operators;

use SpiceCRM\modules\KReports\ReportQueryBuilder\ReportQuery;

/**
 * one where condition as an operator builds it: the query with its field helpers, the field and the values, already escaped or cast
 */
class WhereOperatorContext
{
    /**
     * the query the condition belongs to
     */
    public readonly ReportQuery $query;

    /**
     * the operator of the condition
     */
    public readonly string $operator;

    /**
     * the name of the field
     */
    public readonly ?string $fieldname;

    /**
     * the id of the field
     */
    public readonly ?string $fieldid;

    /**
     * the path of the table of the field
     */
    public readonly ?string $path;

    /**
     * the value, escaped for a quoted SQL literal or cast to a number
     */
    public readonly mixed $value;

    /**
     * the upper value of a range, escaped or cast like the value
     */
    public readonly mixed $valueto;

    /**
     * the value as the condition held it, for the grouping lookups
     */
    public readonly mixed $rawValue;

    /**
     * the upper value as the condition held it
     */
    public readonly mixed $rawValueto;

    /**
     * the base64 encoded custom SQL of the condition
     */
    public readonly ?string $customSql;

    /**
     * keeps the query and the condition
     * @param ReportQuery $query
     * @param array{operator: string, fieldname: string|null, fieldid: string|null, path: string|null, value: mixed, valueto: mixed, rawValue: mixed, rawValueto: mixed, customSql: string|null} $condition
     */
    public function __construct(ReportQuery $query, array $condition)
    {
        $this->query = $query;
        $this->operator = $condition['operator'];
        $this->fieldname = $condition['fieldname'];
        $this->fieldid = $condition['fieldid'];
        $this->path = $condition['path'];
        $this->value = $condition['value'];
        $this->valueto = $condition['valueto'];
        $this->rawValue = $condition['rawValue'];
        $this->rawValueto = $condition['rawValueto'];
        $this->customSql = $condition['customSql'];
    }
}
