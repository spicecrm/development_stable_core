<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFormula\Formula;

use SpiceCRM\modules\KReports\Exceptions\FormulaSyntaxException;

/**
 * parses the tokens of a report formula into an expression tree, with the operator precedence of PHP
 *
 * A node is an array with a type: literal (value), field (name), unary (operator, operand), binary (operator, left,
 * right), ternary (condition, then - null for the short form a ?: b -, else) or call (name, arguments).
 */
class FormulaParser
{
    /**
     * the operator levels, lowest precedence first: a list of binary operators, or the ternary or ?? level
     */
    private const LEVELS = [
        ['or'],
        ['and'],
        'ternary',
        'coalesce',
        ['||'],
        ['&&'],
        ['==', '!=', '===', '!==', '<>'],
        ['<', '<=', '>', '>='],
        ['.'],
        ['+', '-'],
        ['*', '/', '%'],
    ];

    /**
     * the binary operators of the formula language, lowest precedence first, and the unary, ternary and null coalescing ones
     * @return array{binary: string[][], unary: string[], ternary: string[], coalesce: string}
     */
    public static function getOperators(): array
    {
        return [
            'binary' => array_values(array_filter(self::LEVELS, 'is_array')),
            'unary' => ['!', 'not', '-', '+'],
            'ternary' => ['a ? b : c', 'a ?: b'],
            'coalesce' => 'a ?? b',
        ];
    }

    /**
     * the tokens of the formula being parsed
     * @var array<int, array{type: string, value: string|int|float, position: int}>
     */
    private array $tokens = [];

    /**
     * the index of the current token
     */
    private int $current = 0;

    /**
     * parses a formula into its expression tree
     * @param string $formula
     * @return array the root node
     * @throws FormulaSyntaxException when the formula is empty or not valid in the formula language
     */
    public function parse(string $formula): array
    {
        $this->tokens = (new FormulaTokenizer())->tokenize($formula);
        $this->current = 0;

        if ($this->peek()['type'] === 'end') {
            throw new FormulaSyntaxException('the formula is empty');
        }

        $tree = $this->parseLevel(0);

        if ($this->peek()['type'] !== 'end') {
            $token = $this->peek();
            throw new FormulaSyntaxException("unexpected '{$token['value']}' at position {$token['position']}");
        }

        return $tree;
    }

    /**
     * parses the operators of one level and everything that binds stronger
     * @param int $level index in LEVELS
     * @return array
     * @throws FormulaSyntaxException
     */
    private function parseLevel(int $level): array
    {
        if ($level >= count(self::LEVELS)) return $this->parseUnary();
        if (self::LEVELS[$level] === 'ternary') return $this->parseTernary($level);
        if (self::LEVELS[$level] === 'coalesce') return $this->parseCoalesce($level);

        $left = $this->parseLevel($level + 1);
        while ($this->isOperator(self::LEVELS[$level])) {
            $operator = strtolower($this->next()['value']);
            $left = ['type' => 'binary', 'operator' => $operator, 'left' => $left, 'right' => $this->parseLevel($level + 1)];
        }

        return $left;
    }

    /**
     * parses condition ? a : b and the short form condition ?: b, right associative
     * @param int $level index of the ternary level in LEVELS
     * @return array
     * @throws FormulaSyntaxException
     */
    private function parseTernary(int $level): array
    {
        $condition = $this->parseLevel($level + 1);
        if (!$this->isOperator(['?'])) return $condition;

        $this->next();
        $then = $this->isOperator([':']) ? null : $this->parseTernary($level);
        $this->expect(':');

        return ['type' => 'ternary', 'condition' => $condition, 'then' => $then, 'else' => $this->parseTernary($level)];
    }

    /**
     * parses a ?? b, right associative
     * @param int $level index of the ?? level in LEVELS
     * @return array
     * @throws FormulaSyntaxException
     */
    private function parseCoalesce(int $level): array
    {
        $left = $this->parseLevel($level + 1);
        if (!$this->isOperator(['??'])) return $left;

        $this->next();

        return ['type' => 'binary', 'operator' => '??', 'left' => $left, 'right' => $this->parseCoalesce($level)];
    }

