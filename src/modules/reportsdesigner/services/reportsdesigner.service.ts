/**
 * @module ModuleReportsDesigner
 */
import {ChangeDetectorRef, EventEmitter, Injectable} from '@angular/core';
import {CdkDropList} from "@angular/cdk/drag-drop";
import {configurationService} from "../../../services/configuration.service";
import {backend} from "../../../services/backend.service";
import {modelutilities} from "../../../services/modelutilities.service";
import {model} from "../../../services/model.service";
import {metadata} from "../../../services/metadata.service";
import {language} from "../../../services/language.service";
import {ReporterCustomFunctionI} from "../../reports/interfaces/reports.interfaces";


@Injectable()
export class ReportsDesignerService {
    public treeCDKDragList: CdkDropList | string;
    public currentPath: any = {};
    public activeModule: any = {};
    public dragPlaceHolderNode: Node;
    public operatorCount: any = {};
    public operatorTypes: any = {};
    public operatorAssignments: any = {};
    /**
     * the prebuilt custom functions a column or condition can use
     */
    public customFunctions: ReporterCustomFunctionI[] = [];

    /**
     * the prebuilt custom functions offered for the field at the end of the path, by its field type
     * @param path the report path of the field, e.g. root:Accounts::field:name
     */
    public getOfferedFunctions(path: string): ReporterCustomFunctionI[] {
        const fieldType: string = this.getFieldType(path);
        if (!fieldType) return [];
        return this.customFunctions.filter(customFunction => customFunction.fieldtypes.length == 0 || customFunction.fieldtypes.includes(fieldType));
    }

    /**
     * the prebuilt custom function with the given name, undefined for none
     * @param name
     */
    public getCustomFunction(name: string): ReporterCustomFunctionI | undefined {
        return name ? this.customFunctions.find(customFunction => customFunction.name == name) : undefined;
    }

    /**
     * the type of the field at the end of the path, its reporter type when it has one, empty for a fixed value or an unknown field
     * @param path the report path of the field
     */
    public getFieldType(path: string): string {
        const pathParts: string[] = path?.split('::') ?? [];
        const fieldName: string = pathParts.at(-1)?.split(':')[1];
        const moduleParts: string[] = pathParts.at(-2)?.split(':') ?? [];
        const moduleName: string = moduleParts[0] == 'link' ? this.metadata.getFieldDefs(moduleParts[1], moduleParts[2])?.module : moduleParts[1];
        if (!fieldName || !moduleName) return '';
        const fieldDefs = this.metadata.getFieldDefs(moduleName, fieldName);
        return fieldDefs?.kreporttype || fieldDefs?.type || '';
    }

    /**
     * the field id of the column whose details are expanded in the manipulate tab
     */
    public manipulateExpandedItemId: string = '';
    public visualizeActiveLayoutItem: string = '';

    constructor(public configurationService: configurationService,
                public backend: backend,
                public cdr: ChangeDetectorRef,
                public model: model,
                public language: language,
                public metadata: metadata,
                public modelUtils: modelutilities) {
        this.loadReporterConfig();
    }

    /**
     * @return object[]
     */
    get listFields() {
        return this.model.getField('listfields');
    }

    /**
     * set the model listfields
     * @param value: object[]
     */
    set listFields(value) {
        this.model.setField('listfields', value);
    }

    /**
     * load plugins from component set
     * @input forComponent: string
     * @return plugins: object[]
     */
    public loadPlugins(forComponent) {
        const conf = this.metadata.getComponentConfig(forComponent, 'KReports');
        if (conf.componentset && conf.componentset.length > 0) {
            const items = this.metadata.getComponentSetObjects(conf.componentset);
            if (!items || items.length == 0) return;
            return items
                .filter(item => !!item.componentconfig)
                .map(item => ({
                    name: this.language.getLabel(item.componentconfig.name),
                    id: item.componentconfig.plugin,
                    component: item.componentconfig.component,
                    sequence: item.sequence
                }))
                .sort((a, b) => !isNaN(parseInt(a.sequence, 10)) && !isNaN(parseInt(b.sequence, 10)) ? +a.sequence > +b.sequence ? 1 : -1 : 0);
        }
    }

    /*
    * @param module: string
    * @param value: string
    * @set currentPath
    */
    public setCurrentPath(module, value) {
        return this.currentPath[module] = value;
    }
    /*
    * @return currentPath[module]: string
    */
    public getCurrentPath(module?) {
        return module ? this.currentPath[module] : this.activeModule ? this.currentPath[this.activeModule.module] : undefined;
    }

    /**
     * sets the operators and custom functions from the cached config at once, then from the backend, and caches them
     */
    public loadReporterConfig(): void {
        const reporterConfig = this.configurationService.getData('reporterConfig');
        if (reporterConfig?.customFunctions) this.setConfigs(reporterConfig);
        // always refreshed, so changes to the operators and custom functions show without clearing the browser cache
        this.backend.getRequest('module/KReports/core/whereoperators/all').subscribe(freshConfig => {
            this.configurationService.setData('reporterConfig', freshConfig);
            this.setConfigs(freshConfig);
        });
    }

    /*
    * @set operatorCount
    * @set operatorTypes
    * @set operatorAssignments
    */
    public setConfigs(config) {
        this.operatorCount = config.operatorCount;
        this.operatorTypes = config.operatorTypes;
        this.operatorAssignments = config.operatorAssignments;
        this.customFunctions = config.customFunctions ?? [];
    }

    /*
    * @removeChild dragPlaceHolderNode from containerElement
    * @reset dragPlaceHolderNode
    */
    public removePlaceHolderElement(containerElement) {
        if (this.dragPlaceHolderNode && containerElement.contains(this.dragPlaceHolderNode)) {
            containerElement.removeChild(this.dragPlaceHolderNode);
            this.dragPlaceHolderNode = undefined;
        }
    }

    /*
    * @return guid: string
    */
    public generateGuid() {
        return 'k' + this.modelUtils.generateGuid().replace(/-/g, '');
    }

}
