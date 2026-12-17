/**
 * @module ModuleMaintenance
 */
import {Component, computed, inject, input} from '@angular/core';
import {navigationtab} from '../../../services/navigationtab.service';
import {MaintenanceService} from '../services/maintenance.service';
import {MaintenanceReferenceFileEntryI, MaintenanceReferenceFilesI} from '../interfaces/maintenance.interfaces';

/**
 * lists the released documents and attached files of maintenance plans or plan steps as badges that open a preview in a subtab, with an overflow menu for those that do not fit
 */
@Component({
    selector: 'maintenance-reference-files',
    templateUrl: '../templates/maintenancereferencefiles.html',
    standalone: false
})
export class MaintenanceReferenceFiles {
    /**
     * the reference files to list, of one or several plans or plan steps
     */
    public fileSets = input<MaintenanceReferenceFilesI[]>([]);

    /**
     * the most files listed directly before the rest goes into the overflow menu
     */
    private static readonly maxVisibleFiles = 3;

    /**
     * opens the previews
     */
    private maintenance = inject(MaintenanceService);

    /**
     * the navigation tab the list is shown in, absent outside the tabbed navigation
     */
    private navigationtab = inject(navigationtab, {optional: true});

    /**
     * all files, per record the documents first and then the attached files
     */
    public entries = computed<MaintenanceReferenceFileEntryI[]>(() => this.fileSets().flatMap(fileSet => [
        ...fileSet.documents.map(file => ({file, isDocument: true, module: fileSet.module, parentId: fileSet.parentId})),
        ...fileSet.attachments.map(file => ({file, isDocument: false, module: fileSet.module, parentId: fileSet.parentId}))
    ]));

    /**
     * the files listed directly, all of them when they fit, otherwise one less to leave room for the overflow menu
     */
    public visibleEntries = computed<MaintenanceReferenceFileEntryI[]>(() => {
        const entries = this.entries();
        return entries.length <= MaintenanceReferenceFiles.maxVisibleFiles ? entries : entries.slice(0, MaintenanceReferenceFiles.maxVisibleFiles - 1);
    });

    /**
     * the files that do not fit and are listed in the overflow menu
     */
    public overflowEntries = computed<MaintenanceReferenceFileEntryI[]>(() => this.entries().slice(this.visibleEntries().length));

    /**
     * previews a file in a subtab: a document in its latest released revision, an attachment as it is
     * @param entry
     */
    public openFile(entry: MaintenanceReferenceFileEntryI): void {
        const route = entry.isDocument ? `attachment/Documents/${entry.file.id}/fieldname/file_released` : `attachment/${entry.file.id}/${entry.module}/${entry.parentId}`;
        this.maintenance.openFilePreview(route, this.navigationtab?.tabid);
    }
}
