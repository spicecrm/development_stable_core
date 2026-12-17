/**
 * @module ModuleManagementObjectives
 */
import {inject, Injectable} from '@angular/core';
import {Observable, concat, defer, forkJoin, of} from 'rxjs';
import {last, map, switchMap} from 'rxjs/operators';
import {backend} from '../../services/backend.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {session} from '../../services/session.service';
import {
    ManagementObjectiveCalculationI,
    ManagementObjectiveCandidateGroupI,
    ManagementObjectiveCandidateI,
    ManagementObjectiveI,
    ManagementObjectivePerspectiveGroupI,
    ManagementObjectivePerspectiveI,
    ManagementObjectivePlanI,
    ManagementObjectivePlanRoleT,
    ManagementObjectiveRatingLevelI,
    ManagementObjectiveRowI
} from './interfaces/managementobjectives.interfaces';

/**
 * loads and saves objective plans and their objectives through the module routes, and calculates achievements and ratings as the backend does
 */
@Injectable()
export class ManagementObjectivesService {

    /**
     * sends the requests
     */
    private backend = inject(backend);

    /**
     * resolves the domain values and labels
     */
    private language = inject(language);

    /**
     * checks the module rights
     */
    private metadata = inject(metadata);

    /**
     * the current user and the employee the user stands for
     */
    private session = inject(session);

    /**
     * the rating scale, read once from the domain
     */
    private _ratingScale: ManagementObjectiveRatingLevelI[];

    /**
     * the active numeric levels of the rating domain, ordered by their sequence
     */
    get ratingScale(): ManagementObjectiveRatingLevelI[] {
        return this._ratingScale ??= this.language.getFieldDisplayOptions('ManagementObjectives', 'rating', true)
            .filter(option => option.status == 'a' && option.value !== '' && !isNaN(Number(option.value)))
            .map((option, index) => ({value: option.value, percent: Number(option.value), label: option.display, position: index + 1, title: `${option.display} (${option.value} %)`}));
    }

    /**
     * loads an objective plan
     * @param planId
     */
    public loadPlan(planId: string): Observable<ManagementObjectivePlanI> {
        return this.backend.getRequest(`module/ManagementObjectivePlans/${planId}`);
    }

    /**
     * loads the objectives of a plan in the order they were created
     * @param planId
     */
    public loadObjectives(planId: string): Observable<ManagementObjectiveI[]> {
        return this.loadRelated<ManagementObjectiveI>('ManagementObjectivePlans', planId, 'managementobjectives').pipe(
            map(objectives => objectives.map(objective => this.toNumbers(objective))
                .sort((a, b) => this.compareSequence(a, b) || (a.date_entered ?? '').localeCompare(b.date_entered ?? '') || a.id.localeCompare(b.id)))
        );
    }

    /**
     * orders objectives by their sequence, the ones without a sequence last
     * @param a
     * @param b
     */
    private compareSequence(a: ManagementObjectiveI, b: ManagementObjectiveI): number {
        const sequenceA = this.isEmpty(a.sequence) ? Number.MAX_SAFE_INTEGER : Number(a.sequence);
        const sequenceB = this.isEmpty(b.sequence) ? Number.MAX_SAFE_INTEGER : Number(b.sequence);
        return sequenceA - sequenceB;
    }

    /**
     * the objective with its numeric fields as numbers, empty values as empty strings
     * @param objective
     */
    private toNumbers(objective: ManagementObjectiveI): ManagementObjectiveI {
        const numeric = (value: number | string) => this.isEmpty(value) ? '' : Number(value);
        return {
            ...objective,
            weight: numeric(objective.weight),
            target_value: numeric(objective.target_value),
            actual_value: numeric(objective.actual_value),
            achievement_calculated: numeric(objective.achievement_calculated)
        };
    }

    /**
     * loads the objective plans of a company code or an employee, the latest first
     * @param parentType
     * @param parentId
     */
    public loadPlansOfParent(parentType: string, parentId: string): Observable<ManagementObjectivePlanI[]> {
        return this.loadRelated<ManagementObjectivePlanI>(parentType, parentId, 'managementobjectiveplans').pipe(
            map(plans => [...plans].sort((a, b) => (b.date_end ?? '').localeCompare(a.date_end ?? '')))
        );
    }

