<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder\Operators;

use SpiceCRM\modules\KReports\interfaces\WhereOperatorInterface;

/**
 * the operators that match the beginning or a part of a text: starts, not starts, contains, not contains
 */
class TextOperators implements WhereOperatorInterface
{
    /**
     * the condition of the operator of the context, to append to the field expression
     * @param WhereOperatorContext $context
     * @return string
     */
    public function buildCondition(WhereOperatorContext $context): string
    {
        return match ($context->operator) {
            'starts' => $this->buildStarts($context),
            'notstarts' => $this->buildNotstarts($context),
            'contains' => $this->buildContains($context),
            'notcontains' => $this->buildNotcontains($context),
        };
    }

    /**
     * the condition of the operator starts
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildStarts(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        $thisWhereString .= ' LIKE \'' . $value . '%\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator notstarts
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNotstarts(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        $thisWhereString .= ' NOT LIKE \'' . $value . '%\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator contains
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildContains(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        $thisWhereString .= ' LIKE \'%' . $value . '%\'';

        return $thisWhereString;
    }

    /**
     * the condition of the operator notcontains
     * @param WhereOperatorContext $context
     * @return string
     */
    private function buildNotcontains(WhereOperatorContext $context): string
    {
        $value = $context->value;
        $thisWhereString = '';
        $thisWhereString .= ' NOT LIKE \'%' . $value . '%\'';

        return $thisWhereString;
    }
}
