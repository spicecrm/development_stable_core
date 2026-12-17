<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports;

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
     * the reasons one custom SQL expression may not run: tables that are unknown, system, config, local config or log tables, and sensitive fields of the tables it reads
     * @param string $sql the decoded expression
     * @param string|null $placeholderTable the table {t} stands for, null when it is not known
     * @return string[]
     */
    public static function customSqlViolations(string $sql, ?string $placeholderTable): array
    {
        $sql = strtolower($sql);
        $violations = [];

        preg_match_all('/\b(?:from|join)\s+([a-z0-9_.`"\[\]]+)/', $sql, $matches);
        $tables = $placeholderTable ? [$placeholderTable] : [];
        foreach (array_unique($matches[1]) as $table) {
            $table = trim($table, '`"[]');
            if (!self::isReadableTable($table)) {
                $violations[] = "the table $table may not be read";
                continue;
            }
            $tables[] = $table;
        }

        # a system or config table named anywhere else (e.g. in a comma separated FROM list) is refused as well
        preg_match_all('/[a-z_][a-z0-9_]*/', $sql, $words);
        foreach (array_unique($words[0]) as $word) {
            if (!in_array($word, $tables, true) && SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($word) && !self::isReadableTable($word)) {
                $violations[] = "the table $word may not be read";
            }
        }

        foreach (array_unique($tables) as $table) {
            foreach (SpiceDictionary::getInstance()->getDefsByTableName($table)['fields'] ?? [] as $fieldName => $fieldDef) {
                if (($fieldDef['is_sensitive'] ?? 0) == 1 && preg_match('/\b' . preg_quote(strtolower($fieldName), '/') . '\b/', $sql)) {
                    $violations[] = "the field $table.$fieldName is sensitive";
                }
            }
        }

        return array_values(array_unique($violations));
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
