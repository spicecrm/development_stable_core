<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\interfaces;

use SpiceCRM\modules\KReports\ReportQueryBuilder\Operators\WhereOperatorContext;

/**
 * a family of where operators of the reporter: builds the condition of every operator whose row in syskreportwhereoperators names the class as handlerclass
 */
interface WhereOperatorInterface
{
    /**
     * the condition of the operator of the context, appended to the field expression, e.g. " = 'value'"
     * @param WhereOperatorContext $context
     * @return string
     * @throws \Exception when the condition cannot be built
     */
    public function buildCondition(WhereOperatorContext $context): string;
}
