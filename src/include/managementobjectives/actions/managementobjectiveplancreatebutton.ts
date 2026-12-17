/**
 * @module ModuleManagementObjectives
 */
import {Component, DestroyRef, inject, Injector} from '@angular/core';
import {outputToObservable, takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {Router} from '@angular/router';
import {switchMap} from 'rxjs/operators';
import {modal} from '../../../services/modal.service';
import {ObjectActionSetItemBase} from '../../../objectcomponents/interfaces/objectactionsetitembase';
import {ManagementObjectivePlanCreateModal} from '../components/managementobjectiveplancreatemodal';

/**
 * action in the plans of a company code or an employee creating the next plan; for an employee the dialog to set the objectives opens then
 */
@Component({
    selector: 'management-objective-plan-create-button',
    templateUrl: '../templates/managementobjectiveplancreatebutton.html',
    standalone: false
})
export class ManagementObjectivePlanCreateButton extends ObjectActionSetItemBase {

    /**
     * opens the dialogs
     */
    private modal = inject(modal);

    /**
     * the injector the dialogs are opened with
     */
    private injector = inject(Injector);

    /**
     * ends the subscriptions with the button
     */
    private destroyRef = inject(DestroyRef);

    /**
     * opens the new plan of an employee
     */
    private router = inject(Router);

    /**
     * disabled without the right to create objective plans
     */
    get disabled(): boolean {
        return !this.metadata.checkModuleAcl('ManagementObjectivePlans', 'create');
    }

    /**
     * opens the dialog to create the plan for the record, then for an employee the new plan to set its objectives
     */
    public execute(): void {
        this.modal.openStaticModal(ManagementObjectivePlanCreateModal, true, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.setInput('parentType', this.model.module);
                modalRef.setInput('parentId', this.model.id);
                return outputToObservable(modalRef.instance.response);
            }),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(plan => {
            if (this.model.module == 'Employees') this.router.navigate(['/module/ManagementObjectivePlans/' + plan.id]);
        });
    }
}
