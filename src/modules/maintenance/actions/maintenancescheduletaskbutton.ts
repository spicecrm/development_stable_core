/**
 * @module ModuleMaintenance
 */
import {Component, inject} from '@angular/core';
import {modal} from '../../../services/modal.service';
import {relatedmodels} from '../../../services/relatedmodels.service';
import {ObjectActionSetItemBase} from '../../../objectcomponents/interfaces/objectactionsetitembase';
import {MaintenanceScheduleTaskModal} from '../components/maintenancescheduletaskmodal';

/**
 * action of the maintenance task list of an asset or equipment that picks a maintenance plan and a date and creates the task of that plan, then reloads the list
 */
@Component({
    selector: 'maintenance-schedule-task-button',
    templateUrl: '../templates/maintenancescheduletaskbutton.html',
    standalone: false
})
export class MaintenanceScheduleTaskButton extends ObjectActionSetItemBase {

    /**
     * opens the schedule modal
     */
    private modal = inject(modal);

    /**
     * the task list of the asset or equipment, reloaded after a task is created
     */
    private relatedmodels = inject(relatedmodels, {optional: true});

    /**
     * disabled without the right to create maintenance tasks or while the asset or equipment is not saved yet
     */
    public get disabled(): boolean {
        return !this.metadata.checkModuleAcl('MaintenanceTasks', 'create') || !this.model.id;
    }

    /**
     * opens the schedule modal for the current asset or equipment and reloads the task list once the task is created
     */
    public execute(): void {
        this.modal.openStaticModal(MaintenanceScheduleTaskModal).subscribe(modalRef => {
            modalRef.instance.parentType = this.model.module;
            modalRef.instance.parentId = this.model.id;
            modalRef.instance.response.subscribe(() => this.relatedmodels?.getData().subscribe());
        });
    }
}
