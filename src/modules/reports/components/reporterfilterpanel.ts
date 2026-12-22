/**
 * @module ModuleReports
 */
import {Component, DestroyRef, EventEmitter, inject, Injector, Input, Output, ViewChild, ChangeDetectionStrategy} from '@angular/core';
import {outputToObservable, takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {switchMap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {language} from '../../../services/language.service';
import {modal} from '../../../services/modal.service';

import {reporterconfig} from '../services/reporterconfig';
import {backend} from "../../../services/backend.service";
import {toast} from "../../../services/toast.service";
import {ReporterFilterSavedFilters} from './reporterfiltersavedfilters';
import {ReporterFilterSaveModal} from './reporterfiltersavemodal';
import {ReporterSavedFilterSaveI} from '../interfaces/reports.interfaces';

/**
 * renders a panel with the dynamic filters for a report
 */
@Component({
    selector: 'reporter-filter-panel',
    templateUrl: '../templates/reporterfilterpanel.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReporterFilterPanel {
    /**
     * the dropdown of the saved filters, reloaded after a filter is saved
     */
    @ViewChild(ReporterFilterSavedFilters) public savedFiltersComponent: ReporterFilterSavedFilters;

    /**
     * an event emitter that emits when the filter is applied
     */
    @Output() public filterapplied: EventEmitter<any> = new EventEmitter<any>();

    /**
     * the integration params
     */
    @Input() public integrationparams: any = {};

    /**
     * the id of the saved filter selected in the dropdown
     */
    public selectedFilterId: string;

    /**
     * the modal service the save dialog is opened with
     */
    private modal = inject(modal);

    /**
     * the injector the save dialog is created with
     */
    private injector = inject(Injector);

    /**
     * ends the save when the panel closes
     */
    private destroyRef = inject(DestroyRef);

    constructor(public model: model,
                public language: language,
                public toast: toast,
                public backend: backend,
                public reporterconfig: reporterconfig) {

    }

    /**
     * @return whereConditions: object[]
     */
    get whereConditions() {
        return this.reporterconfig.userFilters;
    }

    /**
     * checks if the plugin to save filters is enabled for the report
     */
    get displaySavedFilters() {
        return !!this.integrationparams.activePlugins && !!this.integrationparams.activePlugins.ksavedfilters;
    }

    /**
     * when the filter is to be applied
     */
    public applyFilter() {
        this.filterapplied.emit(true);
        this.reporterconfig.refresh();
    }

    /**
     * keeps the id of the saved filter selected in the dropdown
     * @param filterId
     */
    public setSelectedFilterId(filterId: string): void {
        this.selectedFilterId = filterId;
    }

    /**
     * saves the current filters into the selected saved filter, or asks for the name of a new one when none is selected
     */
    public handleSave(): void {
        if (!this.selectedFilterId) {
            this.saveFilterAs();
        } else {
            this.saveFilter(this.selectedFilterId);
        }
    }

    /**
     * asks for the name of a new saved filter in a dialog, saves the current filters under it and selects it in the dropdown
     */
    public saveFilterAs(): void {
        const filterId = this.model.generateGuid();
        this.modal.openStaticModal(ReporterFilterSaveModal, true, this.injector).pipe(
            switchMap(modalRef => outputToObservable(modalRef.instance.response)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe((newFilter: ReporterSavedFilterSaveI) => this.saveFilter(filterId, newFilter));
    }

    /**
     * saves the current filters, a new saved filter when its name is given, then reloads the dropdown with the saved filter selected
     * @param id the id of the saved filter
     * @param newFilter the name and global flag of a new saved filter
     */
    public saveFilter(id: string, newFilter?: ReporterSavedFilterSaveI): void {
        const data = {
            ...(newFilter ? {...newFilter, isNew: true} : {}),
            selectedfilters: this.reporterconfig.userFilters.map(userFilter => ({
                fieldid: userFilter.fieldid,
                operator: userFilter.operator,
                value: userFilter.value,
                valuekey: userFilter.valuekey,
                valueto: userFilter.valueto,
                valuetokey: userFilter.valuetokey
            }))
        };

        this.backend.postRequest(`module/KReports/${this.model.id}/plugins/ksavedfilters/filters/${id}`, [], data).subscribe({
            next: res => {
                if (!res?.success) {
                    this.toast.sendToast(this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error');
                    return;
                }
                this.toast.sendToast(this.language.getLabel('LBL_DATA_SAVED'), 'success');
                this.selectedFilterId = id;
                this.savedFiltersComponent?.reload(id);
            },
            error: () => this.toast.sendToast(this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error')
        });
    }
}
