/**
 * @module ModuleMaintenance
 */
import {Component, computed, DestroyRef, effect, inject, OnInit, signal, untracked, WritableSignal} from '@angular/core';
import {takeUntilDestroyed, toSignal} from '@angular/core/rxjs-interop';
import {CdkDragDrop, moveItemInArray} from '@angular/cdk/drag-drop';
import {model} from '../../../services/model.service';
import {language} from '../../../services/language.service';
import {toast} from '../../../services/toast.service';
import {MaintenanceService} from '../services/maintenance.service';
import {MaintenanceTaskStepRecordI} from '../interfaces/maintenance.interfaces';

/**
 * lists the steps of a maintenance task for review, with their plan when the task covers several, and lets them be reordered by drag and drop until the task is started
 */
@Component({
    selector: 'maintenance-task-steps-panel',
    templateUrl: '../templates/maintenancetaskstepspanel.html',
    standalone: false
})
export class MaintenanceTaskStepsPanel implements OnInit {
    /**
     * the maintenance task
     */
    public model = inject(model);

    /**
     * the steps of the task in their sequence
     */
    public steps: WritableSignal<MaintenanceTaskStepRecordI[]> = signal<MaintenanceTaskStepRecordI[]>([]);

    /**
     * whether the steps are loading or a new order is being saved
     */
    public isBusy: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the data of the task as it changes
     */
    private taskData = toSignal<Record<string, unknown>>(this.model.data$, {requireSync: true});

    /**
     * whether the order can still be changed: the task is planned or deferred and has not been started
     */
    public isSortable = computed(() => ['planned', 'deferred'].includes(this.taskData().status as string) && !this.taskData().date_started);

    /**
     * whether the steps come from several plans, so each shows its plan
     */
    public isCombined = computed(() => new Set(this.steps().map(step => step.maintenanceplan_id ?? '')).size > 1);

    /**
     * the translated step types by their value
     */
    public stepTypes: Record<string, string> = {};

    /**
     * loads and saves the steps
     */
    private maintenance = inject(MaintenanceService);

    /**
     * translates the step types
     */
    private language = inject(language);

    /**
     * reports a failed save
     */
    private toast = inject(toast);

    /**
     * ends the requests when the panel goes
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the steps again whenever the plans of the task were changed
     */
    private reloadOnPlanChange = effect(() => {
        const changed = this.maintenance.plansChangedTaskId();
        if (changed.taskId && changed.taskId === this.model.id) untracked(() => this.loadSteps());
    });

    /**
     * reads the step types and loads the steps
     */
    public ngOnInit(): void {
        this.stepTypes = this.language.getDisplayOptions('maintenance_step_types') as Record<string, string>;
        this.loadSteps();
    }

    /**
     * moves a dropped step to its new position and saves the new sequence of the steps right away
     * @param event
     */
    public onDrop(event: CdkDragDrop<MaintenanceTaskStepRecordI[]>): void {
        if (event.previousIndex === event.currentIndex) return;
        const steps = [...this.steps()];
        moveItemInArray(steps, event.previousIndex, event.currentIndex);
        this.isBusy.set(true);
        this.maintenance.saveStepOrder(steps).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
            next: ordered => {
                this.steps.set(ordered);
                this.isBusy.set(false);
            },
            error: () => {
                this.toast.sendToast(this.language.getLabel('ERR_NETWORK'), 'error');
                this.loadSteps();
            }
        });
    }

    /**
     * loads the steps of the task
     */
    private loadSteps(): void {
        this.maintenance.loadSteps(this.model.id).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(steps => {
            this.steps.set(steps);
            this.isBusy.set(false);
        });
    }
}
