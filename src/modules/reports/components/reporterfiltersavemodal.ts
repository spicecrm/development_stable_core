/**
 * @module ModuleReports
 */
import {Component, ComponentRef, computed, inject, output, signal} from '@angular/core';
import {session} from '../../../services/session.service';
import {ReporterSavedFilterSaveI} from '../interfaces/reports.interfaces';

/**
 * asks for the name of a new saved filter and, for an administrator, whether it is global
 */
@Component({
    selector: 'reporter-filter-save-modal',
    templateUrl: '../templates/reporterfiltersavemodal.html',
    standalone: false
})
export class ReporterFilterSaveModal {

    /**
     * emits the name and the global flag when the user saves
     */
    public response = output<ReporterSavedFilterSaveI>();

    /**
     * the modal wrapper reference, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the name of the new saved filter
     */
    public name = signal<string>('');

    /**
     * whether every user of the report sees the filter
     */
    public isGlobal = signal<boolean>(false);

    /**
     * whether the current user may make the filter global
     */
    public readonly isAdmin: boolean = !!inject(session).authData.admin;

    /**
     * whether the filter can be saved, i.e. it has a name
     */
    public canSave = computed<boolean>(() => this.name().trim().length > 0);

    /**
     * emits the entered values and closes the modal
     */
    public save(): void {
        if (!this.canSave()) return;
        this.response.emit({name: this.name().trim(), is_global: this.isAdmin && this.isGlobal()});
        this.close();
    }

    /**
     * closes the modal without saving
     */
    public close(): void {
        this.self.destroy();
    }
}
