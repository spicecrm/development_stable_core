/**
 * @module ModuleReportsDesigner
 */
import {Component, Input, ChangeDetectionStrategy} from '@angular/core';
import {language} from "../../../services/language.service";
import {model} from "../../../services/model.service";
import {CdkDragDrop, moveItemInArray} from "@angular/cdk/drag-drop";
import {ReportsDesignerService} from "../services/reportsdesigner.service";
import {ReporterListFieldI} from "../../reports/interfaces/reports.interfaces";

@Component({
    selector: 'reports-designer-present-item-table',
    templateUrl: '../templates/reportsdesignerpresentitemtable.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReportsDesignerPresentItemTable {
    /**
     * show/hide function field
     */
    @Input() public showFunction: boolean = false;

    /**
     * show/hide width field
     */
    @Input() public showWidth: boolean = true;

    constructor(public language: language, public model: model, public reportsDesignerService: ReportsDesignerService) {
    }

    /**
     * @return listfields: object[]
     */
    get listFields() {
        return this.reportsDesignerService.listFields;
    }

    /**
     * A function that defines how to track changes for items in the iterable (ngForOf).
     * https://angular.io/api/common/NgForOf#properties
     * @param index
     * @param item
     * @return index
     */
    public trackByFn(index, item) {
        return item.fieldid;
    }

    /**
     * moves a column to its new position; the sort sequence is set in its own column and stays as it is
     * @param dragEvent
     */
    public onDrop(dragEvent: CdkDragDrop<ReporterListFieldI[]>): void {
        moveItemInArray(dragEvent.container.data, dragEvent.previousIndex, dragEvent.currentIndex);
        this.model.setField('listfields', [...dragEvent.container.data]);
    }

    /**
     * @set field.link: string
     */
    public setFieldLink(field, value) {
        field.link = value ? 'yes' : 'no';
    }
}
