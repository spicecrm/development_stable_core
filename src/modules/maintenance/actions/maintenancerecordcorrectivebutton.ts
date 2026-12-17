/**
 * @module ModuleMaintenance
 */
import {Component, inject, Injector} from '@angular/core';
import {model} from '../../../services/model.service';
import {language} from '../../../services/language.service';
import {relatedmodels} from '../../../services/relatedmodels.service';
import {ObjectActionSetItemBase} from '../../../objectcomponents/interfaces/objectactionsetitembase';

/**
 * action of the maintenance task list of an asset or equipment that opens a new corrective task for a repair that was not planned, then reloads the list
 */
@Component({
    selector: 'maintenance-record-corrective-button',
    templateUrl: '../templates/maintenancerecordcorrectivebutton.html',
    standalone: false
})
export class MaintenanceRecordCorrectiveButton extends ObjectActionSetItemBase {

    /**
     * names the new task after its maintenance type
     */
    private language = inject(language);

    /**
     * the parent of the model of the new task
     */
    private injector = inject(Injector);

    /**
     * the task list of the asset or equipment, reloaded after the task is saved
     */
    private relatedmodels = inject(relatedmodels, {optional: true});

    /**
     * disabled without the right to create maintenance tasks or while the asset or equipment is not saved yet
     */
    public get disabled(): boolean {
        return !this.metadata.checkModuleAcl('MaintenanceTasks', 'create') || !this.model.id;
    }

    /**
     * opens the edit modal of a new corrective task of the asset or equipment and reloads the task list once it is saved
     */
    public execute(): void {
        const task: model = Injector.create({providers: [{provide: model}], parent: this.injector}).get(model);
        task.module = 'MaintenanceTasks';
        task.addModel('', null, {
            name: this.language.getFieldDisplayOptionValue('MaintenanceTasks', 'maintenance_type', 'corrective'),
            maintenance_type: 'corrective', parent_type: this.model.module, parent_id: this.model.id, parent_name: this.model.getField('name')
        }, true).subscribe(saved => {
            if (saved) this.relatedmodels?.getData().subscribe();
        });
    }
}
