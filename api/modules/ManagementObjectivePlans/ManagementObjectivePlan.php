<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\ManagementObjectivePlans;

use Exception;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SpiceNotifications\SpiceNotifications;
use SpiceCRM\includes\SpiceTemplateCompiler\Compiler;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\ManagementObjectives\ManagementObjective;
use SpiceCRM\modules\ManagementObjectives\ManagementObjectiveFieldChanges;
use SpiceCRM\modules\OutputRevisions\api\handlers\OutputRevisionsHandler;
use SpiceCRM\modules\SpiceACL\SpiceACL;
use SpiceCRM\modules\Users\User;

/**
 * the objective plan of a company code or an employee for a period, holding its objectives; its status changes by saving plan_status, which runs the checks and effects of the transition
 */
class ManagementObjectivePlan extends SpiceBean
{
    use ManagementObjectiveFieldChanges;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_AGREED = 'agreed';
    public const STATUS_REVIEWED = 'reviewed';

    public const PARENT_COMPANYCODES = 'CompanyCodes';
    public const PARENT_EMPLOYEES = 'Employees';

    private const ROLE_MANAGER = 'manager';
    private const ROLE_EMPLOYEE = 'employee';
    private const ROLE_PLANNER = 'planner';

    /**
     * the status transitions by parent type: action => [from, to, the role that may make it]
     */
    private const TRANSITIONS = [
        self::PARENT_EMPLOYEES    => [
            'agree' => [self::STATUS_DRAFT, self::STATUS_AGREED, self::ROLE_MANAGER],
            'close' => [self::STATUS_AGREED, self::STATUS_REVIEWED, self::ROLE_MANAGER],
        ],
        self::PARENT_COMPANYCODES => [
            'agree' => [self::STATUS_DRAFT, self::STATUS_AGREED, self::ROLE_PLANNER],
            'close' => [self::STATUS_AGREED, self::STATUS_REVIEWED, self::ROLE_PLANNER],
        ],
    ];

    /**
     * the fields of the plan, none of them can be changed once the plan is closed
     */
    private const PLAN_FIELDS = [
        'name', 'date_start', 'date_end', 'plan_status', 'manager_id', 'assigned_user_id', 'total_achievement', 'final_comment',
        'description', 'date_agreed_manager', 'date_closed', 'copied_from_id',
    ];

    /**
     * the fields an objective takes over from the objective it is copied from
     */
    private const COPY_FIELDS = [
        'name', 'description', 'category', 'objective_type', 'target_direction', 'target_value', 'target_unit',
        'target_description', 'weight', 'actual_source', 'sequence',
    ];

    /**
     * true skips the checks and effects of the status, for migrations that write plans in any status
     * @var bool
     */
    public bool $isLockBypassed = false;

    /**
     * saves the plan: refuses changes to a closed plan and to the parent, runs the checks and effects of a status transition, presets the manager of a new employee plan, assigns the plan to the user of its manager and copies the objectives of the plan named in copied_from_id into a draft
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the plan
     * @throws BadRequestException when the parent type is not supported, the plan to copy from is of another parent or a precondition of the transition is not met
     * @throws UnprocessableContentException when the plan is closed, the parent changes, the status change is no transition or objectives are copied into a plan that is no draft
     * @throws ForbiddenException when the current user may not make the transition
     * @throws NotFoundException when the plan to copy from does not exist
     * @throws Exception when the plan, the copied objectives, the archive or the notifications cannot be saved
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        if (!empty($this->deleted) || $this->isLockBypassed) return parent::save($check_notify, $fts_index_bean);

        $this->checkChanges();
        $action = $this->prepareTransition();
        if ($this->isNew() && $this->parent_type == self::PARENT_EMPLOYEES && empty($this->manager_id)) {
            $this->manager_id = self::getSuperiorEmployeeId($this->parent_id);
        }
        $this->assignToManager();
        $copySource = $this->getCopySource();

        $id = parent::save($check_notify, $fts_index_bean);
        if ($copySource) $this->copyObjectivesFrom($copySource);
        if ($action) $this->completeTransition($action);
        return $id;
    }

    /**
     * refuses an unsupported parent, a change of the parent and every change of a closed plan
     * @return void
     * @throws BadRequestException when the parent type is not supported
     * @throws UnprocessableContentException when the parent changes or the plan is closed
     */
    private function checkChanges(): void
    {
        if (!isset(self::TRANSITIONS[$this->parent_type]) || empty($this->parent_id)) {
            throw new BadRequestException('an objective plan belongs to a company code or an employee');
        }
        if ($this->isNew()) return;

        if ($this->isFieldChanged('parent_type') || $this->isFieldChanged('parent_id')) {
            throw new UnprocessableContentException('the parent of an objective plan cannot be changed');
        }
        if ($this->fetched_row['plan_status'] == self::STATUS_REVIEWED && !empty($this->getChangedFields(self::PLAN_FIELDS))) {
            throw (new UnprocessableContentException('the objective plan is closed'))->setLbl('LBL_MANAGEMENTOBJECTIVEPLAN_CLOSED');
        }
    }

