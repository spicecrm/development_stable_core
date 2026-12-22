<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFormula\Formula;

use SpiceCRM\modules\KReports\interfaces\AiCapabilityInterface;
use SpiceCRM\modules\KReports\ReportValidator\FormulaValidator;

/**
 * describes the formula columns of a report to the AI report agent, with the operators and functions of the formula language
 */
class FormulaAiCapability implements AiCapabilityInterface
{
    /**
     * formulas: the formula columns
     * @return string
     */
    public static function getId(): string
    {
        return 'formulas';
    }

    /**
     * how a formula column is configured, with the operators and functions the formula language allows
     * @return array{area: string, instructions: string, available: array{operators: array, functions: array<string, array{min: int, max: int|null}>}}
     */
    public function getAiCapability(): array
    {
        return [
            'area' => 'listfields[].formulavalue',
            'instructions' => 'A formula column calculates its value after the query from other columns of the same row. It is a listfields entry with path, displaypath and fieldname empty, sqlfunction "-" and the formula in formulavalue as plain text. Another column is referenced as {name}, where name is the assigntovalue of that column, so give every column a formula uses a short unique assigntovalue (letters, digits and _). Formulas run in the order of formulasequence (1, 2, ...), so a formula that uses the result of another formula needs the higher sequence. Strings are written in single or double quotes, true, false and null are constants. Only the operators and functions listed are allowed, a report with any other is refused when it is saved. A formula column cannot be sorted and cannot be grouped by; sort or group on a column calculated in SQL instead.',
            'available' => ['operators' => FormulaParser::getOperators(), 'functions' => FormulaValidator::getFunctions()],
        ];
    }
}
