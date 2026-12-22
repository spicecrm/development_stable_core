<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Exceptions;

use Exception;

/**
 * a report formula that is not allowed: it uses syntax, a character or a function outside the formula language
 */
class FormulaSyntaxException extends Exception
{
}
