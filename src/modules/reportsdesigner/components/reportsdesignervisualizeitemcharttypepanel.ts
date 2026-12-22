/**
 * @module ModuleReportsDesigner
 */
import {Component, EventEmitter, Input, Output, ChangeDetectionStrategy} from '@angular/core';
import {language} from "../../../services/language.service";
import {ReportsDesignerService} from "../services/reportsdesigner.service";

@Component({
    selector: 'reports-designer-visualize-item-chart-type-panel',
    templateUrl: '../templates/reportsdesignervisualizeitemcharttypepanel.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReportsDesignerVisualizeItemChartTypePanel {

    /**
     * @input dimensionsOptions: object[]
     */
    @Input() public typeOptions: any[] = [];
    /**
     * @input dimensionsOptions: object[]
     */
    @Input() public dimensionsOptions: any[] = [];
    /**
     * @input properties: object
     */
    @Input() public properties: any = {};

    constructor(public language: language, public reportsDesignerService: ReportsDesignerService) {
    }

    /**
     * @return typeOptionsFiltered: object[]
     */
    get typeOptionsFiltered() {
        return this.typeOptions.filter(typeOption => typeOption.dimensions.indexOf(this.properties.dims) > -1);
    }

    /*
    * A function that defines how to track changes for items in the iterable (ngForOf).
    * https://angular.io/api/common/NgForOf#properties
    * @param index
    * @param item
    * @return index
    */
    public trackByFnValue(index, item) {
        return item.value;
    }

}
