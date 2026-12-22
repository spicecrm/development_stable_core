<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportRunner;

use SpiceCRM\modules\KReports\KReport;
use SpiceCRM\modules\KReports\Exceptions\FormulaEvaluationException;
use SpiceCRM\modules\KReports\Exceptions\FormulaSyntaxException;
use SpiceCRM\includes\Logger\LoggerManager;

/**
 * the compiled formulas of a report run, calculated row by row
 */
class ReportFormulas
{
    /**
     * the compiled formulas of the report in the order they are calculated, each with the id of the field it fills
     * @var array<int, array{fieldid: string, formula: array}>
     */
    private array $formulas;

    /**
     * the ids of the formula fields whose calculation failed in this run, so each is logged once per run
     * @var array<string, bool>
     */
    private array $failedFields = [];

    /**
     * compiles the formulas of the report fields, sequenced ones first; a formula that cannot be parsed is left out and logged
     * @param KReport $report
     * @param string $reportId used in the log messages
     */
    public function __construct(KReport $report, private readonly string $reportId)
    {
        $evaluator = new FormulaEvaluator();

        $fieldIds = [];
        foreach ($report->getListFields() as $listField) {
            if (!empty($listField['assigntovalue'])) $fieldIds[$listField['assigntovalue']] = $listField['fieldid'];
        }

        $sequencedFormulas = [];
        $unsequencedFormulas = [];
        foreach ($report->getListFields() as $listField) {
            $formula = KReport::decodeFormula($listField);
            if ($formula === null) continue;

            try {
                $compiled = ['fieldid' => $listField['fieldid'], 'formula' => $evaluator->compile($formula, $fieldIds)];
            } catch (FormulaSyntaxException $e) {
                LoggerManager::getLogger()->warn("KReport {$this->reportId}: formula of field {$listField['fieldid']} skipped: {$e->getMessage()}");
                continue;
            }

            if (isset($listField['formulasequence']) && $listField['formulasequence'] != '') {
                $sequencedFormulas[$listField['formulasequence']] = $compiled;
            } else {
                $unsequencedFormulas[] = $compiled;
            }
        }

        ksort($sequencedFormulas);
        $this->formulas = array_merge($sequencedFormulas, $unsequencedFormulas);
    }

    /**
     * calculates the formulas for one row; a formula that fails for the row leaves its cell empty and is logged once per run
     * @param array $row the row values by report field id, the formula cells are written into it
     * @return void
     */
    public function apply(array &$row): void
    {
        $evaluator = new FormulaEvaluator();
        foreach ($this->formulas as $compiled) {
            try {
                $row[$compiled['fieldid']] = $evaluator->evaluate($compiled['formula'], $row);
            } catch (FormulaEvaluationException $e) {
                $row[$compiled['fieldid']] = '';
                if (empty($this->failedFields[$compiled['fieldid']])) {
                    $this->failedFields[$compiled['fieldid']] = true;
                    LoggerManager::getLogger()->warn("KReport {$this->reportId}: formula of field {$compiled['fieldid']} failed: {$e->getMessage()}");
                }
            }
        }
    }
}
