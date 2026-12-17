/**
 * @module ModuleMaintenance
 */
import {Component, inject, Injector, signal, WritableSignal} from '@angular/core';
import {ObjectActionSetItemBase} from '../../../objectcomponents/interfaces/objectactionsetitembase';
import {MaintenanceService} from '../services/maintenance.service';
import {MaintenanceTaskActionButtonConfigI, MaintenanceTaskActionI} from '../interfaces/maintenance.interfaces';

/**
 * action of the maintenance task header that runs one lifecycle action of the task (start, pause, defer, ...), shown only while that action is possible
 */
@Component({
    selector: 'maintenance-task-action-button',
    templateUrl: '../templates/maintenancetaskactionbutton.html',
    standalone: false
})
export class MaintenanceTaskActionButton extends ObjectActionSetItemBase {

    /**
     * the lifecycle action of the button, from the actionset item
     */
    public actionconfig: MaintenanceTaskActionButtonConfigI = {action: ''};

    /**
     * whether the action request is running
     */
    public isRunning: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * runs the action
     */
    private maintenance = inject(MaintenanceService);

    /**
     * the injector the reason modal is created in
     */
    private injector = inject(Injector);

    /**
     * the lifecycle action configured, undefined for an unknown one
     */
    public get action(): MaintenanceTaskActionI | undefined {
        return this.maintenance.getAction(this.actionconfig?.action);
    }

    /**
     * hidden while the record is edited or when the action is not possible in the state of the task
     */
    public get hidden(): boolean {
        return this.model.isEditing || !this.action || !this.maintenance.isActionAvailable(this.action, this.model.data);
    }

    /**
     * the base class keeps a hidden flag of its own, this action derives it from the task instead
     * @param value
     */
    public set hidden(value: boolean) {
        this._hidden = value;
    }

    /**
     * disabled without edit access or while the action request is running
     */
    public get disabled(): boolean {
        return super.disabled || this.isRunning();
    }

    /**
     * runs the action on the task, asking for reason and date first where it needs them
     */
    public execute(): void {
        if (!this.action || this.isRunning()) return;
        this.isRunning.set(true);
        this.maintenance.runAction(this.model, this.action, this.injector).subscribe({
            next: () => this.isRunning.set(false),
            error: () => this.isRunning.set(false),
            complete: () => this.isRunning.set(false)
        });
    }
}
