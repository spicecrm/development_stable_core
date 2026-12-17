<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\ManagementObjectives;

use Exception;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomainValidations;
use SpiceCRM\modules\ManagementObjectivePlans\ManagementObjectivePlan;

/**
 * an objective of an objective plan of a company code or an employee: its target, its actual value, the achievement calculated from both and the rating level
 */
class ManagementObjective extends SpiceBean
{
    use ManagementObjectiveFieldChanges;

    public const TYPE_QUANTITY = 'quantity';
    public const TYPE_BINARY = 'binary';
    public const TYPE_QUALITATIVE = 'qualitative';

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_CONTRIBUTIONS = 'contributions';
    public const SOURCE_KPI = 'kpi';

    /**
     * the fields that make up the target; they can only be changed while the plan is a draft
     */
    public const TARGET_FIELDS = [
        'name', 'description', 'category', 'objective_type', 'target_direction', 'target_value', 'target_unit',
        'target_description', 'weight', 'actual_source', 'parent_id', 'managementobjectiveplan_id',
    ];

    /**
     * the fields of the review; they can only be changed while the plan is agreed
     */
    public const REVIEW_FIELDS = ['actual_value', 'actual_fulfilled', 'actual_description', 'rating', 'review_comment'];

    /**
     * true skips the checks of the plan status, for migrations that write closed plans
     * @var bool
     */
    public bool $isLockBypassed = false;

    /**
     * saves the objective after checking the status of its plan; takes over direction and unit of the objective it contributes to, fetches the actual value from contributions or the KPI while the plan is active or in review, calculates achievement and rating, then updates the total of the plan
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the objective
     * @throws NotFoundException when the plan or the objective it contributes to does not exist
     * @throws UnprocessableContentException when the status of the plan does not allow the change
     * @throws BadRequestException when the objective contributes to itself or the source of the actual value does not fit its type
     * @throws Exception when the objective, the plan, the contributions or the KPI values cannot be read or saved
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        if (!empty($this->deleted)) return parent::save($check_notify, $fts_index_bean);

        $plan = $this->getPlan();
        if (!$this->isLockBypassed) $this->checkPlanStatus($plan);
        $this->plan_parent_type = $plan->parent_type;
        $this->takeOverFromParentObjective();
        $this->checkActualSource();
        if (in_array($plan->plan_status, [ManagementObjectivePlan::STATUS_AGREED])) $this->refreshActualValue();
        $this->applyCalculation();

        $id = parent::save($check_notify, $fts_index_bean);
        $plan->updateTotalAchievement();
        return $id;
    }

    /**
     * deletes the objective, only while its plan is a draft or an agreed company plan, and updates the total of the plan
     * @param string $id
     * @return void
     * @throws NotFoundException when the plan does not exist
     * @throws UnprocessableContentException when the objectives of the plan cannot be edited
     * @throws Exception when the objective cannot be deleted
     */
    public function mark_deleted($id)
    {
        if (empty($this->id)) {
            $objective = BeanFactory::getBean('ManagementObjectives', $id, ['encode' => false]);
            if ($objective) $objective->mark_deleted($id);
            return;
        }

        # read the plan before the delete clears the fields of the bean
        $plan = $this->getPlan();
        if (!$this->isLockBypassed && !$plan->areObjectivesEditable()) {
            throw (new UnprocessableContentException('objectives can only be deleted while the plan is a draft, or agreed for a company code'))->setLbl('LBL_MANAGEMENTOBJECTIVE_LOCKED');
        }

        parent::mark_deleted($id);
        $plan->updateTotalAchievement();
    }

    /**
     * the plan of the objective
     * @return ManagementObjectivePlan
     * @throws NotFoundException when the objective has no plan or the plan does not exist
     */
    public function getPlan(): ManagementObjectivePlan
    {
        /** @var ManagementObjectivePlan|false $plan */
        $plan = !empty($this->managementobjectiveplan_id) ? BeanFactory::getBean('ManagementObjectivePlans', $this->managementobjectiveplan_id, ['encode' => false]) : false;
        if (!$plan) {
            throw new NotFoundException('the objective plan of the objective does not exist');
        }

        return $plan;
    }