    /**
     * saves an objective plan and answers the saved plan
     * @param planId
     * @param data
     */
    public savePlan(planId: string, data: Partial<ManagementObjectivePlanI>): Observable<ManagementObjectivePlanI> {
        return this.backend.postRequest(`module/ManagementObjectivePlans/${planId}`, {}, data);
    }

    /**
     * saves the given objectives one after the other and deletes the removed ones, then answers true
     * @param objectives
     * @param deletedIds
     */
    public saveObjectives(objectives: Partial<ManagementObjectiveI>[], deletedIds: string[]): Observable<boolean> {
        const requests: Observable<unknown>[] = [
            ...deletedIds.map(id => defer(() => this.backend.deleteRequest(`module/ManagementObjectives/${id}`))),
            ...objectives.map(objective => defer(() => this.backend.postRequest(`module/ManagementObjectives/${objective.id}`, {}, objective)))
        ];
        return requests.length == 0 ? of(true) : concat(...requests).pipe(last(), map(() => true));
    }

    /**
     * loads the company objectives an objective of the plan can contribute to: those of active or reviewed company plans whose period overlaps the plan
     * @param plan
     */
    public loadCandidates(plan: ManagementObjectivePlanI): Observable<ManagementObjectiveCandidateI[]> {
        if (plan.parent_type != 'Employees') return of([]);
        return this.getCompanyCodeId(plan).pipe(
            switchMap(companyCodeId => companyCodeId ? this.loadPlansOfParent('CompanyCodes', companyCodeId) : of([])),
            map(plans => plans.filter(companyPlan => companyPlan.plan_status == 'agreed' && this.overlaps(companyPlan, plan))),
            switchMap(plans => plans.length == 0 ? of([]) : forkJoin(plans.map(companyPlan => this.loadObjectives(companyPlan.id).pipe(
                map(objectives => objectives.map(objective => this.toCandidate(objective, companyPlan)))
            )))),
            map(groups => groups.flat())
        );
    }

    /**
     * the candidates grouped by plan and perspective
     * @param candidates
     */
    public groupCandidates(candidates: ManagementObjectiveCandidateI[]): ManagementObjectiveCandidateGroupI[] {
        const groups = new Map<string, ManagementObjectiveCandidateGroupI>();
        for (const candidate of candidates) {
            const key = `${candidate.planId}|${candidate.category ?? ''}`;
            if (!groups.has(key)) {
                groups.set(key, {
                    planName: candidate.planName,
                    categoryLabel: candidate.category ? this.language.getFieldDisplayOptionValue('ManagementObjectives', 'category', candidate.category) : '',
                    candidates: []
                });
            }
            groups.get(key).candidates.push(candidate);
        }
        return [...groups.values()];
    }

    /**
     * the role of the current user on the plan; HR and administrators may act in every role
     * @param plan
     */
    public getRole(plan: ManagementObjectivePlanI): ManagementObjectivePlanRoleT {
        if (this.session.isAdmin || this.metadata.checkModuleAcl('ManagementObjectivePlans', 'moduleadmin')) return 'hr';
        const employeeId = this.session.authData.parent_type == 'Employees' ? this.session.authData.parent_id : '';
        if (plan.parent_type == 'CompanyCodes') return plan.assigned_user_id == this.session.authData.userId ? 'planner' : 'none';
        if (employeeId && employeeId == plan.manager_id) return 'manager';
        if (employeeId && employeeId == plan.parent_id) return 'employee';
        return 'none';
    }

    /**
     * the objective with its achievement calculated; a rating chosen by hand differing from the calculated one is marked overridden, otherwise the calculated rating is taken
     * @param row
     * @param isRatingChosen
     */
    public recalculateReview(row: ManagementObjectiveRowI, isRatingChosen: boolean): ManagementObjectiveRowI {
        const calculation = this.calculate(row);
        const achievement = calculation.achievement ?? '';
        if (isRatingChosen) {
            return {...row, achievement_calculated: achievement, rating_overridden: calculation.rating !== null && row.rating != calculation.rating ? 1 : 0};
        }
        const isOverridden = [1, '1', true].includes(row.rating_overridden);
        return {...row, achievement_calculated: achievement, rating: isOverridden || row.objective_type == 'qualitative' ? row.rating : calculation.rating ?? ''};
    }

