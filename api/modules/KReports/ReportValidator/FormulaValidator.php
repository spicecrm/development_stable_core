<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportValidator;

use SpiceCRM\modules\KReports\Exceptions\FormulaUnknownFieldException;
use SpiceCRM\modules\KReports\ReportFormula\Formula\FormulaParser;
use SpiceCRM\modules\KReports\Exceptions\FormulaSyntaxException;

/**
 * checks a report formula against the formula language before the report is saved: syntax, the allowed functions with their number of arguments and the fields it references
 */
class FormulaValidator
{
    /**
     * marks a function that takes any number of arguments
     */
    private const VARIADIC = -1;

    /**
     * the allowed functions as [minimum arguments, maximum arguments]
     */
    private const FUNCTIONS = [
        'if' => [3, 3],
        'round' => [1, 2], 'floor' => [1, 1], 'ceil' => [1, 1], 'abs' => [1, 1],
        'min' => [1, self::VARIADIC], 'max' => [1, self::VARIADIC], 'pow' => [2, 2], 'sqrt' => [1, 1],
        'intdiv' => [2, 2], 'number_format' => [1, 4],
        'substr' => [2, 3], 'strlen' => [1, 1], 'strtoupper' => [1, 1], 'strtolower' => [1, 1], 'ucfirst' => [1, 1],
        'trim' => [1, 2], 'str_replace' => [3, 3], 'str_pad' => [2, 4], 'concat' => [1, self::VARIADIC],
    ];

    /**
     * the allowed functions with their minimum and maximum number of arguments, null for any number
     * @return array<string, array{min: int, max: int|null}>
     */
    public static function getFunctions(): array
    {
        return array_map(fn(array $limits): array => ['min' => $limits[0], 'max' => $limits[1] === self::VARIADIC ? null : $limits[1]], self::FUNCTIONS);
    }

    /**
     * checks that a formula is valid in the formula language and, when the field names are given, that it references only those fields
     * @param string $formula
     * @param string[]|null $fieldNames the names the fields of the report are referenced by, null to leave the references unchecked
     * @return void
     * @throws FormulaSyntaxException when the formula uses syntax, a character or a function outside the language
     * @throws FormulaUnknownFieldException when the formula references a name no field of the report carries
     */
    public function validate(string $formula, ?array $fieldNames = null): void
    {
        $this->checkNode((new FormulaParser())->parse($formula), $fieldNames);
    }

    /**
     * checks a node and its children: function calls against the allowed functions and their argument counts, field references against the field names
     * @param array $node
     * @param string[]|null $fieldNames
     * @return void
     * @throws FormulaSyntaxException when a function is not allowed or called with a wrong number of arguments
     * @throws FormulaUnknownFieldException when a field reference names no field of the report
     */
    private function checkNode(array $node, ?array $fieldNames): void
    {
        if ($node['type'] === 'field' && $fieldNames !== null && !in_array($node['name'], $fieldNames, true)) {
            throw new FormulaUnknownFieldException("the formula references the unknown field '{$node['name']}'");
        }
        if ($node['type'] === 'call') {
            $count = count($node['arguments']);
            [$minimum, $maximum] = self::FUNCTIONS[$node['name']] ?? [null, null];

            if ($minimum === null) {
                throw new FormulaSyntaxException("the function '{$node['name']}' at position {$node['position']} is not allowed");
            }
            if ($count < $minimum || ($maximum !== self::VARIADIC && $count > $maximum)) {
                throw new FormulaSyntaxException("the function '{$node['name']}' at position {$node['position']} is called with $count arguments");
            }
        }

        foreach (FormulaParser::children($node) as $child) {
            $this->checkNode($child, $fieldNames);
        }
    }
}