    /**
     * refuses changes the status of the plan does not allow: nothing in a reviewed plan, the target only in a draft or an agreed company plan, the review only while agreed
     * @param ManagementObjectivePlan $plan
     * @return void
     * @throws UnprocessableContentException when a changed field is locked
     */
    private function checkPlanStatus(ManagementObjectivePlan $plan): void
    {
        $status = $plan->plan_status;
        if ($status == ManagementObjectivePlan::STATUS_REVIEWED) {
            throw (new UnprocessableContentException('the objective plan is closed'))->setLbl('LBL_MANAGEMENTOBJECTIVEPLAN_CLOSED');
        }

        $isTargetChanged = $this->isNew() || !empty($this->getChangedFields(self::TARGET_FIELDS));
        if ($isTargetChanged && !$plan->areObjectivesEditable()) {
            throw (new UnprocessableContentException('the target of an objective can only be changed while the plan is a draft, or agreed for a company code'))->setLbl('LBL_MANAGEMENTOBJECTIVE_LOCKED');
        }

        $isReviewOpen = $status == ManagementObjectivePlan::STATUS_AGREED;
        if (!$isReviewOpen && !empty($this->getChangedFields(self::REVIEW_FIELDS))) {
            throw (new UnprocessableContentException('the review of an objective can only be changed while the plan is agreed'))->setLbl('LBL_MANAGEMENTOBJECTIVE_LOCKED');
        }
    }

    /**
     * a quantitative objective contributing to a quantitative objective gets the direction and the unit of that objective
     * @return void
     * @throws NotFoundException when the objective it contributes to does not exist
     * @throws BadRequestException when the objective contributes to itself
     */
    private function takeOverFromParentObjective(): void
    {
        if (empty($this->parent_id)) return;
        if ($this->parent_id == $this->id) {
            throw new BadRequestException('an objective cannot contribute to itself');
        }

        $parent = BeanFactory::getBean('ManagementObjectives', $this->parent_id, ['encode' => false]);
        if (!$parent) {
            throw new NotFoundException('the objective the objective contributes to does not exist');
        }

        if ($this->objective_type != self::TYPE_QUANTITY || $parent->objective_type != self::TYPE_QUANTITY) return;
        $this->target_direction = $parent->target_direction;
        $this->target_unit = $parent->target_unit;
    }

    /**
     * the sum of contributions is only offered for quantities that can be added up, not for a unit of %
     * @return void
     * @throws BadRequestException when the objective sums its contributions but is no quantity or is measured in %
     */
    private function checkActualSource(): void
    {
        if ($this->actual_source != self::SOURCE_CONTRIBUTIONS) return;
        if ($this->objective_type != self::TYPE_QUANTITY || trim((string)$this->target_unit) == '%') {
            throw new BadRequestException('only a quantity that is not measured in % can sum its contributions');
        }
    }

    /**
     * sets the calculated achievement and the rating: a rating chosen by hand that differs from the calculated level marks the rating as overridden, an overridden rating is kept, otherwise the calculated level is taken
     * @return void
     */
    private function applyCalculation(): void
    {
        $calculated = self::calculate($this->getCalculationValues());
        # empty strings clear the values, as null values would not be written
        $this->achievement_calculated = $calculated['achievement'] ?? '';
        if ($this->objective_type == self::TYPE_QUALITATIVE) {
            $this->rating_overridden = 0;
            return;
        }

        if ($this->isFieldChanged('rating') && !self::isEmptyValue($this->rating)) {
            $this->rating_overridden = (string)$this->rating === (string)$calculated['rating'] ? 0 : 1;
            return;
        }

        if ($this->isFieldChanged('rating') || empty($this->rating_overridden)) {
            $this->rating = $calculated['rating'] ?? '';
            $this->rating_overridden = 0;
        }
    }