    /**
     * calculates the achievement and the nearest rating level of an objective as the backend does on save
     * @param objective
     */
    public calculate(objective: Partial<ManagementObjectiveI>): ManagementObjectiveCalculationI {
        const achievement = this.calculateAchievement(objective);
        return {achievement, rating: achievement === null ? null : this.getNearestRating(achievement)};
    }

    /**
     * the sum of the weights of the objectives
     * @param objectives
     */
    public sumWeights(objectives: Partial<ManagementObjectiveI>[]): number {
        return objectives.reduce((sum, objective) => sum + (Number(objective.weight) || 0), 0);
    }

    /**
     * the total achievement: the results of the rated objectives, weighted, or their average for a balanced scorecard
     * @param objectives
     * @param isScorecard
     */
    public calculateTotal(objectives: Partial<ManagementObjectiveI>[], isScorecard: boolean = false): number | null {
        const rated = objectives.filter(objective => !this.isEmpty(objective.rating));
        if (rated.length == 0) return null;
        if (isScorecard) return Math.round(rated.reduce((sum, objective) => sum + Number(objective.rating), 0) / rated.length);
        return Math.round(rated.reduce((sum, objective) => sum + Number(objective.rating) * (Number(objective.weight) || 0) / 100, 0));
    }

    /**
     * true for the plan of a company code, whose objectives are arranged by the perspectives of a balanced scorecard instead of weighted
     * @param parentType the module the plan belongs to
     */
    public isScorecard(parentType: string): boolean {
        return parentType == 'CompanyCodes';
    }

    /**
     * the objectives by perspective of the balanced scorecard, plus those without a perspective when there are any
     * @param rows
     */
    public groupByPerspective<T extends ManagementObjectiveI>(rows: T[]): ManagementObjectivePerspectiveGroupI<T>[] {
        const perspectives = this.getPerspectives();
        const groups = perspectives.map(perspective => ({perspective, rows: rows.filter(row => row.category == perspective.value)}));
        const withoutPerspective = rows.filter(row => !perspectives.some(perspective => perspective.value == row.category));
        if (withoutPerspective.length == 0) return groups;
        return [...groups, {perspective: {value: '', label: this.language.getLabel('LBL_MANAGEMENTOBJECTIVES_NO_PERSPECTIVE'), icon: null}, rows: withoutPerspective}];
    }

    /**
     * the perspectives of the balanced scorecard with label and icon, in the order of the domain
     */
    public getPerspectives(): ManagementObjectivePerspectiveI[] {
        const validation = this.metadata.getFieldOptions('ManagementObjectives', 'category');
        return (validation ? Object.values(this.metadata.getDomainValidationValues(validation) ?? {}) : [])
            .filter(value => value.status == 'a')
            .sort((one, other) => (one.sequence ?? 0) - (other.sequence ?? 0))
            .map(value => ({value: value.enumvalue, label: this.language.getLabel(value.label), icon: value.icon || null}));
    }

    /**
     * a new empty objective of the plan, a quantity by default
     * @param id
     * @param plan
     * @param category the perspective of the balanced scorecard
     */
    public newObjective(id: string, plan: ManagementObjectivePlanI, category?: string): ManagementObjectiveRowI {
        return {id, name: '', managementobjectiveplan_id: plan.id, objective_type: 'quantity', target_direction: 'gte', category, isNew: true};
    }

