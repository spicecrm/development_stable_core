<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Exceptions;

use Exception;

/**
 * a report formula that could not be calculated for one row, e.g. a division by zero or a value of the wrong type
 */
class FormulaEvaluationException extends Exception
{
}