    /**
     * checks a change of the status against the transitions of the parent type, the role of the current user and the preconditions, and sets the dates of the transition; a new plan always starts as draft
     * @return string|null the action of the transition, null when the status did not change
     * @throws UnprocessableContentException when the status change is no transition
     * @throws ForbiddenException when the current user may not make the transition
     * @throws BadRequestException when a precondition is not met
     * @throws Exception when the objectives cannot be read
     */
    private function prepareTransition(): ?string
    {
        if ($this->isNew()) {
            if (!empty($this->plan_status) && $this->plan_status != self::STATUS_DRAFT) {
                throw new UnprocessableContentException('a new objective plan starts as draft');
            }
            $this->plan_status = self::STATUS_DRAFT;
            return null;
        }
        if (!$this->isFieldChanged('plan_status')) return null;

        $action = $this->findTransition($this->fetched_row['plan_status'], $this->plan_status);
        $this->assertRole(self::TRANSITIONS[$this->parent_type][$action][2]);
        $this->checkPreconditions($action);
        $this->setTransitionDates($action);
        return $action;
    }

    /**
     * the action of the transition between two statuses of the parent type of the plan
     * @param string|null $from
     * @param string|null $to
     * @return string
     * @throws UnprocessableContentException when there is no such transition
     */
    private function findTransition(?string $from, ?string $to): string
    {
        foreach (self::TRANSITIONS[$this->parent_type] as $action => [$transitionFrom, $transitionTo]) {
            if ($transitionFrom == $from && $transitionTo == $to) return $action;
        }

        throw (new UnprocessableContentException("the objective plan cannot change from $from to $to"))->setLbl('LBL_MANAGEMENTOBJECTIVEPLAN_INVALID_TRANSITION');
    }

    /**
     * the preconditions of the transitions: to agree and close the objectives of an employee weighted to 100 % and those of a company code each in a perspective, complete quantities to agree and a rating for every objective to close
     * @param string $action
     * @return void
     * @throws BadRequestException when a precondition is not met
     * @throws Exception when the objectives cannot be read
     */
    private function checkPreconditions(string $action): void
    {
        if (!in_array($action, ['agree', 'close'])) return;

        $objectives = $this->getObjectives();
        if (empty($objectives)) {
            throw new BadRequestException('the plan has no objectives');
        }
        if ($this->isScorecard()) {
            foreach ($objectives as $objective) $this->checkObjectivePerspective($objective);
        } else {
            $this->checkWeights($objectives);
        }

        foreach ($objectives as $objective) $this->checkObjectiveComplete($objective, $action);
    }

    /**
     * true for the plan of a company code, whose objectives are arranged by the perspectives of a balanced scorecard instead of weighted
     * @return bool
     */
    public function isScorecard(): bool
    {
        return $this->parent_type == self::PARENT_COMPANYCODES;
    }

    /**
     * true while objectives may be added, changed and deleted: in a draft, and for a company code also while the plan is agreed
     * @return bool
     */
    public function areObjectivesEditable(): bool
    {
        return $this->plan_status == self::STATUS_DRAFT || ($this->isScorecard() && $this->plan_status == self::STATUS_AGREED);
    }

