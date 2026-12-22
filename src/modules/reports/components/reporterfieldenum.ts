/**
 * @module ModuleReports
 */
import {Component, inject, OnInit} from '@angular/core';
import {reporterconfig} from "../services/reporterconfig";

/**
 * display formatted report record value with enum
 */
@Component({
    selector: 'reporter-field-enum',
    templateUrl: '../templates/reporterfieldenum.html',
    standalone: false
})
export class ReporterFieldEnum implements OnInit {
    /**
     * report full record
     */
    public record: any = {};
    /**
     * report field
     */
    public field: any = {};
    /**
     * display value
     */
    public value: string = '';
    /**
     * resolves the label of the raw enum value
     */
    private reporterconfig = inject(reporterconfig);

    /**
     * call to set the display value
     */
    public ngOnInit(): void {
        this.setFormattedFieldValue();
    }

    /**
     * set the label of the raw enum value of the record as display value
     */
    public setFormattedFieldValue(): void {
        this.value = this.reporterconfig.getFieldDisplayValue(this.field, this.record[this.field.fieldid]);
    }
}