    /**
     * the values of the objective the calculation needs
     * @return array{objective_type: string|null, target_direction: string|null, target_value: mixed, actual_value: mixed, actual_fulfilled: string|null}
     */
    public function getCalculationValues(): array
    {
        return [
            'objective_type'   => $this->objective_type,
            'target_direction' => $this->target_direction,
            'target_value'     => $this->target_value,
            'actual_value'     => $this->actual_value,
            'actual_fulfilled' => $this->actual_fulfilled,
        ];
    }

    /**
     * the achievement in % and the nearest rating level for the values of an objective; both null when nothing can be calculated
     * @param array{objective_type?: string|null, target_direction?: string|null, target_value?: mixed, actual_value?: mixed, actual_fulfilled?: string|null} $values
     * @return array{achievement: float|null, rating: string|null}
     */
    public static function calculate(array $values): array
    {
        $achievement = self::calculateAchievement($values);
        return ['achievement' => $achievement, 'rating' => $achievement === null ? null : self::getNearestRating($achievement)];
    }

    /**
     * the achievement in whole %: actual to target for a quantity (inverted when less is better), 100 or 0 for a binary objective; null without an actual value, for a target of 0 when more is better, an actual value of 0 when less is better and for qualitative objectives
     * @param array{objective_type?: string|null, target_direction?: string|null, target_value?: mixed, actual_value?: mixed, actual_fulfilled?: string|null} $values
     * @return float|null
     */
    public static function calculateAchievement(array $values): ?float
    {
        switch ($values['objective_type'] ?? null) {
            case self::TYPE_QUANTITY:
                return self::calculateQuantityAchievement($values['target_direction'] ?? '', $values['target_value'] ?? null, $values['actual_value'] ?? null);
            case self::TYPE_BINARY:
                $fulfilled = $values['actual_fulfilled'] ?? null;
                return $fulfilled == 'yes' ? 100.0 : ($fulfilled == 'no' ? 0.0 : null);
            default:
                return null;
        }
    }

    /**
     * the achievement of a quantity in whole %, null when it cannot be calculated
     * @param string $direction gte when more is better, lte when less is better
     * @param mixed $target
     * @param mixed $actual
     * @return float|null
     */
    private static function calculateQuantityAchievement(string $direction, mixed $target, mixed $actual): ?float
    {
        if (!is_numeric($target) || !is_numeric($actual)) return null;
        $target = (float)$target;
        $actual = (float)$actual;

        if ($direction == 'lte') return $actual == 0.0 ? null : round($target / $actual * 100);
        return $target == 0.0 ? null : round($actual / $target * 100);
    }

    /**
     * the rating level nearest to the achievement; the higher level on a tie, the highest or lowest level beyond the scale
     * @param float $achievement
     * @return string|null the enum value of the level, null when the scale is empty
     */
    public static function getNearestRating(float $achievement): ?string
    {
        $nearest = null;
        foreach (self::getRatingScale() as $level) {
            $distance = abs($level['value'] - $achievement);
            $nearestDistance = $nearest === null ? null : abs($nearest['value'] - $achievement);
            if ($nearest === null || $distance < $nearestDistance || ($distance == $nearestDistance && $level['value'] > $nearest['value'])) {
                $nearest = $level;
            }
        }

        return $nearest['enumvalue'] ?? null;
    }

    /**
     * the active levels of the rating scale from the domain in their order; levels whose value is not a number are logged and left out
     * @return array{enumvalue: string, value: float, label: string|null, sequence: int}[]
     */
    public static function getRatingScale(): array
    {
        $validation = SpiceDictionaryDomainValidations::getInstance()->getValidationsWithValues()['managementobjective_ratings'] ?? [];

        $scale = [];
        foreach ($validation['validationvalues'] ?? [] as $option) {
            if (($option['status'] ?? 'a') != 'a') continue;
            if (!is_numeric($option['enumvalue'])) {
                LoggerManager::getLogger()->warn("rating level {$option['enumvalue']} of managementobjective_ratings is not a number and is ignored");
                continue;
            }

            $scale[] = ['enumvalue' => (string)$option['enumvalue'], 'value' => (float)$option['enumvalue'], 'label' => $option['label'] ?? null, 'sequence' => (int)$option['sequence']];
        }

        usort($scale, fn(array $a, array $b): int => $a['sequence'] <=> $b['sequence']);
        return $scale;
    }