    /**
     * the weights of the objectives must add up to 100 %
     * @param ManagementObjective[] $objectives
     * @return void
     * @throws BadRequestException when they do not
     */
    private function checkWeights(array $objectives): void
    {
        $weight = array_sum(array_map(fn(ManagementObjective $objective): float => (float)$objective->weight, $objectives));
        if ($weight != 100.0) {
            throw new BadRequestException("the weights of the objectives add up to $weight %, they must add up to 100 %");
        }
    }

    /**
     * an objective of a company code must be in a perspective of the balanced scorecard
     * @param ManagementObjective $objective
     * @return void
     * @throws BadRequestException when it is in none
     */
    private function checkObjectivePerspective(ManagementObjective $objective): void
    {
        if (empty($objective->category)) {
            throw new BadRequestException("the objective {$objective->name} needs a perspective");
        }
    }

    /**
     * a quantity needs its target value and unit to be agreed, every objective needs a rating to be closed
     * @param ManagementObjective $objective
     * @param string $action
     * @return void
     * @throws BadRequestException when the objective is incomplete
     */
    private function checkObjectiveComplete(ManagementObjective $objective, string $action): void
    {
        $isQuantityIncomplete = $objective->objective_type == ManagementObjective::TYPE_QUANTITY && (!is_numeric($objective->target_value) || trim((string)$objective->target_unit) === '');
        if ($action == 'agree' && $isQuantityIncomplete) {
            throw new BadRequestException("the objective {$objective->name} needs a target value and a unit");
        }
        if ($action == 'close' && self::isEmptyValue($objective->rating)) {
            throw new BadRequestException("the objective {$objective->name} has no rating");
        }
    }

    /**
     * the dates a transition sets or clears
     * @param string $action
     * @return void
     */
    private function setTransitionDates(string $action): void
    {
        $now = TimeDate::getInstance()->nowDb();
        match ($action) {
            'agree' => $this->date_agreed_manager = $now,
            'close' => $this->date_closed = $now,
            default => null,
        };
    }

    /**
     * the effects of a transition after the plan is saved: the archive and the update of the company objectives on close, and the notification of the employee
     * @param string $action
     * @return void
     * @throws Exception when a notification cannot be saved
     */
    private function completeTransition(string $action): void
    {
        if ($action == 'close') {
            $this->archiveOutput();
            $this->refreshContributedObjectives();
        }

        $recipient = in_array($action, ['agree', 'close']) && $this->parent_type == self::PARENT_EMPLOYEES ? $this->parent_id : null;
        if (!empty($recipient)) $this->notifyEmployee($recipient, 'LBL_MANAGEMENTOBJECTIVEPLAN_NOTIFY_' . strtoupper($action));
    }

    /**
     * renders the plan with its first output template and keeps it as output revision; a plan without template or a failed rendering is logged and does not stop the close
     * @return void
     */
    private function archiveOutput(): void
    {
        $templates = $this->getOutputTemplates();
        if (empty($templates)) {
            LoggerManager::getLogger()->warn("objective plan {$this->id} closed without archive: no output template for ManagementObjectivePlans");
            return;
        }

        try {
            (new OutputRevisionsHandler())->createOutput($this->_module, $this->id, $templates[0]['id'], null);
        } catch (Exception $exception) {
            LoggerManager::getLogger()->fatal("objective plan {$this->id} closed without archive: {$exception->getMessage()}");
        }
    }

    /**
     * saves the objectives the objectives of the plan contribute to when they sum their contributions, so their actual value takes in the closed plan; a failure is logged and does not stop the close
     * @return void
     * @throws Exception when the objectives cannot be read
     */
    private function refreshContributedObjectives(): void
    {
        foreach ($this->getObjectives() as $objective) {
            if (empty($objective->parent_id)) continue;
            $parent = BeanFactory::getBean('ManagementObjectives', $objective->parent_id, ['encode' => false]);
            if (!$parent || $parent->actual_source != ManagementObjective::SOURCE_CONTRIBUTIONS) continue;

            try {
                $parent->save();
            } catch (Exception $exception) {
                LoggerManager::getLogger()->warn("actual value of objective {$parent->id} not updated: {$exception->getMessage()}");
            }
        }
    }

