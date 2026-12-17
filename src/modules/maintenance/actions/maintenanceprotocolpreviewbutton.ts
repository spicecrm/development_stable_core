/**
 * @module ModuleMaintenance
 */
import {Component, inject} from '@angular/core';
import {backend} from '../../../services/backend.service';
import {navigationtab} from '../../../services/navigationtab.service';
import {ObjectActionSetItemBase} from '../../../objectcomponents/interfaces/objectactionsetitembase';
import {MaintenanceService} from '../services/maintenance.service';
import {MaintenanceTaskAttachmentI} from '../interfaces/maintenance.interfaces';

/**
 * action of a maintenance task in a list that opens the preview of its stored protocol, shown only for a completed task
 */
@Component({
    selector: 'maintenance-protocol-preview-button',
    templateUrl: '../templates/maintenanceprotocolpreviewbutton.html',
    standalone: false
})
export class MaintenanceProtocolPreviewButton extends ObjectActionSetItemBase {

    /**
     * the acl action the button needs on the task
     */
    public aclAction: string = 'view';

    /**
     * loads the files of the task
     */
    private backend = inject(backend);

    /**
     * opens the file preview
     */
    private maintenance = inject(MaintenanceService);

    /**
     * the navigation tab the preview opens in as a subtab
     */
    private navigationtab = inject(navigationtab, {optional: true});

    /**
     * hidden unless the task is completed
     */
    public get hidden(): boolean {
        return this.model.getField('status') != 'completed';
    }

    /**
     * the base class keeps a hidden flag of its own, this action derives it from the task instead
     * @param value
     */
    public set hidden(value: boolean) {
    }

    /**
     * opens the preview of the protocol, the first PDF file of the task
     */
    public execute(): void {
        this.backend.getRequest(`common/spiceattachments/module/MaintenanceTasks/${this.model.id}`).subscribe((attachments: MaintenanceTaskAttachmentI[]) => {
            const protocol = (attachments ?? []).find(attachment => attachment.file_mime_type == 'application/pdf');
            if (protocol) this.maintenance.openFilePreview(`attachment/${protocol.id}/MaintenanceTasks/${this.model.id}`, this.navigationtab?.tabid);
        });
    }
}
