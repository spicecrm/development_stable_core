/**
 * @module ModuleReports
 */
import {Component, EventEmitter, Input, OnInit, Output, ChangeDetectionStrategy} from '@angular/core';
import {metadata} from '../../../services/metadata.service';
import {model} from '../../../services/model.service';
import {language} from '../../../services/language.service';
import {backend} from '../../../services/backend.service';

import {reporterconfig} from '../services/reporterconfig';
import {Observable} from 'rxjs';
import {ReporterSavedFilterI} from '../interfaces/reports.interfaces';

/**
 * dropdown of the saved filters of a report that applies the selected one to the user filters
 */
@Component({
    selector: 'reporter-filter-saved-filters',
    templateUrl: '../templates/reporterfiltersavedfilters.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReporterFilterSavedFilters implements OnInit {

    @Output() public selectFilterChange: EventEmitter<any> = new EventEmitter<any>();
    @Input() public reportId: string = '';
    @Input() public _selectedFilterId: string = '';

    /**
     * the saved filters of the current user and the global ones
     */
    public savedFilters: ReporterSavedFilterI[] = [];

    constructor(public metadata: metadata, public model: model, public language: language, public reporterconfig: reporterconfig, public backend: backend) {

    }

    /**
     * @return selectedFilter: string
     */
    get selectedFilter() {
        return this._selectedFilterId;
    }

    /**
     * set selected filter and emit the change and set the saved filter in reportconfig service
     * @param filterId: string
     */
    set selectedFilter(filterId) {
        this._selectedFilterId = filterId;
        if (this._selectedFilterId.length == 0) {
            this.reporterconfig.setDefaultUserFilter();
            this.selectFilterChange.emit(null);
        } else {
            this.selectFilterChange.emit(filterId);
            this.savedFilters.some(filter => {
                if (filter.savedfilter_id == filterId) {
                    this.reporterconfig.setSavedFilter(JSON.parse(filter.selectedfilters));
                    return true;
                }
            });
        }
    }

    /**
     * @return isDisabled: boolean
     */
    get isDisabled() {
        return this.savedFilters.length == 0;
    }

    /**
     * load the savedFilters
     */
    public ngOnInit() {
        this.loadSavedFilters().subscribe(filters => this.savedFilters = filters ?? []);
    }

    /**
     * reloads the saved filters and selects the given one without applying it again, e.g. after it was saved with the current filters
     * @param filterId the id of the saved filter to select
     */
    public reload(filterId: string): void {
        this.loadSavedFilters().subscribe(filters => {
            this.savedFilters = filters ?? [];
            this._selectedFilterId = filterId;
            this.selectFilterChange.emit(filterId);
        });
    }

    /**
     * the saved filters of the current user and the global ones
     */
    private loadSavedFilters(): Observable<ReporterSavedFilterI[]> {
        return this.backend.getRequest(`module/KReports/${this.reportId}/plugins/ksavedfilters/filters`, {assigneduserid: 'own'});
    }
}
