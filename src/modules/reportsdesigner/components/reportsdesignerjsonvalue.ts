/**
 * @module ModuleReportsDesigner
 */
import {Component, computed, inject, input, OnInit, signal} from '@angular/core';
import {configurationService} from '../../../services/configuration.service';
import {language} from '../../../services/language.service';
import {JsonSchemaI} from '../../../services/interfaces.service';
import {reporterconfig} from '../../reports/services/reporterconfig';
import {ReporterJsonSchemaPathI, ReporterListFieldI} from '../../reports/interfaces/reports.interfaces';

/**
 * the JSON value a column or condition reads: a select of the JSON schemas, locked while a path is set, and a select of the values of that schema, or a free JSON path without schema
 */
@Component({
    selector: 'reports-designer-json-value',
    templateUrl: '../templates/reportsdesignerjsonvalue.html',
    standalone: false
})
export class ReportsDesignerJsonValue implements OnInit {

    /**
     * the column or where condition whose schema and JSON path are edited
     */
    public item = input.required<Pick<ReporterListFieldI, 'customfunctionschemaid' | 'customfunctionparameter'>>();

    /**
     * the id of the selected JSON schema, empty for a free path
     */
    public schemaId = signal<string>('');

    /**
     * the JSON path
     */
    public path = signal<string>('');

    /**
     * the language service translating the titles of the properties
     */
    public language = inject(language);

    /**
     * the defined JSON schemas ordered by label
     */
    public schemas: JsonSchemaI[] = [...inject(configurationService).getJsonSchemas()].sort((a, b) => (a.label ?? '').localeCompare(b.label ?? ''));

    /**
     * resolves the values of a JSON schema
     */
    private reporterConfig = inject(reporterconfig);

    /**
     * the values of the selected schema, the title translated
     */
    public schemaPaths = computed<ReporterJsonSchemaPathI[]>(() =>
        this.reporterConfig.getJsonSchemaPaths(this.schemaId()).map(item => ({...item, title: item.title ? this.language.getLabel(item.title) : ''}))
    );

    /**
     * reads the schema and the path of the item
     */
    public ngOnInit(): void {
        this.schemaId.set(this.item().customfunctionschemaid ?? '');
        this.path.set(this.item().customfunctionparameter ?? '');
    }

    /**
     * selects the schema the values are offered from, clearing the path
     * @param schemaId
     */
    public setSchema(schemaId: string): void {
        this.schemaId.set(schemaId);
        this.item().customfunctionschemaid = schemaId;
        this.setPath('');
    }

    /**
     * sets the JSON path on the item
     * @param path
     */
    public setPath(path: string): void {
        this.path.set(path);
        this.item().customfunctionparameter = path;
    }
}
