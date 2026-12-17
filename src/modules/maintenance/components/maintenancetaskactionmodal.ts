/**
 * @module ModuleMaintenance
 */
import {Component, ComponentRef, inject, input, OnInit, output, signal, WritableSignal} from '@angular/core';
import {model} from '../../../services/model.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {view} from '../../../services/view.service';
import {MaintenanceTaskActionInputI} from '../interfaces/maintenance.interfaces';

/**
 * @ignore
 */
declare var moment: any;

/**
 * modal asking for the reason of a lifecycle action of a maintenance task, and for the new due date when the task is deferred
 */
@Component({
    selector: 'maintenance-task-action-modal',
    templateUrl: '../templates/maintenancetaskactionmodal.html',
    providers: [model, view],
    standalone: false
})
export class MaintenanceTaskActionModal implements OnInit {
    /**
     * the label of the action, shown as heading and on the confirm button
     */
    public actionLabel = input<string>('');

    /**
     * whether a new due date is asked for
     */
    public needsDate = input<boolean>(false);

    /**
     * emits the reason and the date when confirmed, nothing when closed
     */
    public response = output<MaintenanceTaskActionInputI>();

    /**
     * the reference the modal service sets, so the modal can close itself
     */
    public self: ComponentRef<this>;

    /**
     * the reason entered
     */
    public reason: WritableSignal<string> = signal<string>('');

    /**
     * holds the new due date in a task model, so the date field of the task edits it
     */
    public model = inject(model);

    /**
     * keeps the date field in edit mode
     */
    public view = inject(view);

    /**
     * converts the date to the backend format
     */
    private modelutilities = inject(modelutilities);

    /**
     * initializes the task model with the due date preset to tomorrow and opens it for editing
     */
    public ngOnInit(): void {
        this.model.module = 'MaintenanceTasks';
        this.model.initialize();
        this.model.setFields({date_planned: moment().add(1, 'day').seconds(0).milliseconds(0)});
        this.view.isEditable = true;
        this.view.setEditMode();
    }

    /**
     * whether a reason and, when asked for, a date are given
     */
    public get canConfirm(): boolean {
        return !!this.reason().trim() && (!this.needsDate() || !!this.model.getField('date_planned'));
    }

    /**
     * emits the reason and the date and closes
     */
    public confirm(): void {
        const datePlanned = this.needsDate() ? this.modelutilities.spice2backend('MaintenanceTasks', 'date_planned', this.model.getField('date_planned')) : '';
        this.response.emit({reason: this.reason().trim(), date_planned: datePlanned});
        this.self.destroy();
    }

    /**
     * closes without running the action
     */
    public cancel(): void {
        this.self.destroy();
    }
}