    /**
     * the fields of an objective the objectives panel saves
     * @param row
     * @param sequence the position of the objective in the plan
     */
    public toTargetData(row: ManagementObjectiveRowI, sequence: number): Partial<ManagementObjectiveI> {
        const isQuantity = row.objective_type == 'quantity';
        return {
            id: row.id,
            name: row.name,
            description: row.description ?? '',
            category: row.category ?? '',
            managementobjectiveplan_id: row.managementobjectiveplan_id,
            objective_type: row.objective_type,
            parent_id: row.parent_id ?? '',
            target_direction: isQuantity ? row.target_direction : '',
            target_value: isQuantity ? row.target_value ?? '' : '',
            target_unit: isQuantity ? row.target_unit ?? '' : '',
            target_description: isQuantity ? '' : row.target_description ?? '',
            weight: row.weight ?? '',
            sequence
        };
    }

    /**
     * the fields of an objective the review dialog saves
     * @param row
     */
    public toReviewData(row: ManagementObjectiveRowI): Partial<ManagementObjectiveI> {
        return {
            id: row.id,
            actual_value: row.actual_value ?? '',
            actual_fulfilled: row.actual_fulfilled ?? '',
            actual_description: row.actual_description ?? '',
            rating: row.rating ?? '',
            review_comment: row.review_comment ?? ''
        };
    }

    /**
     * true for null, undefined and the empty string; 0 is a value
     * @param value
     */
    public isEmpty(value: unknown): boolean {
        return value === null || value === undefined || value === '';
    }

    /**
     * the achievement in %: actual / target for "at least", target / actual for "at most", 100 or 0 for binary objectives
     * @param objective
     */
    private calculateAchievement(objective: Partial<ManagementObjectiveI>): number | null {
        if (objective.objective_type == 'binary') {
            if (objective.actual_fulfilled == 'yes') return 100;
            return objective.actual_fulfilled == 'no' ? 0 : null;
        }
        if (objective.objective_type != 'quantity' || this.isEmpty(objective.actual_value) || this.isEmpty(objective.target_value)) return null;
        const target = Number(objective.target_value);
        const actual = Number(objective.actual_value);
        if (objective.target_direction == 'lte') return actual == 0 ? null : Math.round(target / actual * 100);
        return target == 0 ? null : Math.round(actual / target * 100);
    }

    /**
     * the level of the scale nearest to the achievement; on a tie the higher level
     * @param achievement
     */
    private getNearestRating(achievement: number): string | null {
        let nearest: ManagementObjectiveRatingLevelI = null;
        for (const level of this.ratingScale) {
            const distance = Math.abs(level.percent - achievement);
            const nearestDistance = nearest ? Math.abs(nearest.percent - achievement) : Infinity;
            if (distance < nearestDistance || (distance == nearestDistance && level.percent > nearest.percent)) nearest = level;
        }
        return nearest?.value ?? null;
    }

    /**
     * the company code of the employee of the plan
     * @param plan
     */
    private getCompanyCodeId(plan: ManagementObjectivePlanI): Observable<string> {
        return this.backend.getRequest(`module/Employees/${plan.parent_id}`).pipe(map((employee: {companycode_id?: string}) => employee.companycode_id ?? ''));
    }

    /**
     * true when the periods of both plans overlap
     * @param planA
     * @param planB
     */
    private overlaps(planA: ManagementObjectivePlanI, planB: ManagementObjectivePlanI): boolean {
        return planA.date_start <= planB.date_end && planB.date_start <= planA.date_end;
    }

    /**
     * the company objective as candidate to contribute to
     * @param objective
     * @param plan
     */
    private toCandidate(objective: ManagementObjectiveI, plan: ManagementObjectivePlanI): ManagementObjectiveCandidateI {
        return {
            id: objective.id,
            name: objective.name,
            category: objective.category,
            objective_type: objective.objective_type,
            target_direction: objective.target_direction,
            target_unit: objective.target_unit,
            planId: plan.id,
            planName: plan.name
        };
    }

    /**
     * loads the records of a link, up to 200
     * @param module
     * @param id
     * @param link
     */
    private loadRelated<T>(module: string, id: string, link: string): Observable<T[]> {
        return this.backend.getRequest(`module/${module}/${id}/related/${link}`, {limit: 200}).pipe(
            map((records: T[] | Record<string, T>) => Array.isArray(records) ? records : Object.values(records ?? {}))
        );
    }
}
