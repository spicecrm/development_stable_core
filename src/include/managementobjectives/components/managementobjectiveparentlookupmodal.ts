/**
 * @module ModuleManagementObjectives
 */
import {Component, ComponentRef, input, output} from '@angular/core';
import {ManagementObjectiveCandidateGroupI, ManagementObjectiveCandidateI} from '../interfaces/managementobjectives.interfaces';

/**
 * lookup of the company objectives an objective can contribute to, grouped by plan and perspective
 */
@Component({
    selector: 'management-objective-parent-lookup-modal',
    templateUrl: '../templates/managementobjectiveparentlookupmodal.html',
    standalone: false
})
export class ManagementObjectiveParentLookupModal {

    /**
     * the company objectives by plan and perspective
     */
    public groups = input<ManagementObjectiveCandidateGroupI[]>([]);

    /**
     * the id of the company objective picked so far
     */
    public selectedId = input<string>('');

    /**
     * emits the picked company objective, or null to contribute to none
     */
    public response = output<ManagementObjectiveCandidateI | null>();

    /**
     * the modal wrapper reference, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * picks the company objective and closes the lookup
     * @param candidate
     */
    public pick(candidate: ManagementObjectiveCandidateI | null): void {
        this.response.emit(candidate);
        this.self.destroy();
    }

    /**
     * closes the lookup without a change
     */
    public close(): void {
        this.self.destroy();
    }
}
