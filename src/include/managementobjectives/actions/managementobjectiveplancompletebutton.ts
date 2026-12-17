/**
 * @module ModuleManagementObjectives
 */
import {Component, ComponentRef, DestroyRef, inject, Injector} from '@angular/core';
import {outputToObservable, takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {switchMap} from 'rxjs/operators';
import {modal} from '../../../services/modal.service';
import {model} from '../../../services/model.service';
import {ManagementObjectivePlanCompleteModal} from '../components/managementobjectiveplancompletemodal';
import {ManagementObjectiveStatusNetworkItemI} from '../interfaces/managementobjectives.interfaces';

/**
 * status network component closing the review of an objective plan through the dialog with the total and the final comment
 */
@Component({
    selector: 'management-objective-plan-complete-button',
    templateUrl: '../templates/managementobjectiveplancompletebutton.html',
    standalone: false
})
export class ManagementObjectivePlanCompleteButton {

    /**
     * the transition of the status network, set by the status network button
     */
    public item: ManagementObjectiveStatusNetworkItemI;

    /**
     * the reference of the component, set by the status network button
     */
    public self: ComponentRef<this>;

    /**
     * the plan
     */
    private model = inject(model);

    /**
     * opens the dialog
     */
    private modal = inject(modal);

    /**
     * the injector the dialog is opened with
     */
    private injector = inject(Injector);

    /**
     * ends the subscription with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * opens the dialog to close the review and loads the plan again once it is closed
     */
    public execute(): void {
        this.modal.openStaticModal(ManagementObjectivePlanCompleteModal, true, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.setInput('planId', this.model.id);
                return outputToObservable(modalRef.instance.response);
            }),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.model.getData(false));
    }
}
