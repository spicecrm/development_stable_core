<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder\Operators;

use SpiceCRM\modules\KReports\interfaces\WhereOperatorInterface;

/**
 * the operators that check for an empty or missing value: is empty, is empty or null, is null, is not empty
 */
class EmptyOperators implements WhereOperatorInterface
{
    /**
     * the condition of the operator of the context, to append to the field expression
     * @param WhereOperatorContext $context
     * @return string
     */
    public function buildCondition(WhereOperatorContext $context): string
    {
        return match ($context->operator) {
            'isempty' => $this->buildIsempty($context),
            'isemptyornull' => $this->buildIsemptyornull($context),
            'isnull' => $this->buildIsnull($context),
            'isnotempty' => $this->buildIsnotempty($context),
        };
    }

    /**
     * the condition of the operator isempty
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildIsempty(WhereOperatorContext $context): string
    {
        # a date column cannot be compared with an empty string, it is empty when it is null
        return $this->isDateField($context) ? ' IS NULL' : ' = \'\'';
    }

    /**
     * the condition of the operator isemptyornull
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildIsemptyornull(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        if ($this->isDateField($context)) return ' IS NULL';

        return ' = \'\' OR ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' IS NULL';
    }

    /**
     * the condition of the operator isnull
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildIsnull(WhereOperatorContext $context): string
    {
        $thisWhereString = '';
        $thisWhereString .= ' IS NULL';

        return $thisWhereString;
    }

    /**
     * the condition of the operator isnotempty
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildIsnotempty(WhereOperatorContext $context): string
    {
        $query = $context->query;
        $fieldname = $context->fieldname;
        $fieldid = $context->fieldid;
        $path = $context->path;
        $customSql = $context->customSql;
        if ($this->isDateField($context)) return ' IS NOT NULL';

        return ' <> \'\' AND ' . $query->getFieldExpression($path, $fieldname, $fieldid, false, '',  $customSql) . ' is not null';
    }

    /**
     * whether the field of the condition is a date or datetime column by its dictionary type, which cannot be compared with an empty string
     * @param WhereOperatorContext $context
     * @return bool
     */
    private function isDateField(WhereOperatorContext $context): bool
    {
        return in_array($context->query->fieldNameMap[$context->fieldid]['type'] ?? '', ['date', 'datetime'], true);
    }
}
