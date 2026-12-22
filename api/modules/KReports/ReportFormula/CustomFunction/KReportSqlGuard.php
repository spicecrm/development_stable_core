<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFormula\CustomFunction;

use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;

/**
 * guards what a report may read: custom SQL only reads business and custom configuration tables known to the dictionary, and no report reads a field flagged sensitive
 */
class KReportSqlGuard
{
    /**
     * the dictionary content types a report may read in custom SQL: business data and the custom configuration of the installation ('cutom_config' and 'transactiondata' are misspelled values in use)
     */
    private const READABLE_CONTENT_TYPES = ['masterdata', 'transactionaldata', 'transactiondata', 'custom_config', 'cutom_config'];

    /**
     * true for a table the dictionary knows as master or transactional data or custom configuration, no system, config or log table
     * @param string $table
     * @return bool
     */
    public static function isReadableTable(string $table): bool
    {
        $definition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($table);
        if (!$definition || ($definition['sysdictionary_type'] ?? null) === 'system') return false;

        return in_array($definition['sysdictionary_contenttype'] ?? null, self::READABLE_CONTENT_TYPES, true);
    }

    /**
     * true when the field of the table is flagged sensitive in its dictionary definition
     * @param string|null $table
     * @param string $field
     * @return bool
     */
    public static function isSensitiveField(?string $table, string $field): bool
    {
        if (empty($table)) return false;

        return (SpiceDictionary::getInstance()->getDefsByTableName($table)['fields'][$field]['is_sensitive'] ?? 0) == 1;
    }

    /**
     * decodes a stored customsqlfunction: base64 of the rawurlencoded SQL, or the SQL itself when it is not base64
     * @param string $customSql
     * @return string
     */
    public static function decodeCustomSql(string $customSql): string
    {
        $decoded = base64_decode($customSql, true);
        return $decoded === false ? $customSql : rawurldecode($decoded);
    }

    /**
     * the words that end a table reference: a table alias is never one of them
     */
    private const CLAUSE_WORDS = ['on', 'using', 'where', 'group', 'order', 'having', 'limit', 'union', 'join', 'left', 'right', 'inner', 'outer', 'cross', 'natural', 'full', 'straight_join', 'window', 'for', 'into'];

    /**
     * the reasons one custom SQL expression may not run: comments or statement separators, schema-qualified tables,
     * tables that are unknown, system, config, local config or log tables, and sensitive fields of the tables it reads
     * @param string $sql the decoded expression
     * @param string|null $placeholderTable the table {t} stands for, null when it is not known
     * @return string[]
     */
    public static function customSqlViolations(string $sql, ?string $placeholderTable): array
    {
        [$tokens, $violations] = self::tokenize($sql);

        $tables = $placeholderTable ? [$placeholderTable] : [];
        foreach (self::findTableReferences($tokens) as $reference) {
            if ($reference['schema'] !== null) {
                $violations[] = "the table {$reference['schema']}.{$reference['table']} names a schema";
                continue;
            }
            if ($reference['table'] === null) continue;
            if (!self::isReadableTable($reference['table'])) {
                $violations[] = "the table {$reference['table']} may not be read";
                continue;
            }
            $tables[] = $reference['table'];
        }

        $identifiers = array_unique(array_column(array_filter($tokens, fn(array $token): bool => $token['type'] === 'identifier'), 'value'));

        # a system or config table named anywhere else, e.g. in a subquery the references above do not see, is refused as well
        foreach ($identifiers as $identifier) {
            if (!in_array($identifier, $tables, true) && SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($identifier) && !self::isReadableTable($identifier)) {
                $violations[] = "the table $identifier may not be read";
            }
        }

        foreach (array_unique($tables) as $table) {
            foreach (SpiceDictionary::getInstance()->getDefsByTableName($table)['fields'] ?? [] as $fieldName => $fieldDef) {
                if (($fieldDef['is_sensitive'] ?? 0) == 1 && in_array(strtolower($fieldName), $identifiers, true)) {
                    $violations[] = "the field $table.$fieldName is sensitive";
                }
            }
        }

        return array_values(array_unique($violations));
    }

