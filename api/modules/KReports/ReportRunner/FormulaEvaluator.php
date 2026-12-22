<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportRunner;

use SpiceCRM\modules\KReports\Exceptions\FormulaEvaluationException;
use SpiceCRM\modules\KReports\Exceptions\FormulaSyntaxException;
use SpiceCRM\modules\KReports\ReportFormula\Formula\FormulaParser;
use Throwable;

/**
 * calculates report formulas without generating or running PHP code
 *
 * A formula is parsed once into an expression tree (see FormulaParser) and evaluated per row. Operators work on the row
 * values exactly like the PHP operators they stand for, so a formula gives the same result as the former eval() did.
 */
class FormulaEvaluator
{
    /**
     * parses a formula of a saved report and replaces its field references by the ids of the report fields they name; the formula was validated when the report was saved, so it is not checked again
     * @param string $formula
     * @param array<string, string> $fieldIds the report field id per reference name
     * @return array the expression tree to pass to evaluate()
     * @throws FormulaSyntaxException when the formula cannot be parsed
     */
    public function compile(string $formula, array $fieldIds): array
    {
        return $this->resolveFields((new FormulaParser())->parse($formula), $fieldIds);
    }

    /**
     * calculates a compiled formula for one row
     * @param array $tree the expression tree from compile()
     * @param array $row the values of the row by report field id
     * @return mixed
     * @throws FormulaEvaluationException when the formula cannot be calculated for this row, e.g. a division by zero
     */
    public function evaluate(array $tree, array $row): mixed
    {
        try {
            return $this->evaluateNode($tree, $row);
        } catch (FormulaEvaluationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new FormulaEvaluationException($e->getMessage(), 0, $e);
        }
    }

    /**
     * replaces the reference names of the field nodes by report field ids; a name without field reads as empty
     * @param array $node
     * @param array<string, string> $fieldIds
     * @return array
     */
    private function resolveFields(array $node, array $fieldIds): array
    {
        if ($node['type'] === 'field') return ['type' => 'field', 'name' => $node['name'], 'id' => $fieldIds[$node['name']] ?? null];

        foreach (['operand', 'left', 'right', 'condition', 'then', 'else'] as $key) {
            if (isset($node[$key])) $node[$key] = $this->resolveFields($node[$key], $fieldIds);
        }
        if ($node['type'] === 'call') {
            $node['arguments'] = array_map(fn(array $argument): array => $this->resolveFields($argument, $fieldIds), $node['arguments']);
        }

        return $node;
    }

    /**
     * calculates one node
     * @param array $node
     * @param array $row
     * @return mixed
     * @throws Throwable when an operation fails, e.g. DivisionByZeroError or TypeError
     */
    private function evaluateNode(array $node, array $row): mixed
    {
        return match ($node['type']) {
            'literal' => $node['value'],
            'field' => $node['id'] === null ? null : ($row[$node['id']] ?? null),
            'unary' => $this->evaluateUnary($node['operator'], $this->evaluateNode($node['operand'], $row)),
            'binary' => $this->evaluateBinary($node, $row),
            'ternary' => $this->evaluateTernary($node, $row),
            'call' => $this->evaluateCall($node, $row),
        };
    }

    /**
     * applies a unary operator
     * @param string $operator
     * @param mixed $value
     * @return mixed
     */
    private function evaluateUnary(string $operator, mixed $value): mixed
    {
        return match ($operator) {
            '!' => !$value,
            '-' => @(-$value),
            '+' => @(+$value),
        };
    }

    /**
     * applies a binary operator; &&, ||, and, or and ?? evaluate their right side only when needed
     * @param array $node
     * @param array $row
     * @return mixed
     * @throws Throwable when the operation fails
     */
    private function evaluateBinary(array $node, array $row): mixed
    {
        $left = $this->evaluateNode($node['left'], $row);

        switch ($node['operator']) {
            case '&&':
            case 'and':
                return $left && $this->evaluateNode($node['right'], $row);
            case '||':
            case 'or':
                return $left || $this->evaluateNode($node['right'], $row);
            case '??':
                return $left ?? $this->evaluateNode($node['right'], $row);
        }

        $right = $this->evaluateNode($node['right'], $row);

        # the warnings PHP raises for e.g. a leading-numeric string were suppressed by the former @eval() as well
        return match ($node['operator']) {
            '+' => @($left + $right),
            '-' => @($left - $right),
            '*' => @($left * $right),
            '/' => @($left / $right),
            '%' => @($left % $right),
            '.' => $left . $right,
            '==' => $left == $right,
            '!=', '<>' => $left != $right,
            '===' => $left === $right,
            '!==' => $left !== $right,
            '<' => $left < $right,
            '<=' => $left <= $right,
            '>' => $left > $right,
            '>=' => $left >= $right,
        };
    }

