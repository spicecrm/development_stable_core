/**
 * @module ModuleReports
 */
import {
    AfterViewInit,
    ChangeDetectionStrategy,
    ChangeDetectorRef,
    Component,
    Injector,
    OnDestroy,
    OnInit,
    QueryList,
    ViewChildren
} from '@angular/core';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {modal} from '../../../services/modal.service';
import {toast} from '../../../services/toast.service';
import {backend} from '../../../services/backend.service';
import {reporterconfig} from '../services/reporterconfig';
import {SystemResizeDirective} from "../../../directives/directives/systemresize";
import {ReporterInteractionDimensionI, ReporterInteractionKeyI, ReporterListFieldI, ReporterRunBodyI, ReporterSortInfoI, ReporterSortItemI} from "../interfaces/reports.interfaces";
import {Subscription} from "rxjs";
import {switchMap} from "rxjs/operators";

/**
 * renders the standard view for a report which is a simple column based view
 */
@Component({
    selector: 'reporter-detail-presentation-standard',
    templateUrl: '../templates/reporterdetailpresentationstandard.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class ReporterDetailPresentationStandard implements AfterViewInit, OnInit, OnDestroy {
    /**
     * reference id will be sent with each backend request to enable canceling the pending requests
     */
    public httpRequestsRefID: string = window._.uniqueId('reporter_presentation_http_ref_');

    /**
     * holds the presentation params decoded as set in the report
     */
    public presParams: any = {};
    /**
     * holds the presentation Data as returned form the backend
     */
    public presData: any = {};
    /**
     * save the report fields data
     */
    public fieldsData: any = {};
    /**
     * check for changes in the override alignment
     */
    public overrideAlignChanged: boolean = false;
    /**
     * save the report fields data
     */
    public fieldsDisplayClasses: any = {};
    /**
     * save total with of the reports fields
     */
    public totalWidth: number = 0;
    /**
     * save show/hide footer boolean
     */
    public showFooter: boolean = true;
    /**
     * indicates that the view is loading
     */
    public isLoading: boolean = true;
    /**
     * the sorts of the list in their sequence; null until the configured sorts of the report are read
     */
    public sortItems: ReporterSortItemI[] | null = null;
    /**
     * whether the user changed the sort, only then the list is sent with the request
     */
    public isSortChanged: boolean = false;
    /**
     * how each sorted column is sorted, by field id
     */
    public sortInfos: Record<string, ReporterSortInfoI> = {};
    /**
     * save the display fields for template
     */
    public displayFields: any[] = [];

    /**
     * the number of stencil rows rendered while records load and none are shown yet
     */
    public readonly STENCIL_ROWS: number = 10;

    /**
     * holds the resize directive elements - table header
     */
    @ViewChildren(SystemResizeDirective) public resizeElements: QueryList<SystemResizeDirective>;
    /**
     * save the current page number for pagination
     */
    public currentPage: number = 1;
    /**
     * holds any subscription
     */
    public subscriptions = new Subscription();

    constructor(public language: language,
                public model: model,
                public modal: modal,
                public injector: Injector,
                public backend: backend,
                public reporterconfig: reporterconfig,
                public cdRef: ChangeDetectorRef,
                public toast: toast) {
        this.subscriptions.add(
            this.reporterconfig.refresh$.subscribe({
                next: event => {
                    if (event) {
                        this.getPresentation();
                    } else {
                        this.handleCancel();
                    }
                }
            })
        );
    }

    /**
     * returns the set listentries from the pres params if set ... by default 25
     */
    get listEntries() {
        try {
            return this.presParams.pluginData.standardViewProperties.listEntries;
        } catch (e) {
            return 25;
        }
    }

    /**
     * returns a formatted string for the records from and to that are to be displayed
     */
    get displayRecords() {
        let startRecords = (this.currentPage - 1) * this.listEntries + 1;
        let endRecords = this.currentPage * this.listEntries;

        return startRecords + ' - ' + (endRecords > this.presData.count ? this.presData.count : endRecords);
    }

    /**
     * whether the user may save the layout: needs the edit right on the report
     */
    get canSave(): boolean {
        return this.model.checkAccess('edit');
    }

    /**
     * check function if the previous button should be disabled
     */
    get prevDisabled() {
        return this.currentPage <= 1;
    }

    /**
     * check function if the next button should be disabled
     */
    get nextDisabled() {
        return this.currentPage * this.listEntries >= this.presData.count;
    }

    public ngOnInit() {
        this.presParams = this.model.getField('presentation_params');
    }

    public ngAfterViewInit() {
        this.getPresentation();
    }

    /**
     * unsubscribe from any subscriptions, cancelling a pending load, which no longer counts as loading
     */
    public ngOnDestroy(): void {
        this.subscriptions.unsubscribe();
        this.backend.cancelPendingRequests([this.httpRequestsRefID]);
        this.reporterconfig.isLoading.presentation = false;
    }

    /**
     * fetches the presentation with the user filters and the runtime filters of the report
     */
    public getPresentation() {
        this.isLoading = true;
        this.reporterconfig.isLoading.presentation = true;
        this.setPlaceholderFields();
        this.cdRef.detectChanges();

        const body: ReporterRunBodyI = {
            ...this.reporterconfig.getRunBody(),
            start: (this.currentPage - 1) * this.listEntries,
            limit: this.listEntries,
            parentbeanId: (this.model as any).parentBeanId,
            parentbeanModule: (this.model as any).parentBeanModule
        };

        if (this.isSortChanged) {
            body.sort = JSON.stringify(this.sortItems.map(item => ({property: item.fieldid, direction: item.direction.toUpperCase()})));
        }

        this.backend.cancelPendingRequests([this.httpRequestsRefID]);

        // checking if override alignement is changed
        this.backend.getRequest(`module/KReports/${this.model.id}`).pipe(
            switchMap(res => {
                if (res.reportoptions !== "") this.overrideAlignChanged = true;
                return this.backend.postRequest(`module/KReports/${this.model.id}/presentation`, {}, body, this.httpRequestsRefID);
            })
        ).subscribe({
            next: (presData: any) => {

                this.presData = [];
                this.cdRef.detectChanges();

                if (!presData) return;

                // get field width if not previous set
                if (this.totalWidth == 0) {
                    for (let field of presData.reportmetadata.fields) {
                        this.fieldsData[field.fieldid] = field;
                        this.fieldsDisplayClasses[field.fieldid] = this.generateFieldDisplayClass(field);
                        this.totalWidth += field.width;
                    }
                }

                if (this.overrideAlignChanged) {
                    for (let field of presData.metaData.gridColumns) {
                        this.fieldsDisplayClasses[field.dataIndex] = this.generateFieldDisplayClass(field);
                    }
                }

                this.presData = presData;

                this.setDisplayFields();
                this.processPresData();

                this.isLoading = false;
                this.reporterconfig.isLoading.presentation = false;
                this.cdRef.detectChanges();
            },
            error: () => {
                this.toast.sendToast('ERR_LOADING_RECORD', 'error');
                this.isLoading = false;
                this.reporterconfig.isLoading.presentation = false;
                this.cdRef.detectChanges();
            }
        });
    }

    /**
     * filters the report by a clicked cell when the report enables the click filters: a cell of a dimension stands for its value, any other cell for the whole row; a click on a link in the cell is left to the link
     * @param event
     * @param record the row of the cell
     * @param field the list field of the column
     */
    public onCellClick(event: MouseEvent, record: {[fieldId: string]: unknown}, field: {fieldid: string}): void {
        if (!this.reporterconfig.clickFilters()) return;
        this.emitCellInteraction(event, record, field, false);
    }

    /**
     * opens the drilldowns of the report for the row on a right click, the browser menu stays when the report has no drilldown or the click is on a link
     * @param event
     * @param record the row of the cell
     * @param field the list field of the column
     */
    public onCellContextMenu(event: MouseEvent, record: {[fieldId: string]: unknown}, field: {fieldid: string}): void {
        if (!this.reporterconfig.drilldown()) return;
        if (this.emitCellInteraction(event, record, field, true)) event.preventDefault();
    }

    /**
     * emits the click on a cell as interaction, false when the click is not passed on
     * @param event
     * @param record the row of the cell
     * @param field the list field of the column
     * @param drilldown true for a right click, which opens the drilldowns
     */
    private emitCellInteraction(event: MouseEvent, record: {[fieldId: string]: unknown}, field: {fieldid: string}, drilldown: boolean): boolean {
        const key = record.interactionkey as ReporterInteractionKeyI;
        if (!this.reporterconfig.interactionKeys() || !key || (event.target as HTMLElement).closest('a, button')) return false;

        const dimensions: ReporterInteractionDimensionI[] = this.presData.interaction?.dimensions ?? [];
        const clicked = dimensions.find(dimension => dimension.fieldid == field.fieldid && dimension.path in key);
        const paths = clicked ? [clicked.path] : Object.keys(key);
        const labels = Object.fromEntries(paths.map(path => {
            const fieldId = dimensions.find(dimension => dimension.path == path)?.fieldid;
            const field = this.presData.reportmetadata?.fields?.find(reportField => reportField.fieldid == fieldId);
            const value = record[fieldId] ?? key[path] ?? '';
            return [path, field ? this.reporterconfig.getFieldDisplayValue(field, value) : String(value)];
        }));

        this.reporterconfig.interaction$.next({key, paths, labels, dimensions, drilldown});
        return true;
    }

    /**groupByValue
     * public method that can be overwritten
     */
    public processPresData() {
        return;
    }

    /*
    * A function that defines how to track changes for items in the iterable (ngForOf).
    * https://angular.io/api/common/NgForOf#properties
    * @param index
    * @param item
    * @return index
    */
    public trackByFn(index, item) {
        return item.id;
    }

    /**
     * true while records load, the table renders stencil rows below its headers meanwhile
     */
    get isShowingStencils(): boolean {
        return this.isLoading;
    }

    /**
     * the number of stencil rows rendered while records load: as many as are shown, so the table keeps its height, otherwise a default number
     */
    get stencilRowCount(): number {
        return this.presData?.records?.length || this.STENCIL_ROWS;
    }

    /**
     * the list fields of the report in the order of their sequence, as the report record holds them before its data is loaded
     */
    protected getListFieldsInSequence(): ReporterListFieldI[] {
        const listFields: ReporterListFieldI[] = this.model.getField('listfields') ?? [];

        return [...listFields].sort((first, second) => Number(first.sequence) - Number(second.sequence));
    }

    /**
     * renders the headers from the list fields of the report until the data with the field metadata arrived, only before the first load
     */
    public setPlaceholderFields(): void {
        if (this.displayFields.length > 0) return;

        this.initializeSort(this.getListFieldsInSequence());
        this.displayFields = this.getListFieldsInSequence().filter(field => field.display == 'yes');
        for (let field of this.displayFields) {
            this.fieldsData[field.fieldid] = field;
            this.fieldsDisplayClasses[field.fieldid] = this.generateFieldDisplayClass(field);
        }
    }

    /**
     * set presentation fields from report metadata
     */
    public setDisplayFields() {

        this.displayFields = [];
        this.cdRef.detectChanges();

        if (!this.presData.reportmetadata || !this.presData.reportmetadata.fields) return;

        this.displayFields = this.presData.reportmetadata.fields
            .filter(field => field.display == 'yes')
            .sort((a, b) => !!a.sequence && !!b.sequence ? parseInt(a.sequence, 10) > parseInt(b.sequence, 10) ? 1 : -1 : 0);

        this.cdRef.detectChanges();

    }

    /**
     * generate additional display classes for the header field
     * @param field
     */
    public generateFieldDisplayClass(field) {
        let classes = [];


        if(!this.overrideAlignChanged || !field.align) {
            switch (field.type) {
                case 'currency':
                case 'currencyint':
                    classes.push('slds-grid_align-end');
                    break;
                case 'enum':
                case 'multienum':
                case 'radioenum':
                    classes.push('slds-grid_align-center');
                    break;
            }
        } else {
            switch (field.align) {
                case 'right':
                    classes.push('slds-grid_align-end');
                    break;
                case 'center':
                    classes.push('slds-grid_align-center');
                    break;
                case 'left':
                    // left is the grid default - no alignment class needed
                    break;
            }
        }

        return classes.join(' ');
    }

    /**
     * reads the configured sorts of the report in their sort sequence, once
     * @param fields the list fields of the report
     */
    public initializeSort(fields: ReporterListFieldI[]): void {
        if (this.sortItems !== null) return;

        const priority = (field: ReporterListFieldI): number => field.sortpriority === '' || field.sortpriority === undefined || field.sortpriority === null ? Number.MAX_SAFE_INTEGER : Number(field.sortpriority);
        this.sortItems = fields
            .filter(field => field.sort == 'asc' || field.sort == 'desc')
            .map((field, index) => ({field, index}))
            .sort((a, b) => priority(a.field) - priority(b.field) || a.index - b.index)
            .map(entry => ({fieldid: entry.field.fieldid, direction: entry.field.sort as 'asc' | 'desc'}));
        this.setSortInfos();
    }

    /**
     * rebuilds the sort direction and position of the sorted columns for their headers
     */
    public setSortInfos(): void {
        this.sortInfos = {};
        this.sortItems.forEach((item, index) => this.sortInfos[item.fieldid] = {direction: item.direction, position: index + 1, count: this.sortItems.length});
    }

    /**
     * changes the sort by a column like in a list: an unsorted column is added ascending at the end, ascending turns descending, descending removes it; reloads the list
     * @param field
     */
    public toggleSort(field: ReporterListFieldI): void {
        if (!['asc', 'desc', 'sortable'].includes(field.sort)) return;

        const items = [...(this.sortItems ?? [])];
        const index = items.findIndex(item => item.fieldid == field.fieldid);
        if (index < 0) {
            items.push({fieldid: field.fieldid, direction: 'asc'});
        } else if (items[index].direction == 'asc') {
            items[index] = {fieldid: field.fieldid, direction: 'desc'};
        } else {
            items.splice(index, 1);
        }

        this.sortItems = items;
        this.isSortChanged = true;
        this.setSortInfos();
        this.currentPage = 1;
        this.getPresentation();
    }

    /**
     * handles the resize event and recalculates the width of the various columns
     */
    public onresize() {
        let elementWidths = {};
        let totalwidth = 0;

        this.resizeElements.forEach(element => {
            let elementWidth = element.getElementWidth();
            totalwidth += elementWidth;
            elementWidths[element.resizeid] = element.getElementWidth();
        });

        for (let fieldid in this.fieldsData) {
            if (!this.fieldsData.hasOwnProperty(fieldid)) continue;
            this.fieldsData[fieldid].width = Math.round((elementWidths[fieldid] / totalwidth) * 100);
        }

        this.totalWidth = 100;
    }

    /**
     * saves the current layout
     */
    public saveLayout() {
        if (this.model.checkAccess('edit')) {
            let layoutdata = [];
            for (let field of this.model.getField('listfields').filter(field => field.display != 'hidden')) {
                layoutdata.push({
                    dataIndex: field.fieldid,
                    width: this.fieldsData[field.fieldid].width,
                    sequence: parseInt(this.fieldsData[field.fieldid].sequence, 10),
                    isHidden: this.fieldsData[field.fieldid].display != 'yes'
                });
            }
            this.backend.postRequest('module/KReports/' + this.model.id + '/plugins/standard/layout', {}, {layout: layoutdata}).subscribe(result => {
                if (result.success) {
                    this.toast.sendToast('Layout saved');
                }
            });
        }
    }

    /**
     * navigate tot he first page
     */
    public firstPage() {
        this.currentPage = 1;
        this.getPresentation();
    }

    /**
     * navigate to the previous page
     */
    public prevPage() {
        this.currentPage--;
        this.getPresentation();
    }

    /**
     * navigate to the next page
     */
    public nextPage() {
        this.currentPage++;
        this.getPresentation();
    }

    /**
     * navigate to the last page
     */
    public lastPage() {
        this.currentPage = Math.ceil(this.presData.count / this.listEntries);
        this.getPresentation();
    }

    /**
     * opens the select fields modal
     */
    public selectFields() {
        this.modal.openModal('ReporterDetailSelectFieldsModal', true, this.injector).subscribe(modalref => {
            modalref.instance.presentationFields = this.presData.reportmetadata.fields;
            modalref.instance.dataChanged$.subscribe(res => {
                if (res) {
                    this.setDisplayFields();
                }
            });
        });
    }

    /**
     * handle canceling the get request
     */
    public handleCancel() {
        this.isLoading = false;
        this.reporterconfig.isLoading.presentation = false;
        this.backend.cancelPendingRequests([this.httpRequestsRefID]);
        this.cdRef.detectChanges();
    }
}