    /**
     * splits an SQL expression into identifiers (lower case, quoting removed), strings, numbers, placeholders like {t} and symbols
     * @param string $sql
     * @return array{0: array<int, array{type: string, value: string}>, 1: string[]} the tokens and the violations found while splitting
     */
    private static function tokenize(string $sql): array
    {
        $tokens = [];
        $violations = [];
        $length = strlen($sql);
        $position = 0;

        while ($position < $length) {
            $rest = substr($sql, $position);

            if (preg_match('/\A\s+/', $rest, $match)) {
                $position += strlen($match[0]);
            } elseif (preg_match('/\A(--|#|\/\*)/', $rest)) {
                $violations[] = 'comments are not allowed';
                $position = $length;
            } elseif ($rest[0] === ';') {
                $violations[] = 'a statement separator ; is not allowed';
                $position++;
            } elseif (preg_match("/\\A'(?:[^'\\\\]|\\\\.|'')*'/s", $rest, $match)) {
                $tokens[] = ['type' => 'string', 'value' => $match[0]];
                $position += strlen($match[0]);
            } elseif ($rest[0] === "'") {
                $violations[] = 'a string is not closed';
                $position = $length;
            } elseif (preg_match('/\A(`[^`]*`|"[^"]*"|\[[^\]]*\])/', $rest, $match)) {
                # quoted identifiers: backticks (MySQL), double quotes (Oracle, PostgreSQL), brackets (MSSQL)
                $tokens[] = ['type' => 'identifier', 'value' => strtolower(substr($match[0], 1, -1))];
                $position += strlen($match[0]);
            } elseif (preg_match('/\A\{[^{}]*\}/', $rest, $match)) {
                $tokens[] = ['type' => 'placeholder', 'value' => $match[0]];
                $position += strlen($match[0]);
            } elseif (preg_match('/\A[0-9]+(\.[0-9]+)?/', $rest, $match)) {
                $tokens[] = ['type' => 'number', 'value' => $match[0]];
                $position += strlen($match[0]);
            } elseif (preg_match('/\A[a-z_][a-z0-9_$]*/i', $rest, $match)) {
                $tokens[] = ['type' => 'identifier', 'value' => strtolower($match[0])];
                $position += strlen($match[0]);
            } else {
                $tokens[] = ['type' => 'symbol', 'value' => $rest[0]];
                $position++;
            }

        }

        return [$tokens, array_values(array_unique($violations))];
    }

    /**
     * the tables an expression reads after FROM and JOIN, including comma separated and parenthesized table lists
     * @param array<int, array{type: string, value: string}> $tokens
     * @return array<int, array{schema: string|null, table: string|null}> table null for a {t} placeholder
     */
    private static function findTableReferences(array $tokens): array
    {
        $references = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if ($tokens[$i]['type'] !== 'identifier' || !in_array($tokens[$i]['value'], ['from', 'join'], true)) continue;

            $j = $i + 1;
            do {
                # a subquery is checked with its own FROM, a parenthesized table list is read through
                while ($j < $count && $tokens[$j]['value'] === '(') $j++;
                if ($j >= $count || ($tokens[$j]['type'] === 'identifier' && $tokens[$j]['value'] === 'select')) break;

                if ($tokens[$j]['type'] === 'placeholder') {
                    $references[] = ['schema' => null, 'table' => null];
                    $j++;
                } elseif ($tokens[$j]['type'] === 'identifier') {
                    $isQualified = ($tokens[$j + 1]['value'] ?? null) === '.' && ($tokens[$j + 2]['type'] ?? null) === 'identifier';
                    $references[] = $isQualified ? ['schema' => $tokens[$j]['value'], 'table' => $tokens[$j + 2]['value']] : ['schema' => null, 'table' => $tokens[$j]['value']];
                    $j += $isQualified ? 3 : 1;
                } else {
                    break;
                }

                # skip closing parentheses and an alias
                while ($j < $count && $tokens[$j]['value'] === ')') $j++;
                if (($tokens[$j]['value'] ?? null) === 'as') $j++;
                if (($tokens[$j]['type'] ?? null) === 'identifier' && !in_array($tokens[$j]['value'], self::CLAUSE_WORDS, true)) $j++;
            } while (($tokens[$j]['value'] ?? null) === ',' && ++$j);
        }

        return $references;
    }

    /**
     * refuses a custom SQL expression that reads a table or field a report may not read
     * @param string $sql the decoded expression
     * @param string|null $placeholderTable the table {t} stands for
     * @return void
     * @throws BadRequestException when the expression reads a system, config, log or unknown table or a sensitive field
     */
    public static function assertCustomSql(string $sql, ?string $placeholderTable): void
    {
        $violations = self::customSqlViolations($sql, $placeholderTable);
        if (!empty($violations)) {
            throw new BadRequestException('The report uses custom SQL that is not allowed: ' . implode('; ', $violations));
        }
    }

    /**
     * refuses a field flagged sensitive
     * @param string|null $table
     * @param string $field
     * @return void
     * @throws BadRequestException when the field is flagged sensitive
     */
    public static function assertNotSensitive(?string $table, string $field): void
    {
        if (self::isSensitiveField($table, $field)) {
            throw new BadRequestException("The report reads the sensitive field $table.$field.");
        }
    }

    /**
     * the reasons the custom SQL of the list fields of a report may not run, one message per column and violation
     * @param array $listFields the list fields of the report
     * @param string|null $rootTable the table of the report module, used for {t} on root fields
     * @return string[]
     */
    public static function listFieldViolations(array $listFields, ?string $rootTable): array
    {
        $errors = [];
        foreach ($listFields as $listField) {
            $listField = (array)$listField;
            if (empty($listField['customsqlfunction'])) continue;

            # {t} is the root table only on a root field, the table of a related field is checked when the query is built
            $placeholderTable = substr_count((string)($listField['path'] ?? ''), '::') === 1 ? $rootTable : null;
            foreach (self::customSqlViolations(self::decodeCustomSql($listField['customsqlfunction']), $placeholderTable) as $violation) {
                $errors[] = ($listField['name'] ?? $listField['fieldid'] ?? '') . ": $violation";
            }
        }

        return array_values(array_unique($errors));
    }
}
