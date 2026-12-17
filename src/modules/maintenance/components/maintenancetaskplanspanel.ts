/**
 * @module ModuleMaintenance
 */
import {Component, computed, DestroyRef, effect, inject, signal, untracked, WritableSignal} from '@angular/core';
import {takeUntilDestroyed, toSignal} from '@angular/core/rxjs-interop';
import {forkJoin} from 'rxjs';
import {model} from '../../../services/model.service';
import {language} from '../../../services/language.service';
import {toast} from '../../../services/toast.service';
import {MaintenanceService} from '../services/maintenance.service';
import {MaintenanceCombinedAssignmentI, MaintenanceTaskPlanI, MaintenanceTaskStepRecordI} from '../interfaces/maintenance.interfaces';

/**
 * lists the plans a maintenance task covers, its own and the ones combined into it, with the number of steps each brings; until the task is started further plans of its asset or equipment can be added and combined plans split off into a task of their own
 */
@Component({
    selector: 'maintenance-task-plans-panel',
    templateUrl: '../templates/maintenancetaskplanspanel.html',
    standalone: false
})
export class MaintenanceTaskPlansPanel {
    /**
     * the maintenance task
     */
    public model = inject(model);

    /**
     * whether the plans are loading or a change is being saved
     */
    public isBusy: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the plan assignments of the asset or equipment that can be added to the task
     */
    public addablePlans: WritableSignal<MaintenanceCombinedAssignmentI[]> = signal<MaintenanceCombinedAssignmentI[]>([]);

    /**
     * the assignments of the plans combined into the task
     */
    private combinedAssignments: WritableSignal<MaintenanceCombinedAssignmentI[]> = signal<MaintenanceCombinedAssignmentI[]>([]);

    /**
     * the steps of the task, to count them per plan
     */
    private steps: WritableSignal<MaintenanceTaskStepRecordI[]> = signal<MaintenanceTaskStepRecordI[]>([]);

    /**
     * the data of the task as it changes
     */
    private taskData = toSignal<Record<string, unknown>>(this.model.data$, {requireSync: true});

    /**
     * whether plans can be added and split off: the task is planned or deferred and not started
     */
    public isChangeable = computed(() => ['planned', 'deferred'].includes(this.taskData().status as string) && !this.taskData().date_started);

    /**
     * the plans of the task: its own first, then the combined ones
     */
    public plans = computed<MaintenanceTaskPlanI[]>(() => {
        const leadingId = (this.taskData().maintenanceplan_id as string) ?? '';
        const plans: MaintenanceTaskPlanI[] = leadingId
            ? [{planId: leadingId, planName: (this.taskData().maintenanceplan_name as string) ?? '', isLeading: true, stepCount: 0,
                assignmentId: (this.taskData().maintenanceplanassignment_id as string) ?? ''}]
            : [];
        for (const assignment of this.combinedAssignments()) {
            plans.push({planId: assignment.maintenanceplan_id, planName: assignment.maintenanceplan_name, isLeading: false, stepCount: 0, assignmentId: assignment.id});
        }
        return plans.map(plan => ({...plan, stepCount: this.steps().filter(step => step.maintenanceplan_id === plan.planId).length}));
    });

    /**
     * loads, adds and splits the plans
     */
    private maintenance = inject(MaintenanceService);

    /**
     * translates the confirmation of a split
     */
    private language = inject(language);

    /**
     * confirms a split
     */
    private toast = inject(toast);

    /**
     * ends the requests when the panel goes
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the plans now and again whenever the plans of the task were changed
     */
    private reloadOnChange = effect(() => {
        const changed = this.maintenance.plansChangedTaskId();
        if (!changed.taskId || changed.taskId === this.model.id) untracked(() => this.loadPlans());
    });

    /**
     * adds the plan of an assignment to the task
     * @param assignmentId
     */
    public addPlan(assignmentId: string): void {
        this.isBusy.set(true);
        this.maintenance.addPlan(this.model, assignmentId).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(isAdded => {
            if (!isAdded) this.isBusy.set(false);
        });
    }

    /**
     * takes a combined plan out of the task into a task of its own and reports the new task
     * @param plan
     */
    public splitPlan(plan: MaintenanceTaskPlanI): void {
        this.isBusy.set(true);
        this.maintenance.splitPlan(this.model, plan.assignmentId).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(newTask => {
            if (!newTask) {
                this.isBusy.set(false);
                return;
            }
            this.toast.sendToast(this.language.getLabel('MSG_MAINTENANCE_PLAN_SPLIT'), 'success', newTask.name);
        });
    }

    /**
     * loads the combined plans, the steps and the plans that can be added
     */
    private loadPlans(): void {
        this.isBusy.set(true);
        forkJoin([this.maintenance.loadCombinedAssignments(this.model.id), this.maintenance.loadSteps(this.model.id), this.maintenance.loadAddablePlans(this.model.id)])
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe(([assignments, steps, addable]) => {
                this.combinedAssignments.set(assignments);
                this.steps.set(steps);
                this.addablePlans.set(addable);
                this.isBusy.set(false);
            });
    }
}
