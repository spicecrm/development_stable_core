/**
 * @module ModuleManagementObjectives
 */
import {Component, computed, DestroyRef, inject, OnInit, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {finalize, map, switchMap, tap} from 'rxjs/operators';
import {language} from '../../../services/language.service';
import {modal} from '../../../services/modal.service';
import {model} from '../../../services/model.service';
import {toast} from '../../../services/toast.service';
import {ManagementObjectivesService} from '../managementobjectives.service';
import {
    ManagementObjectivePerspectiveGroupI,
    ManagementObjectivePlanI,
    ManagementObjectivePlanRoleT,
    ManagementObjectivePlanStatusT,
    ManagementObjectiveRatingLevelI,
    ManagementObjectiveRowI
} from '../interfaces/managementobjectives.interfaces';

/**
 * the results of the review of a plan: achieved values, ratings and the overall comment, rated in place while the plan is agreed; loads again whenever the plan record is loaded
 */
@Component({
    selector: 'management-objective-plan-results-panel',
    templateUrl: '../templates/managementobjectiveplanresultspanel.html',
    providers: [ManagementObjectivesService],
    standalone: false
})
export class ManagementObjectivePlanResultsPanel implements OnInit {

    /**
     * the objectives with their review
     */
    public rows = signal<ManagementObjectiveRowI[]>([]);

    /**
     * the overall comment of the review
     */
    public finalComment = signal<string>('');

    /**
     * the status of the plan
     */
    public planStatus = signal<ManagementObjectivePlanStatusT>(undefined);

    /**
     * the role of the current user on the plan
     */
    public role = signal<ManagementObjectivePlanRoleT>('none');

    /**
     * true while the objectives load the first time
     */
    public isLoading = signal<boolean>(true);

    /**
     * true while the ratings are edited
     */
    public isEditing = signal<boolean>(false);

    /**
     * true while the ratings are saved
     */
    public isSaving = signal<boolean>(false);

    /**
     * true for the plan of a company code: the results are shown as balanced scorecard by perspective
     */
    public isScorecard = signal<boolean>(false);

    /**
     * true while the plan is agreed and the user is its manager, its planner or HR
     */
    public isEditable = computed(() => this.planStatus() == 'agreed' && ['manager', 'planner', 'hr'].includes(this.role()));

    /**
     * the number of rated objectives
     */
    public ratedCount = computed(() => this.rows().filter(row => !this.service.isEmpty(row.rating)).length);

    /**
     * the total achievement in percent: weighted, or the average for a balanced scorecard
     */
    public total = computed(() => this.service.calculateTotal(this.rows(), this.isScorecard()));

    /**
     * the width of the total bar, at most 100
     */
    public totalBarWidth = computed(() => Math.min(this.total() ?? 0, 100));

    /**
     * the objectives by perspective of the balanced scorecard
     */
    public perspectiveGroups = computed<ManagementObjectivePerspectiveGroupI[]>(() => this.isScorecard() ? this.service.groupByPerspective(this.rows()) : []);

    /**
     * the levels of the rating scale
     */
    public scale: ManagementObjectiveRatingLevelI[] = [];

    /**
     * loads, calculates and saves the objectives
     */
    private service = inject(ManagementObjectivesService);

    /**
     * the plan record
     */
    private model = inject(model);

    /**
     * shows the saving dialog
     */
    private modal = inject(modal);

    /**
     * confirms the save and shows errors
     */
    private toast = inject(toast);

    /**
     * resolves the labels of the toasts
     */
    private language = inject(language);

    /**
     * ends the subscription with the panel
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the objectives each time the plan record is loaded
     */
    public ngOnInit(): void {
        this.scale = this.service.ratingScale;
        this.model.data$.pipe(
            tap(() => {
                this.finalComment.set(this.model.getField('final_comment') ?? '');
                this.planStatus.set(this.model.getField('plan_status'));
                this.isScorecard.set(this.service.isScorecard(this.model.getField('parent_type')));
                this.role.set(this.service.getRole(this.model.data as ManagementObjectivePlanI));
            }),
            switchMap(() => this.service.loadObjectives(this.model.id)),
            map(objectives => objectives.map(objective => ({...objective, isExpanded: !!objective.review_comment}))),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(rows => {
            if (!this.isEditing()) this.rows.set(rows);
            this.isLoading.set(false);
        });
    }

    /**
     * the index of the objective in the rows
     * @param row
     */
    public indexOfRow(row: ManagementObjectiveRowI): number {
        return this.rows().indexOf(row);
    }

    /**
     * changes fields of the objective at the index, recalculates its achievement and, unless chosen by hand, its rating
     * @param index
     * @param changes
     */
    public updateRow(index: number, changes: Partial<ManagementObjectiveRowI>): void {
        this.rows.update(rows => rows.map((row, rowIndex) => rowIndex == index ? this.service.recalculateReview({...row, ...changes}, 'rating' in changes) : row));
    }

    /**
     * drops the changes and loads the plan record again
     */
    public discard(): void {
        this.isEditing.set(false);
        this.model.getData(false);
    }

    /**
     * saves the ratings behind a saving dialog, confirms with a toast, ends the edit mode and loads the plan record again; shows the error of the backend
     */
    public save(): void {
        this.isSaving.set(true);
        const awaitStopper = this.modal.await('LBL_SAVING');
        this.service.saveObjectives(this.rows().map(row => this.service.toReviewData(row)), []).pipe(
            finalize(() => {
                this.isSaving.set(false);
                awaitStopper.emit(true);
            }),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: () => {
                this.toast.sendToast(this.language.getLabel('LBL_DATA_SAVED'), 'success');
                this.isEditing.set(false);
                this.model.getData(false);
            },
            error: error => this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error', error?.error?.error?.message ?? '')
        });
    }
}
