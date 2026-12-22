<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportValidator;

use SpiceCRM\modules\KReports\KReport;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\KReports\Exceptions\FormulaSyntaxException;

/**
 * reads the formulas stored in report definitions and lists those the formula language does not allow
 */
class FormulaChecker
{
    /**
     * the formulas of one report definition that are not valid in the formula language
     * @param array $listFields the decoded list fields of the report
     * @return array<int, array{fieldid: string, field: string, formula: string, message: string}>
     */
    public function listViolations(array $listFields): array
    {
        $validator = new FormulaValidator();
        $fieldNames = array_values(array_filter(array_map(fn($listField): string => is_array($listField) ? (string)($listField['assigntovalue'] ?? '') : '', $listFields)));
        $violations = [];

        foreach ($listFields as $listField) {
            $formula = is_array($listField) ? KReport::decodeFormula($listField) : null;
            if ($formula === null) continue;

            try {
                $validator->validate($formula, $fieldNames);
            } catch (FormulaSyntaxException $e) {
                $violations[] = [
                    'fieldid' => (string)($listField['fieldid'] ?? ''),
                    'field' => (string)($listField['name'] ?? $listField['fieldid'] ?? ''),
                    'formula' => $formula,
                    'message' => $e->getMessage(),
                ];
            }
        }

        return $violations;
    }

    /**
     * checks the formulas of all reports, without changing anything
     * @return array{reports: int, formulas: int, refused: array<int, array{reportid: string, report: string, fieldid: string, field: string, formula: string, message: string}>}
     * @throws \Exception when the reports cannot be read
     */
    public function scanReports(): array
    {
        $result = ['reports' => 0, 'formulas' => 0, 'refused' => []];

        foreach (DBManagerFactory::getInstance()->fetchAll('SELECT id, name, listfields FROM kreports WHERE deleted = 0') ?: [] as $report) {
            $listFields = json_decode(html_entity_decode((string)$report['listfields'], ENT_QUOTES), true);
            if (!is_array($listFields)) continue;

            $result['reports']++;
            $result['formulas'] += count(array_filter($listFields, fn($listField): bool => is_array($listField) && KReport::decodeFormula($listField) !== null));

            foreach ($this->listViolations($listFields) as $violation) {
                $result['refused'][] = ['reportid' => $report['id'], 'report' => (string)$report['name']] + $violation;
            }
        }

        return $result;
    }
}
