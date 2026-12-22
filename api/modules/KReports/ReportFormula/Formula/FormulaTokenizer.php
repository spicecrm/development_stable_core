<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFormula\Formula;

use SpiceCRM\modules\KReports\Exceptions\FormulaSyntaxException;

/**
 * splits a report formula into tokens; anything outside the formula language is refused
 */
class FormulaTokenizer
{
    /**
     * the operators and punctuation of the formula language, longest first so that e.g. === is not read as == and =
     */
    private const SYMBOLS = ['===', '!==', '==', '!=', '<>', '<=', '>=', '&&', '||', '??', '<', '>', '+', '-', '*', '/', '%', '.', '!', '?', ':', '(', ')', ','];

    /**
     * splits the formula into tokens, ending with one token of type end
     * @param string $formula
     * @return array<int, array{type: string, value: string|int|float, position: int}>
     * @throws FormulaSyntaxException when the formula holds a character or a construct outside the formula language
     */
    public function tokenize(string $formula): array
    {
        $tokens = [];
        $length = strlen($formula);
        $position = 0;

        while ($position < $length) {
            $character = $formula[$position];

            if (ctype_space($character)) {
                $position++;
                continue;
            }

            if ($character === '{') {
                $tokens[] = $this->readField($formula, $position);
            } elseif ($character === '\'' || $character === '"') {
                $tokens[] = $this->readString($formula, $position);
            } elseif (ctype_digit($character)) {
                $tokens[] = $this->readNumber($formula, $position);
            } elseif (ctype_alpha($character) || $character === '_') {
                $tokens[] = $this->readIdentifier($formula, $position);
            } else {
                $tokens[] = $this->readSymbol($formula, $position);
            }

            $position = $tokens[count($tokens) - 1]['end'];
        }

        $tokens[] = ['type' => 'end', 'value' => '', 'position' => $length, 'end' => $length];

        return array_map(fn(array $token): array => ['type' => $token['type'], 'value' => $token['value'], 'position' => $token['position']], $tokens);
    }

    /**
     * reads a field reference {name}
     * @param string $formula
     * @param int $start
     * @return array{type: string, value: string, position: int, end: int}
     * @throws FormulaSyntaxException when the reference is not closed or empty
     */
    private function readField(string $formula, int $start): array
    {
        $close = strpos($formula, '}', $start + 1);
        $name = $close === false ? '' : trim(substr($formula, $start + 1, $close - $start - 1));

        if ($close === false || $name === '' || str_contains($name, '{')) {
            throw new FormulaSyntaxException("invalid field reference at position $start");
        }

        return ['type' => 'field', 'value' => $name, 'position' => $start, 'end' => $close + 1];
    }

    /**
     * reads a string in single or double quotes, with the escapes \\, \' and \" and, in double quotes, \n and \t
     * @param string $formula
     * @param int $start
     * @return array{type: string, value: string, position: int, end: int}
     * @throws FormulaSyntaxException when the string is not closed
     */
    private function readString(string $formula, int $start): array
    {
        $quote = $formula[$start];
        $value = '';
        $position = $start + 1;
        $length = strlen($formula);

        while ($position < $length && $formula[$position] !== $quote) {
            if ($formula[$position] === '\\' && $position + 1 < $length) {
                $value .= $this->unescape($formula[$position + 1], $quote);
                $position += 2;
                continue;
            }
            $value .= $formula[$position++];
        }

        if ($position >= $length) {
            throw new FormulaSyntaxException("string not closed, starting at position $start");
        }

        return ['type' => 'string', 'value' => $value, 'position' => $start, 'end' => $position + 1];
    }

    /**
     * the character an escape sequence stands for; unknown sequences keep their backslash, as in PHP
     * @param string $character the character after the backslash
     * @param string $quote the quote the string is enclosed in
     * @return string
     */
    private function unescape(string $character, string $quote): string
    {
        if ($character === '\\' || $character === $quote) return $character;
        if ($quote === '"' && $character === 'n') return "\n";
        if ($quote === '"' && $character === 't') return "\t";

        return '\\' . $character;
    }

    /**
     * reads an integer or a decimal number, optionally with an exponent
     * @param string $formula
     * @param int $start
     * @return array{type: string, value: int|float, position: int, end: int}
     */
    private function readNumber(string $formula, int $start): array
    {
        preg_match('/\d+(\.\d+)?([eE][+-]?\d+)?/A', $formula, $match, 0, $start);
        $text = $match[0];
        $value = (str_contains($text, '.') || stripos($text, 'e') !== false) ? (float)$text : (int)$text;

        return ['type' => 'number', 'value' => $value, 'position' => $start, 'end' => $start + strlen($text)];
    }

    /**
     * reads a function name or a keyword (true, false, null, and, or, not)
     * @param string $formula
     * @param int $start
     * @return array{type: string, value: string, position: int, end: int}
     */
    private function readIdentifier(string $formula, int $start): array
    {
        preg_match('/[A-Za-z_][A-Za-z0-9_]*/A', $formula, $match, 0, $start);

        return ['type' => 'identifier', 'value' => $match[0], 'position' => $start, 'end' => $start + strlen($match[0])];
    }

    /**
     * reads an operator or a punctuation character
     * @param string $formula
     * @param int $start
     * @return array{type: string, value: string, position: int, end: int}
     * @throws FormulaSyntaxException when the character is not part of the formula language, e.g. $, ; or `
     */
    private function readSymbol(string $formula, int $start): array
    {
        foreach (self::SYMBOLS as $symbol) {
            if (substr_compare($formula, $symbol, $start, strlen($symbol)) === 0) {
                return ['type' => 'symbol', 'value' => $symbol, 'position' => $start, 'end' => $start + strlen($symbol)];
            }
        }

        throw new FormulaSyntaxException("character '{$formula[$start]}' at position $start is not allowed");
    }
}