    /**
     * a generic notification about the plan to the user of the employee, with the text of the label in the language of the recipient
     * @param string $employeeId
     * @param string $label the label of the text, it may contain {bean.<field>} placeholders
     * @return void
     * @throws Exception when the notification cannot be saved
     */
    private function notifyEmployee(string $employeeId, string $label): void
    {
        $user = self::findUserOfEmployee($employeeId);
        if (!$user) return;

        $notification = new SpiceNotifications($this, SpiceNotifications::TYPE_GENERIC, $user->id);
        $language = $notification->getRecipientLanguage();
        $text = SpiceLanguageManager::getInstance()->getLabel($label, $language);
        $notification->setNotificationText((new Compiler(null))->compileblock($text, ['bean' => $this], $language, true));
        $notification->saveNotification();
    }

    /**
     * an employee plan is assigned to the user of its manager, so the lists of the manager show it
     * @return void
     */
    private function assignToManager(): void
    {
        if ($this->parent_type != self::PARENT_EMPLOYEES || empty($this->manager_id)) return;
        if (!$this->isNew() && !$this->isFieldChanged('manager_id')) return;

        $user = self::findUserOfEmployee($this->manager_id);
        if ($user) $this->assigned_user_id = $user->id;
    }

    /**
     * the plan whose objectives are copied into this plan: the plan named in copied_from_id when it was just set
     * @return ManagementObjectivePlan|null
     * @throws NotFoundException when the plan does not exist
     * @throws UnprocessableContentException when this plan is no draft
     * @throws BadRequestException when the plan belongs to another parent or is this plan
     */
    private function getCopySource(): ?ManagementObjectivePlan
    {
        if (empty($this->copied_from_id) || !$this->isFieldChanged('copied_from_id')) return null;

        /** @var ManagementObjectivePlan|false $source */
        $source = BeanFactory::getBean('ManagementObjectivePlans', $this->copied_from_id, ['encode' => false]);
        if (!$source) {
            throw new NotFoundException('the objective plan to copy from does not exist');
        }
        if ($this->plan_status != self::STATUS_DRAFT) {
            throw new UnprocessableContentException('objectives can only be copied into a draft');
        }
        if ($source->id == $this->id || $source->parent_type != $this->parent_type || $source->parent_id != $this->parent_id) {
            throw new BadRequestException('objectives can only be copied from another plan of the same parent');
        }

        return $source;
    }

    /**
     * adds a copy of every objective of the source plan with its target and KPIs, never its actual values, rating or comments; an objective contributing to an objective that was copied into a plan of this period contributes to the copy
     * @param ManagementObjectivePlan $source
     * @return void
     * @throws Exception when an objective cannot be saved
     */
    private function copyObjectivesFrom(ManagementObjectivePlan $source): void
    {
        foreach ($source->getObjectives() as $original) {
            /** @var ManagementObjective $copy */
            $copy = BeanFactory::newBean('ManagementObjectives');
            foreach (self::COPY_FIELDS as $field) $copy->{$field} = $original->{$field};
            $copy->copied_from_id = $original->id;
            $copy->managementobjectiveplan_id = $this->id;
            $copy->assigned_user_id = $this->assigned_user_id;
            $copy->parent_id = !empty($original->parent_id) ? $this->findCopyInPeriod($original->parent_id) : null;
            $copy->save();

            $kpiIds = array_map(fn(SpiceBean $kpi): string => $kpi->id, $original->get_linked_beans('kpis', 'KPI'));
            if (empty($kpiIds)) continue;
            $copy->load_relationship('kpis');
            foreach ($kpiIds as $kpiId) $copy->kpis->add($kpiId);
        }
    }

