/**
 * @module ModuleReports
 */
import {Component, computed, input, output} from '@angular/core';
import {ReporterListFieldI, ReporterSortInfoI} from "../interfaces/reports.interfaces";

/**
 * renders the header of a column of a report list with its sort direction and sort position; a click on a sortable column changes the sort
 */
@Component({
    selector: 'reporter-presentation-header-cell',
    templateUrl: '../templates/reporterpresentationheadercell.html',
    standalone: false
})
export class ReporterPresentationHeaderCell {
    /**
     * the column
     */
    public field = input.required<ReporterListFieldI>();

    /**
     * how the column is sorted, undefined when it is not
     */
    public sortInfo = input<ReporterSortInfoI>();

    /**
     * the alignment classes of the column
     */
    public displayClass = input<string>('');

    /**
     * emits when the user clicks a sortable column
     */
    public sort$ = output<void>();

    /**
     * whether the user may sort by the column: it is sorted in the report or set sortable
     */
    public isSortable = computed<boolean>(() => ['asc', 'desc', 'sortable'].includes(this.field().sort));

    /**
     * the icon of the sort direction
     */
    public sortIcon = computed<string>(() => this.sortInfo()?.direction == 'desc' ? 'arrowdown' : 'arrowup');

    /**
     * whether the sort position is shown, only when more than one column is sorted
     */
    public showPosition = computed<boolean>(() => (this.sortInfo()?.count ?? 0) > 1);
}
