/**
 * @module ModuleReportsDesigner
 */
import {Component, Input, OnInit, ChangeDetectionStrategy, inject} from '@angular/core';
import {language} from "../../../services/language.service";
import {ReportsDesignerService} from "../services/reportsdesigner.service";
import {modelutilities} from "../../../services/modelutilities.service";
import {modal} from "../../../services/modal.service";
import {model} from "../../../services/model.service";
import {ReporterCustomFunctionI, ReporterListFieldI} from "../../reports/interfaces/reports.interfaces";

/**
 * the expert settings of a column of the report designer: fixed value, value type, a prebuilt or own custom function with the filling of empty date periods, and formula
 */
@Component({
    selector: '[reports-designer-manipulate-table-row-expansion]',
    templateUrl: '../templates/reportsdesignermanipulatetablerowexpansion.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReportsDesignerManipulateTableRowExpansion implements OnInit {

    /**
     * the column whose settings are edited
     */
    @Input() public listItem: ReporterListFieldI = {} as ReporterListFieldI;

    /**
     * the prebuilt custom functions offered for the type of the field of the column
     */
    public offeredFunctions: ReporterCustomFunctionI[] = [];

    /**
     * whether the chosen prebuilt function groups a date by a period, so its empty periods can be filled
     */
    public isPeriodFunction: boolean = false;

    /**
     * whether the chosen prebuilt function takes a parameter, the JSON path
     */
    public hasFunctionParameter: boolean = false;

    /**
     * the references of the where conditions of the report, whose range the empty periods can be filled for
     */
    public conditionReferences: string[] = [];

    /**
     * the translation service
     */
    public language = inject(language);

    /**
     * the model utilities
     */
    public modelUtilities = inject(modelutilities);

    /**
     * the modal service
     */
    public modal = inject(modal);

    /**
     * the model of the report
     */
    public model = inject(model);

    /**
     * the state of the report designer
     */
    public reportsDesignerService = inject(ReportsDesignerService);

    /**
     * whether the empty periods of the column are filled
     */
    get isFillingEmptyPeriods(): boolean {
        return this.listItem.fillemptyperiods == 'yes';
    }

    /**
     * fills the empty periods of the column or stops it
     * @param value
     */
    set isFillingEmptyPeriods(value: boolean) {
        this.listItem.fillemptyperiods = value ? 'yes' : '';
    }

    /**
     * reads the custom functions offered for the type of the field of the column and the references of the where conditions
     */
    public ngOnInit(): void {
        this.offeredFunctions = this.reportsDesignerService.getOfferedFunctions(this.listItem.path);
        this.isPeriodFunction = this.isPeriod(this.listItem.customfunction);
        this.hasFunctionParameter = !!this.reportsDesignerService.getCustomFunction(this.listItem.customfunction)?.hasparameter;
        const whereConditions: {reference?: string}[] = this.model.getField('whereconditions') ?? [];
        this.conditionReferences = [...new Set(whereConditions.map(condition => condition.reference).filter(reference => !!reference))];
    }

    /**
     * whether the column uses a prebuilt custom function instead of own SQL
     */
    get isPrebuiltFunction(): boolean {
        return !!this.listItem.customfunction;
    }

    /**
     * chooses own SQL (custom) or a prebuilt function for the column, clearing the settings of the other choice
     * @param mode custom or the name of a prebuilt function
     */
    public setFunctionMode(mode: string): void {
        this.listItem.customfunction = mode == 'custom' ? '' : mode;
        if (mode != 'custom') this.listItem.customsqlfunction = '';
        this.hasFunctionParameter = !!this.reportsDesignerService.getCustomFunction(this.listItem.customfunction)?.hasparameter;
        if (!this.hasFunctionParameter) {
            this.listItem.customfunctionparameter = '';
            this.listItem.customfunctionschemaid = '';
        }
        this.isPeriodFunction = this.isPeriod(this.listItem.customfunction);
        if (!this.isPeriodFunction) this.isFillingEmptyPeriods = false;
    }

    /**
     * whether the prebuilt function with the given name groups a date by a period
     * @param name
     */
    private isPeriod(name: string): boolean {
        return !!this.reportsDesignerService.getCustomFunction(name)?.isperiod;
    }
}
