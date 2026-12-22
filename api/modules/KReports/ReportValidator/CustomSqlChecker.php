<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportValidator;

use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\modules\KReports\KReport;
use SpiceCRM\modules\KReports\ReportFormula\CustomFunction\KReportSqlGuard;

/**
 * checks a report when it is saved for what its query may not read: sensitive fields, and custom SQL of columns and conditions that reads a
 * system, config, log or unknown table or a sensitive field; the report is trusted when it runs
 */
class CustomSqlChecker
{
    /**
     * the table each path of the report joins, null for a path whose table is not known, e.g. the fields of a relationship
     * @var array<string, string|null>
     */
    private array $tables = [];

    /**
     * the reasons the report may not be saved, one message per column or condition and violation
     * @param KReport $report
     * @return string[]
     */
    public function listViolations(KReport $report): array
    {
        $entries = [];
        foreach ($report->getListFields() as $listField) $entries[] = [$listField, $listField['customsqlfunction'] ?? ''];
        foreach ($report->getUnionListFields() as $listField) $entries[] = [$listField, $listField['customsqlfunction'] ?? ''];
        foreach ($report->getWhereConditions() as $condition) $entries[] = [$condition, $condition['customSqlQuery'] ?? ''];

        $violations = [];
        foreach ($entries as [$entry, $customSql]) {
            foreach ($this->checkEntry((array)$entry, (string)$customSql) as $violation) {
                $violations[] = ($entry['name'] ?? $entry['fieldid'] ?? '') . ": $violation";
            }
        }
        return array_values(array_unique($violations));
    }

    /**
     * the violations of one column or condition: the field it reads and its custom SQL, {t} standing for the table of its path
     * @param array<string, mixed> $entry
     * @param string $customSql the stored custom SQL, base64 of the url encoded statement
     * @return string[]
     */
    private function checkEntry(array $entry, string $customSql): array
    {
        $path = (string)($entry['path'] ?? '');
        $fieldPosition = strpos($path, '::field:');
        if ($fieldPosition === false) return [];

        $table = $this->resolveTable(substr($path, 0, $fieldPosition));
        $field = KReport::fieldNameFromPath($path);

        $violations = KReportSqlGuard::isSensitiveField($table, $field) ? ["the field $table.$field is sensitive"] : [];
        if ($customSql !== '') {
            $violations = array_merge($violations, KReportSqlGuard::customSqlViolations(KReportSqlGuard::decodeCustomSql($customSql), $table));
        }
        return $violations;
    }

    /**
     * the table a path joins, resolved segment by segment the way the query joins it
     * @param string $path the path without its field segment
     * @return string|null
     */
    private function resolveTable(string $path): ?string
    {
        if (!array_key_exists($path, $this->tables)) {
            $bean = $this->resolveBean($path);
            $this->tables[$path] = $bean ? ($bean->_tablename ?? null) : null;
        }
        return $this->tables[$path];
    }

    /**
     * the bean of the module a path ends in: the root module, the module behind a link or the module of a relate field; null for the fields of a relationship or the audit table
     * @param string $path the path without its field segment
     * @return SpiceBean|null
     */
    private function resolveBean(string $path): ?SpiceBean
    {
        $separator = strrpos($path, '::');
        $segment = explode(':', $separator === false ? $path : substr($path, $separator + 2));
        if ($separator === false) return BeanFactory::getBean($segment[1] ?? '') ?: null;

        $parent = $this->resolveBean(substr($path, 0, $separator));
        $name = $segment[2] ?? '';
        if (!$parent || $name === 'audit') return null;

        return match ($segment[0]) {
            'link' => $parent->load_relationship($name) ? (BeanFactory::getBean($parent->$name->getRelatedModuleName()) ?: null) : null,
            'relate' => BeanFactory::getBean($parent->field_defs[$name]['module'] ?? '') ?: null,
            default => null,
        };
    }
}