    /**
     * parses the unary operators !, not, - and +
     * @return array
     * @throws FormulaSyntaxException
     */
    private function parseUnary(): array
    {
        if ($this->isOperator(['!', 'not', '-', '+'])) {
            $operator = strtolower($this->next()['value']);

            return ['type' => 'unary', 'operator' => $operator === 'not' ? '!' : $operator, 'operand' => $this->parseUnary()];
        }

        return $this->parsePrimary();
    }

    /**
     * parses a number, a string, a field reference, true/false/null, a function call or an expression in parentheses
     * @return array
     * @throws FormulaSyntaxException
     */
    private function parsePrimary(): array
    {
        $token = $this->next();

        switch ($token['type']) {
            case 'number':
            case 'string':
                return ['type' => 'literal', 'value' => $token['value']];
            case 'field':
                return ['type' => 'field', 'name' => $token['value']];
            case 'identifier':
                return $this->parseIdentifier($token);
            case 'symbol':
                if ($token['value'] === '(') {
                    $expression = $this->parseLevel(0);
                    $this->expect(')');

                    return $expression;
                }
        }

        $found = $token['type'] === 'end' ? 'end of the formula' : "'{$token['value']}'";
        throw new FormulaSyntaxException("unexpected $found at position {$token['position']}");
    }

    /**
     * parses a keyword constant or a function call
     * @param array{type: string, value: string, position: int} $token
     * @return array
     * @throws FormulaSyntaxException when the identifier is neither a constant nor followed by an argument list
     */
    private function parseIdentifier(array $token): array
    {
        $name = strtolower($token['value']);
        $constants = ['true' => true, 'false' => false, 'null' => null];

        if (array_key_exists($name, $constants)) {
            return ['type' => 'literal', 'value' => $constants[$name]];
        }

        if (!$this->isOperator(['('])) {
            throw new FormulaSyntaxException("'{$token['value']}' at position {$token['position']} is no function call");
        }

        $this->next();
        $arguments = [];
        if (!$this->isOperator([')'])) {
            do {
                $arguments[] = $this->parseLevel(0);
            } while ($this->isOperator([',']) && $this->next());
        }
        $this->expect(')');

        return ['type' => 'call', 'name' => $name, 'arguments' => $arguments, 'position' => $token['position']];
    }

    /**
     * whether the current token is one of the given operators; the keywords and, or and not count as operators
     * @param string[] $operators
     * @return bool
     */
    private function isOperator(array $operators): bool
    {
        $token = $this->peek();
        if ($token['type'] === 'symbol') return in_array($token['value'], $operators, true);
        if ($token['type'] === 'identifier') return in_array(strtolower($token['value']), $operators, true);

        return false;
    }

    /**
     * consumes the current token, which has to be the given symbol
     * @param string $symbol
     * @return void
     * @throws FormulaSyntaxException when another token follows
     */
    private function expect(string $symbol): void
    {
        $token = $this->next();
        if ($token['type'] !== 'symbol' || $token['value'] !== $symbol) {
            throw new FormulaSyntaxException("expected '$symbol' at position {$token['position']}");
        }
    }

    /**
     * the current token
     * @return array{type: string, value: string|int|float, position: int}
     */
    private function peek(): array
    {
        return $this->tokens[$this->current];
    }

    /**
     * consumes the current token; the end token is never passed
     * @return array{type: string, value: string|int|float, position: int}
     */
    private function next(): array
    {
        $token = $this->tokens[$this->current];
        if ($token['type'] !== 'end') $this->current++;

        return $token;
    }

    /**
     * the direct child nodes of a node of an expression tree
     * @param array $node
     * @return array[]
     */
    public static function children(array $node): array
    {
        $children = array_values(array_filter([$node['operand'] ?? null, $node['left'] ?? null, $node['right'] ?? null, $node['condition'] ?? null, $node['then'] ?? null, $node['else'] ?? null]));

        return $node['type'] === 'call' ? array_merge($children, $node['arguments']) : $children;
    }
}
