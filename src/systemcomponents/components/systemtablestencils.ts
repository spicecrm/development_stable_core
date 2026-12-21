/**
 * @module SystemComponents
 */
import {Component, computed, input, numberAttribute} from '@angular/core';

/**
 * a generic loading table component that renders a set of rows with stencils that are fading out, following changes of the number of columns and rows
 */
@Component({
    selector: '[system-table-stencils]',
    templateUrl: '../templates/systemtablestencils.html',
    standalone: false
})
export class SystemTableStencils {

    /**
     * the number of columns to be rendered, at least one
     */
    public columns = input<number, number | string>(1, {transform: numberAttribute});

    /**
     * the number of rows to be rendered, at least one
     */
    public rows = input<number, number | string>(5, {transform: numberAttribute});

    /**
     * is set to true expects the table to have a tools column and adds a separate column for the tools without a stencil in it
     */
    public tools = input<boolean>(false);

    /**
     * if set to true expects the table to have a select column and renders a column in the beginning without a stencil
     */
    public select = input<boolean>(false);

    /**
     * if set to true expects the table to have a line number column
     */
    public rownumbers = input<boolean>(false);

    /**
     * if set to true expects the table to have a drag handle column
     */
    public dragHandles = input<boolean>(false);

    /**
     * the numbers of the columns rendered, starting at one
     */
    public colArray = computed<number[]>(() => this.buildSequence(this.columns()));

    /**
     * the rows rendered with their opacity, fading out from the first row
     */
    public rowArray = computed<{index: number, style: {opacity: number}}[]>(() => this.buildSequence(this.rows()).map(index => ({index, style: this.linestyle(index)})));

    /**
     * the numbers from one to the given count, at least one
     * @param count
     */
    private buildSequence(count: number): number[] {
        return Array.from({length: Math.max(1, count || 0)}, (_, index) => index + 1);
    }

    /**
     * returns an opacity depending on the row index
     * @param index the number of the row to be rendered
     */
    private linestyle(index: number): {opacity: number} {
        return {
            opacity: 0.2 + (0.8 / index)
        };
    }
}
