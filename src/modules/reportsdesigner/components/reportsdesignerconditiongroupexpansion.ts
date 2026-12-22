/**
 * @module ModuleReportsDesigner
 */
import {Component, Input, OnInit, ChangeDetectionStrategy} from '@angular/core';
import {language} from '../../../services/language.service';
import {model} from "../../../services/model.service";
import {ReportsDesignerService} from "../services/reportsdesigner.service";
import {ReporterCustomFunctionI, ReporterListFieldI} from "../../reports/interfaces/reports.interfaces";

@Component({
    selector: 'reports-designer-condition-group-expansion',
    templateUrl: '../templates/reportsdesignerconditiongroupexpansion.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReportsDesignerConditionGroupExpansion implements OnInit {

    /**
     * @input whereCondition: object
     */
    @Input() public whereCondition: any;

    public contextUsed: boolean = false;

    /**
     * the prebuilt custom functions offered for the type of the field of the condition
     */
    public offeredFunctions: ReporterCustomFunctionI[] = [];

    /**
     * whether the chosen prebuilt function takes a parameter, the JSON path
     */
    public hasFunctionParameter: boolean = false;

    constructor(public language: language,
                public reportsDesignerService: ReportsDesignerService,
                public model: model) {
    }

    /**
     * disable the required checkbox if we are on a root elemet
     */
    get requiredEnabled() {
        return this.whereCondition.path.split('::').length > 2;
    }

    /**
     * @param value boolean
     * @set jointype = 'required' | 'optional'
     */
    set joinType(value) {
        this.whereCondition.jointype = value ? 'required' : 'optional';
    }

    /**
     * @return jointype: boolean
     */
    get joinType() {
        return this.whereCondition.jointype == 'required';
    }

    /**
     * whether the reference can not be changed: the condition uses a reference itself, or another condition or the fill range of a column refers to it
     */
    get referenceDisabled(): boolean {
        if (this.whereCondition.operator == 'reference') return true;
        if (!this.whereCondition.reference) return false;
        const isUsedByCondition = (this.model.getField('whereconditions') ?? [])
            .some(condition => this.whereCondition.fieldid != condition.fieldid && condition.operator == 'reference' && condition.value == this.whereCondition.reference);
        const isUsedByFillRange = (this.model.getField('listfields') ?? [])
            .some((listField: ReporterListFieldI) => listField.fillemptyperiods == 'yes' && listField.fillrange == this.whereCondition.reference);
        return isUsedByCondition || isUsedByFillRange;
    }

    /**
     * reads the context use and the custom functions offered for the type of the field of the condition
     */
    public ngOnInit(): void {
        this.setContextReferenceUse();
        this.offeredFunctions = this.reportsDesignerService.getOfferedFunctions(this.whereCondition.path);
        this.hasFunctionParameter = !!this.reportsDesignerService.getCustomFunction(this.whereCondition.customfunction)?.hasparameter;
    }

    /**
     * chooses own SQL (custom) or a prebuilt function for the field of the condition, clearing the settings of the other choice
     * @param mode custom or the name of a prebuilt function
     */
    public setFunctionMode(mode: string): void {
        this.whereCondition.customfunction = mode == 'custom' ? '' : mode;
        if (mode != 'custom') this.whereCondition.customSqlQuery = '';
        this.hasFunctionParameter = !!this.reportsDesignerService.getCustomFunction(this.whereCondition.customfunction)?.hasparameter;
        if (!this.hasFunctionParameter) {
            this.whereCondition.customfunctionparameter = '';
            this.whereCondition.customfunctionschemaid = '';
        }
    }

    /**
     * set the contextUsed to true if the chart of any visualization panel is run with the context of the condition
     */
    public setContextReferenceUse(): void {
        const visualizationParams = this.model.getField('visualization_params');
        if (!visualizationParams || !this.whereCondition.context) return;

        this.contextUsed = Object.values(visualizationParams).some((panel: {plugin?: string, [settings: string]: unknown}) =>
            (panel?.[panel?.plugin] as {context?: string} | undefined)?.context == this.whereCondition.context
        );
    }
}