    /**
     * evaluates condition ? a : b and condition ?: b, only the branch that is taken
     * @param array $node
     * @param array $row
     * @return mixed
     * @throws Throwable when the operation fails
     */
    private function evaluateTernary(array $node, array $row): mixed
    {
        $condition = $this->evaluateNode($node['condition'], $row);

        if ($node['then'] === null) {
            return $condition ?: $this->evaluateNode($node['else'], $row);
        }

        return $condition ? $this->evaluateNode($node['then'], $row) : $this->evaluateNode($node['else'], $row);
    }

    /**
     * calls a function of the formula language; if() evaluates only the branch that is taken
     * @param array $node
     * @param array $row
     * @return mixed
     * @throws Throwable when the function fails
     */
    private function evaluateCall(array $node, array $row): mixed
    {
        if ($node['name'] === 'if') {
            $condition = $this->evaluateNode($node['arguments'][0], $row);

            return $this->evaluateNode($node['arguments'][$condition ? 1 : 2], $row);
        }

        $arguments = array_map(fn(array $argument): mixed => $this->evaluateNode($argument, $row), $node['arguments']);

        return $this->callFunction($node['name'], $arguments);
    }

    /**
     * runs one of the functions of the formula language, the string functions multibyte-safe; any other name fails with an UnhandledMatchError
     * @param string $name
     * @param array $arguments
     * @return mixed
     * @throws Throwable when the function fails, e.g. on a value of the wrong type
     */
    private function callFunction(string $name, array $arguments): mixed
    {
        return match ($name) {
            'round' => @round(...$arguments),
            'floor' => @floor(...$arguments),
            'ceil' => @ceil(...$arguments),
            'abs' => @abs(...$arguments),
            'min' => @min(...$arguments),
            'max' => @max(...$arguments),
            'pow' => @pow(...$arguments),
            'sqrt' => @sqrt(...$arguments),
            'intdiv' => @intdiv(...$arguments),
            'number_format' => @number_format(...$arguments),
            'substr' => @mb_substr(...$arguments),
            'strlen' => @mb_strlen(...$arguments),
            'strtoupper' => @mb_strtoupper(...$arguments),
            'strtolower' => @mb_strtolower(...$arguments),
            'ucfirst' => @(mb_strtoupper(mb_substr((string)$arguments[0], 0, 1)) . mb_substr((string)$arguments[0], 1)),
            'trim' => @trim(...$arguments),
            'str_replace' => @str_replace(...$arguments),
            'str_pad' => $this->padString(...$arguments),
            'concat' => implode('', array_map(fn(mixed $value): string => (string)$value, $arguments)),
        };
    }

    /**
     * str_pad() counting characters instead of bytes; the pad type is one of the STR_PAD_* constants as in str_pad()
     * @param mixed $value
     * @param mixed $length
     * @param mixed $padString
     * @param mixed $padType
     * @return string
     * @throws Throwable when the pad string is empty or the length is not numeric
     */
    private function padString(mixed $value, mixed $length, mixed $padString = ' ', mixed $padType = STR_PAD_RIGHT): string
    {
        $value = (string)$value;
        $padString = (string)$padString;
        $missing = (int)$length - mb_strlen($value);

        if ($padString === '') {
            throw new FormulaEvaluationException('the pad string of str_pad is empty');
        }
        if ($missing <= 0) return $value;

        $pad = fn(int $count): string => mb_substr(str_repeat($padString, (int)ceil($count / mb_strlen($padString))), 0, $count);

        return match ((int)$padType) {
            STR_PAD_LEFT => $pad($missing) . $value,
            STR_PAD_BOTH => $pad(intdiv($missing, 2)) . $value . $pad($missing - intdiv($missing, 2)),
            default => $value . $pad($missing),
        };
    }
}
