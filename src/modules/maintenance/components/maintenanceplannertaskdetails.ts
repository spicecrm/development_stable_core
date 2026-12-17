/**
 * @module ModuleMaintenance
 */
import {Component, computed, DestroyRef, effect, inject, input, output, signal, untracked, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {metadata} from '../../../services/metadata.service';
import {ObjectRecordPanelConfigI} from '../../../objectcomponents/interfaces/objectcomponents.interfaces';
import {MaintenancePlannerTaskI} from '../interfaces/maintenance.interfaces';

/**
 * the task selected on the planner board as a record panel like in the activity stream: its header fieldset linking to the record, its actionset and its details from the component config of the module
 */
@Component({
    selector: 'maintenance-planner-task-details',
    templateUrl: '../templates/maintenanceplannertaskdetails.html',
    providers: [model, view],
    standalone: false
})
export class MaintenancePlannerTaskDetails {
    /**
     * the task of the board
     */
    public task = input.required<MaintenancePlannerTaskI>();

    /**
     * emitted when the panel is closed
     */
    public close$ = output<void>();

    /**
     * the module of the tasks
     */
    private static readonly MODULE = 'MaintenanceTasks';

    /**
     * whether the record loads
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the record of the task
     */
    public model = inject(model);

    /**
     * the view of the panel, editable inline
     */
    private view = inject(view);

    /**
     * reads the component config
     */
    private metadata = inject(metadata);

    /**
     * ends the request when the panel goes
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the header fieldset, actionset and componentset of the panel, the actionset of the page header of the module when none is configured
     */
    public panelConfig = computed<ObjectRecordPanelConfigI>(() => {
        const module = MaintenancePlannerTaskDetails.MODULE;
        const config: ObjectRecordPanelConfigI = this.metadata.getComponentConfig('MaintenancePlannerTaskDetails', module) ?? {};
        return config.actionset ? config : {...config, actionset: this.metadata.getComponentConfig('ObjectPageHeader', module)?.actionset};
    });

    /**
     * loads the record whenever the board answers the task anew
     */
    constructor() {
        this.view.isEditable = true;
        this.view.displayLabels = true;
        effect(() => {
            const task = this.task();
            untracked(() => this.load(task));
        });
    }

    /**
     * closes the panel, ending an edit of the task
     */
    public close(): void {
        if (this.model.isEditing) this.model.cancelEdit();
        this.close$.emit();
    }

    /**
     * shows the values of the board at once and loads all fields of the record; an edit of the same task stays open
     * @param task
     */
    private load(task: MaintenancePlannerTaskI): void {
        const isSameTask = this.model.id === task.id;
        if (isSameTask && this.model.isEditing) return;
        if (this.model.isEditing) this.model.cancelEdit();
        this.view.setViewMode();
        this.model.module = MaintenancePlannerTaskDetails.MODULE;
        this.model.id = task.id;
        if (!isSameTask) {
            // the participants and conflicts of the board have another shape than the fields of the record
            const {participants, conflicts, ...fields} = task;
            this.model.setData(fields);
            this.isLoading.set(true);
        }
        this.model.getData(false, '', false).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
            next: () => this.isLoading.set(false),
            error: () => this.isLoading.set(false)
        });
    }
}