    /**
     * the id of the copy of an objective in a plan overlapping the period of this plan, null when it was not copied
     * @param string $objectiveId
     * @return string|null
     * @throws Exception when the objectives cannot be read
     */
    private function findCopyInPeriod(string $objectiveId): ?string
    {
        $db = DBManagerFactory::getInstance();
        $copies = BeanFactory::newBean('ManagementObjectives')->get_full_list('', "managementobjectives.copied_from_id = '{$db->quote($objectiveId)}'");
        foreach ($copies ?: [] as $copy) {
            $plan = BeanFactory::getBean('ManagementObjectivePlans', $copy->managementobjectiveplan_id, ['encode' => false]);
            if ($plan && $plan->overlaps($this->date_start, $this->date_end)) return $copy->id;
        }

        return null;
    }

    /**
     * the objectives of the plan in their sequence
     * @return ManagementObjective[]
     * @throws Exception when the objectives cannot be read
     */
    public function getObjectives(): array
    {
        $db = DBManagerFactory::getInstance();
        return BeanFactory::newBean('ManagementObjectives')->get_full_list('managementobjectives.sequence, managementobjectives.date_entered', "managementobjectives.managementobjectiveplan_id = '{$db->quote($this->id)}'") ?: [];
    }

    /**
     * true when an objective of the plan contributes to the objective
     * @param string $objectiveId
     * @return bool
     * @throws Exception when the objectives cannot be read
     */
    public function hasObjectiveContributingTo(string $objectiveId): bool
    {
        foreach ($this->getObjectives() as $objective) {
            if ($objective->parent_id == $objectiveId) return true;
        }

        return false;
    }

    /**
     * recalculates the total achievement: the sum of the rating times the weight of the rated objectives, for a company code the average rating; null while none is rated
     * @return void
     * @throws Exception when the objectives cannot be read or the plan cannot be saved
     */
    public function updateTotalAchievement(): void
    {
        $rated = array_filter($this->getObjectives(), fn(ManagementObjective $objective): bool => !self::isEmptyValue($objective->rating));
        $total = empty($rated) ? null : round($this->isScorecard()
            ? array_sum(array_map(fn(ManagementObjective $objective): float => (float)$objective->rating, $rated)) / count($rated)
            : array_sum(array_map(fn(ManagementObjective $objective): float => (float)$objective->rating * (float)$objective->weight / 100, $rated)), 2);
        if (self::isEmptyValue($total) === self::isEmptyValue($this->total_achievement) && (float)$total == (float)$this->total_achievement) return;

        # an empty string, as a null value would not be written
        $this->total_achievement = $total ?? '';
        $this->save();
    }

    /**
     * true when the period of the plan overlaps the given period; an open start or end counts as unlimited
     * @param string|null $dateStart
     * @param string|null $dateEnd
     * @return bool
     */
    public function overlaps(?string $dateStart, ?string $dateEnd): bool
    {
        $isStartBeforeEnd = empty($this->date_start) || empty($dateEnd) || substr($this->date_start, 0, 10) <= substr($dateEnd, 0, 10);
        $isEndAfterStart = empty($this->date_end) || empty($dateStart) || substr($this->date_end, 0, 10) >= substr($dateStart, 0, 10);
        return $isStartBeforeEnd && $isEndAfterStart;
    }

    /**
     * the record KPI targets of the plan belong to: the company code, or the user of the employee
     * @return array{parent_type: string, parent_id: string}|null
     */
    public function getKpiOwner(): ?array
    {
        if ($this->parent_type == self::PARENT_COMPANYCODES) return ['parent_type' => self::PARENT_COMPANYCODES, 'parent_id' => $this->parent_id];

        $user = self::findUserOfEmployee($this->parent_id);
        return $user ? ['parent_type' => 'Users', 'parent_id' => $user->id] : null;
    }

    /**
     * refuses the current user unless they may plan the plan: the manager of an employee plan, the assigned user of a company plan, HR or an administrator
     * @return void
     * @throws ForbiddenException when the current user may not plan the plan
     */
    public function assertCanPlan(): void
    {
        $role = $this->parent_type == self::PARENT_EMPLOYEES ? self::ROLE_MANAGER : self::ROLE_PLANNER;
        $this->assertRole($role);
    }