    /**
     * fetches the actual value from the contributing objectives or from the linked KPI, depending on the source of the objective
     * @return bool true when the actual value changed
     * @throws Exception when the contributions or the KPI values cannot be read
     */
    public function refreshActualValue(): bool
    {
        $before = $this->actual_value;
        if ($this->actual_source == self::SOURCE_CONTRIBUTIONS) {
            $this->actual_value = $this->getContributionSummary()['achieved'] ?? '';
        } elseif ($this->actual_source == self::SOURCE_KPI) {
            $this->actual_value = $this->getKpiValue() ?? '';
        }

        return self::isEmptyValue($before) !== self::isEmptyValue($this->actual_value) || (float)$before != (float)$this->actual_value;
    }

    /**
     * the objectives contributing to this objective, in every plan
     * @return ManagementObjective[]
     * @throws Exception when the objectives cannot be read
     */
    public function getContributingObjectives(): array
    {
        return array_values($this->get_linked_beans_ignoreacl('children', 'ManagementObjective'));
    }

    /**
     * the planned and achieved sums of the quantities contributing to the objective and how far they cover its target; quantities of other units and other types only count as contributions
     * @return array{count: int, planned: float|null, achieved: float|null, coverage: float|null}
     * @throws Exception when the contributing objectives cannot be read
     */
    public function getContributionSummary(): array
    {
        $children = $this->getContributingObjectives();
        $quantities = array_filter($children, fn(ManagementObjective $child): bool => $child->objective_type == self::TYPE_QUANTITY && $child->target_unit == $this->target_unit);

        $planned = self::sumField($quantities, 'target_value');
        $achieved = self::sumField($quantities, 'actual_value');
        $coverage = $planned !== null && is_numeric($this->target_value) && (float)$this->target_value != 0.0 ? round($planned / (float)$this->target_value * 100) : null;

        return ['count' => count($children), 'planned' => $planned, 'achieved' => $achieved, 'coverage' => $coverage];
    }

    /**
     * the sum of a numeric field over the objectives, null when none of them has a value
     * @param ManagementObjective[] $objectives
     * @param string $field
     * @return float|null
     */
    private static function sumField(array $objectives, string $field): ?float
    {
        $values = array_filter(array_map(fn(ManagementObjective $objective): mixed => $objective->{$field}, $objectives), 'is_numeric');
        return empty($values) ? null : (float)array_sum($values);
    }

    /**
     * the latest value of the first linked KPI for the target of the KPI that belongs to the parent of the plan and overlaps the period of the plan; null when there is none
     * @return float|null
     * @throws NotFoundException when the plan does not exist
     * @throws Exception when the KPI targets or values cannot be read
     */
    private function getKpiValue(): ?float
    {
        $plan = $this->getPlan();
        $kpi = current($this->get_linked_beans('kpis', 'KPI'));
        $owner = $plan->getKpiOwner();
        if (!$kpi || !$owner) return null;

        foreach ($kpi->get_linked_beans('kpitargets', 'KPITarget') as $target) {
            if ($target->parent_type != $owner['parent_type'] || $target->parent_id != $owner['parent_id']) continue;
            if (!$plan->overlaps($target->date_start, $target->date_end)) continue;

            $values = $target->get_linked_beans('kpitargetvalues', 'KPITargetValue');
            usort($values, fn(SpiceBean $a, SpiceBean $b): int => strcmp((string)$b->date_entered, (string)$a->date_entered));
            if (!empty($values) && is_numeric($values[0]->kpi_value)) return (float)$values[0]->kpi_value;
        }

        return null;
    }

