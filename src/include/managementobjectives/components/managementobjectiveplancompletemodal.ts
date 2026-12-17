/**
 * @module ModuleManagementObjectives
 */
import {Component, ComponentRef, computed, DestroyRef, inject, input, OnInit, output, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {finalize, map, switchMap} from 'rxjs/operators';
import {language} from '../../../services/language.service';
import {toast} from '../../../services/toast.service';
import {ManagementObjectivesService} from '../managementobjectives.service';
import {ManagementObjectiveI, ManagementObjectivePlanI} from '../interfaces/managementobjectives.interfaces';

/**
 * dialog to complete the review of a plan: shows the total, takes the overall comment and closes the plan, which archives and locks it
 */
@Component({
    selector: 'management-objective-plan-complete-modal',
    templateUrl: '../templates/managementobjectiveplancompletemodal.html',
    providers: [ManagementObjectivesService],
    standalone: false
})
export class ManagementObjectivePlanCompleteModal implements OnInit {

    /**
     * the id of the plan
     */
    public planId = input.required<string>();

    /**
     * emits the closed plan
     */
    public response = output<ManagementObjectivePlanI>();

    /**
     * the modal wrapper reference, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the objectives of the plan
     */
    public objectives = signal<ManagementObjectiveI[]>([]);

    /**
     * true for the plan of a company code, whose total is the average rating
     */
    public isScorecard = signal<boolean>(false);

    /**
     * the overall comment
     */
    public finalComment = signal<string>('');

    /**
     * true while the plan loads
     */
    public isLoading = signal<boolean>(true);

    /**
     * true while the plan is closed
     */
    public isSaving = signal<boolean>(false);

    /**
     * the total achievement in percent: weighted, or the average for a balanced scorecard
     */
    public total = computed(() => this.service.calculateTotal(this.objectives(), this.isScorecard()));

    /**
     * the width of the total bar, at most 100
     */
    public totalBarWidth = computed(() => Math.min(this.total() ?? 0, 100));

    /**
     * the number of objectives met or exceeded
     */
    public metCount = computed(() => this.objectives().filter(objective => !this.service.isEmpty(objective.rating) && Number(objective.rating) >= 100).length);

    /**
     * the number of objectives not met
     */
    public notMetCount = computed(() => this.objectives().filter(objective => !this.service.isEmpty(objective.rating) && Number(objective.rating) == 0).length);

    /**
     * true when every objective is rated, so the review can be completed
     */
    public isRated = computed(() => this.objectives().length > 0 && this.objectives().every(objective => !this.service.isEmpty(objective.rating)));

    /**
     * loads and saves the plan
     */
    private service = inject(ManagementObjectivesService);

    /**
     * shows errors
     */
    private toast = inject(toast);

    /**
     * resolves the error label
     */
    private language = inject(language);

    /**
     * ends the subscriptions with the dialog
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the plan and its objectives
     */
    public ngOnInit(): void {
        this.service.loadPlan(this.planId()).pipe(
            switchMap(plan => this.service.loadObjectives(plan.id).pipe(map(objectives => ({plan, objectives})))),
            finalize(() => this.isLoading.set(false)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(({plan, objectives}) => {
            this.finalComment.set(plan.final_comment ?? '');
            this.isScorecard.set(this.service.isScorecard(plan.parent_type));
            this.objectives.set(objectives);
        });
    }

    /**
     * closes the plan with the overall comment and closes the dialog; shows the error of the backend
     */
    public complete(): void {
        this.isSaving.set(true);
        this.service.savePlan(this.planId(), {final_comment: this.finalComment(), plan_status: 'reviewed'}).pipe(
            finalize(() => this.isSaving.set(false)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: plan => {
                this.response.emit(plan);
                this.close();
            },
            error: error => this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error', error?.error?.error?.message ?? '')
        });
    }

    /**
     * closes the dialog without completing the review
     */
    public close(): void {
        this.self.destroy();
    }
}