    /**
     * refuses the current user unless they have the role in the plan, are HR (module admin right of the plans) or an administrator
     * @param string $role
     * @return void
     * @throws ForbiddenException when the current user does not have the role
     */
    private function assertRole(string $role): void
    {
        $user = AuthenticationController::getInstance()->getCurrentUser();
        if ($user->is_admin || SpiceACL::getInstance()->checkAccess($this, 'moduleadmin')) return;

        $employeeId = $user->parent_type == self::PARENT_EMPLOYEES ? $user->parent_id : null;
        $hasRole = match ($role) {
            self::ROLE_MANAGER  => !empty($employeeId) && $employeeId == $this->manager_id,
            self::ROLE_EMPLOYEE => !empty($employeeId) && $employeeId == $this->parent_id,
            default             => $user->id == $this->assigned_user_id,
        };
        if (!$hasRole) {
            throw new ForbiddenException("only the $role of the objective plan can do this");
        }
    }

    /**
     * the not deleted plans of a parent overlapping the period, newest first
     * @param string $parentType
     * @param string $parentId
     * @param string|null $dateStart
     * @param string|null $dateEnd
     * @return ManagementObjectivePlan[]
     * @throws Exception when the plans cannot be read
     */
    public static function findPlans(string $parentType, string $parentId, ?string $dateStart, ?string $dateEnd): array
    {
        $db = DBManagerFactory::getInstance();
        $where = "managementobjectiveplans.parent_type = '{$db->quote($parentType)}' AND managementobjectiveplans.parent_id = '{$db->quote($parentId)}'";
        $plans = BeanFactory::newBean('ManagementObjectivePlans')->get_full_list('managementobjectiveplans.date_start DESC', $where) ?: [];
        return array_values(array_filter($plans, fn(ManagementObjectivePlan $plan): bool => $plan->overlaps($dateStart, $dateEnd)));
    }

    /**
     * a new draft plan of the employee for the period, named after the year of its start in the language of the current user
     * @param SpiceBean $employee
     * @param string|null $dateStart
     * @param string|null $dateEnd
     * @return ManagementObjectivePlan
     * @throws Exception when the plan cannot be saved
     */
    public static function createForEmployee(SpiceBean $employee, ?string $dateStart, ?string $dateEnd): ManagementObjectivePlan
    {
        $user = AuthenticationController::getInstance()->getCurrentUser();
        $language = $user->getPreference('language') ?: LanguageManager::getDefaultLanguage();

        /** @var ManagementObjectivePlan $plan */
        $plan = BeanFactory::newBean('ManagementObjectivePlans');
        $plan->name = trim(SpiceLanguageManager::getInstance()->getLabel('LBL_MANAGEMENTOBJECTIVEPLAN_EMPLOYEE_NAME', $language) . ' ' . substr((string)$dateStart, 0, 4));
        $plan->parent_type = self::PARENT_EMPLOYEES;
        $plan->parent_id = $employee->id;
        $plan->date_start = $dateStart;
        $plan->date_end = $dateEnd;
        $plan->save();

        return $plan;
    }

    /**
     * the user standing for the employee
     * @param string $employeeId
     * @return User|null
     * @throws Exception when the users cannot be read
     */
    public static function findUserOfEmployee(string $employeeId): ?User
    {
        $db = DBManagerFactory::getInstance();
        $users = BeanFactory::newBean('Users')->get_full_list('', "users.parent_type = 'Employees' AND users.parent_id = '{$db->quote($employeeId)}'");
        return !empty($users) ? $users[0] : null;
    }

    /**
     * the employee of the superior of the user standing for the employee, null when there is none
     * @param string $employeeId
     * @return string|null
     * @throws Exception when the users cannot be read
     */
    public static function getSuperiorEmployeeId(string $employeeId): ?string
    {
        $user = self::findUserOfEmployee($employeeId);
        $superior = $user && !empty($user->reports_to_id) ? BeanFactory::getBean('Users', $user->reports_to_id, ['encode' => false]) : false;
        return $superior && $superior->parent_type == self::PARENT_EMPLOYEES && !empty($superior->parent_id) ? $superior->parent_id : null;
    }
}