    /**
     * creates an objective contributing to this company objective in the draft plan of every employee that overlaps the period of the company plan, with a new draft plan where the employee has none; plans that are no drafts or already hold such an objective are skipped
     * @param string[] $employeeIds
     * @return array{created: array{employee_id: string, employee_name: string, plan_id: string, objective_id: string}[], skipped: array{employee_id: string, employee_name: string|null, plan_id: string|null, plan_status: string|null, reason: string}[]}
     * @throws NotFoundException when the plan of the objective does not exist
     * @throws BadRequestException when the objective is no company objective
     * @throws UnprocessableContentException when the company plan is closed
     * @throws ForbiddenException when the current user may not plan the company plan
     * @throws Exception when a plan or an objective cannot be saved
     */
    public function deriveToEmployees(array $employeeIds): array
    {
        $plan = $this->getPlan();
        if ($plan->parent_type != ManagementObjectivePlan::PARENT_COMPANYCODES) {
            throw new BadRequestException('only company objectives can be derived to employees');
        }
        if ($plan->plan_status == ManagementObjectivePlan::STATUS_REVIEWED) {
            throw (new UnprocessableContentException('the company plan is closed'))->setLbl('LBL_MANAGEMENTOBJECTIVEPLAN_CLOSED');
        }
        $plan->assertCanPlan();

        $result = ['created' => [], 'skipped' => []];
        foreach (array_unique($employeeIds) as $employeeId) {
            $entry = $this->deriveToEmployee($plan, $employeeId);
            $result[isset($entry['objective_id']) ? 'created' : 'skipped'][] = $entry;
        }

        return $result;
    }

    /**
     * derives the objective to one employee
     * @param ManagementObjectivePlan $companyPlan
     * @param string $employeeId
     * @return array{employee_id: string, employee_name: string|null, plan_id: string|null, plan_status?: string|null, reason?: string, objective_id?: string}
     * @throws Exception when a plan or the objective cannot be saved
     */
    private function deriveToEmployee(ManagementObjectivePlan $companyPlan, string $employeeId): array
    {
        $employee = BeanFactory::getBean('Employees', $employeeId, ['encode' => false]);
        if (!$employee) return ['employee_id' => $employeeId, 'employee_name' => null, 'plan_id' => null, 'plan_status' => null, 'reason' => 'notFound'];

        $entry = ['employee_id' => $employeeId, 'employee_name' => $employee->full_name ?? $employee->name, 'plan_id' => null];
        $plans = ManagementObjectivePlan::findPlans(ManagementObjectivePlan::PARENT_EMPLOYEES, $employeeId, $companyPlan->date_start, $companyPlan->date_end);
        $plan = !empty($plans) ? $plans[0] : ManagementObjectivePlan::createForEmployee($employee, $companyPlan->date_start, $companyPlan->date_end);

        $entry['plan_id'] = $plan->id;
        if ($plan->plan_status != ManagementObjectivePlan::STATUS_DRAFT) return $entry + ['plan_status' => $plan->plan_status, 'reason' => 'notDraft'];
        if ($plan->hasObjectiveContributingTo($this->id)) return $entry + ['plan_status' => $plan->plan_status, 'reason' => 'exists'];

        return $entry + ['objective_id' => $this->createContribution($plan)->id];
    }

    /**
     * a new objective in the plan contributing to this objective, with its name, perspective, type, direction and unit; target value and weight stay empty
     * @param ManagementObjectivePlan $plan
     * @return ManagementObjective
     * @throws Exception when the objective cannot be saved
     */
    private function createContribution(ManagementObjectivePlan $plan): ManagementObjective
    {
        /** @var ManagementObjective $objective */
        $objective = BeanFactory::newBean('ManagementObjectives');
        foreach (['name', 'category', 'objective_type', 'target_direction', 'target_unit'] as $field) $objective->{$field} = $this->{$field};
        $objective->parent_id = $this->id;
        $objective->managementobjectiveplan_id = $plan->id;
        $objective->assigned_user_id = $plan->assigned_user_id;
        $objective->save();

        return $objective;
    }
}
