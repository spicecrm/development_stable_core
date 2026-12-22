/**
 * @module ModuleReports
 */
import {Injectable, EventEmitter, inject, signal} from '@angular/core';
import {metadata} from '../../../services/metadata.service';
import {configurationService} from '../../../services/configuration.service';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {Subject} from "rxjs";
import {ReporterDrilldownStepI, ReporterIntegrationParamsI, ReporterPresentationParamsI, ReporterConditionTypeSourceI, ReporterInteractionI, ReporterJsonSchemaPathI, ReporterJsonValueTypeI, ReporterRunBodyI, ReporterRuntimeFilterI, ReporterWhereConditionI} from "../interfaces/reports.interfaces";


/**
 * a helper service to handle the reporter
 */
@Injectable()
export class reporterconfig {

    public userFilters: any[] = [];
    public whereFunctions: any[] = [];
    public defaultUserFilters: string = '';

    public operatorCount: any = {};
    public operatorTypes: any = {};
    public operatorAssignments: any = {};

    /**
     * holds the loading boolean for the details view
     */
    public isLoading = {
        presentation: false,
        visualization: false,
    };

    /**
     * the values the user editable conditions start with, handed over when the report was opened, e.g. by a drilldown
     */
    public startFilters: ReporterWhereConditionI[] = [];

    /**
     * the runtime filters sent with every run of the presentation and the visualization, e.g. from a click on a row or a chart value
     */
    public interactionFilters = signal<ReporterRuntimeFilterI[]>([]);

    /**
     * whether the runs of the presentation and the visualization return the interaction keys of their records and chart values, on when the report enables the click filters and an installed part takes the clicks (ReporterInteractionFilters)
     */
    public interactionKeys = signal<boolean>(false);

    /**
     * whether a click may filter the report, on when its presentation settings enable the click filters; a click on a report with only a drilldown offers no filter
     */
    public clickFilters = signal<boolean>(false);

    /**
     * whether the report has an active drilldown, which a right click on a row opens
     */
    public drilldown = signal<boolean>(false);

    /**
     * whether a part that takes the clicks on the report as filters is installed
     */
    public readonly hasInteractionFilters: boolean = inject(metadata).checkComponent('ReporterInteractionFilters');

    /**
     * the scope the interaction filters of the report are shared in, e.g. Dashboards:<id> for a dashlet; undefined when they apply to this report only
     */
    public interactionScope = signal<string>(undefined);

    /**
     * emits a click on a row, a cell or a chart value of the report while the runs return interaction keys
     */
    public interaction$: Subject<ReporterInteractionI> = new Subject<ReporterInteractionI>();

    /**
     * whether a drilldown link that is no popup opens its report in place of this one, on in the report view, which shows the trail of the opened reports
     */
    public drilldownInPlace = signal<boolean>(false);

    /**
     * the trail of the reports opened in place by drilldown links, starting with the report the user opened; empty before the first drilldown
     */
    public drilldownSteps = signal<ReporterDrilldownStepI[]>([]);

    /**
     * emits the report of the trail the view shows next, after a drilldown or a click on the trail
     */
    public drilldownShow$: Subject<ReporterDrilldownStepI> = new Subject<ReporterDrilldownStepI>();

    /**
     * emits when the report shoudl refresh
     */
    public refresh$: Subject<boolean> = new Subject<boolean>();

    /**
     * loads the operators and stores them in the config .. if they are loaded they are retirved from the config
     *
     * @param configurationService
     * @param backend
     */
    /**
     * the values of the JSON schemas with path, title and type, by schema id, collected once per schema
     */
    private jsonSchemaPaths: {[schemaId: string]: ReporterJsonSchemaPathI[]} = {};

    /**
     * the language service resolving the labels of enum values
     */
    private language = inject(language);

    /**
     * the metadata service resolving the module of a linked field
     */
    private metadata = inject(metadata);

    constructor(public configurationService: configurationService, public backend: backend) {
        let repConfig = this.configurationService.getData('reporterConfig');
        if (!repConfig) {
            this.backend.getRequest('module/KReports/core/whereoperators/all').subscribe(repConfig => {
                this.configurationService.setData('reporterConfig', repConfig);
                this.parseConfifg(repConfig);
            });
        } else {
            this.parseConfifg(repConfig);
        }

        this.getWhereFunctions();
    }

    public getWhereFunctions() {
        this.backend.getRequest('module/KReports/core/wherefunctions').subscribe(res => {
           this.whereFunctions = res;
        });
    }

    /**
     * parse the config from the backend and
     *
     * @param repConfig
     */
    public parseConfifg(repConfig) {
        this.operatorCount = repConfig.operatorCount;
        this.operatorTypes = repConfig.operatorTypes;
        this.operatorAssignments = repConfig.operatorAssignments;
    }

    /**
     * trigger a refresh
     */
    public refresh() {
        this.refresh$.next(true);
    }

    public cancelRequests() {
        this.refresh$.next(false);
    }

    public resetUserFilters() {
        this.userFilters = [];
        this.defaultUserFilters = '[]';
    }

    /**
     * adds a user editable condition, with the operator and the values handed over for it when there are any
     * @param filter
     */
    public addUserFilter(filter) {
        const startFilter = this.startFilters.find(condition => condition.fieldid == filter.fieldid);
        if (startFilter) Object.assign(filter, {operator: startFilter.operator, value: startFilter.value, valuekey: startFilter.valuekey, valueto: startFilter.valueto, valuetokey: startFilter.valuetokey});

        this.userFilters.push(filter);
        this.defaultUserFilters = JSON.stringify(this.userFilters);
    }

    public setDefaultUserFilter() {
        this.userFilters = JSON.parse(this.defaultUserFilters);
        this.refresh();
    }

    /**
     * set a saved filter, also one saved as an object keyed by position instead of a list
     * @param filtervalues
     */
    public setSavedFilter(filtervalues: ReporterWhereConditionI[] | Record<string, ReporterWhereConditionI>): void {
        for (let filtervalue of (Array.isArray(filtervalues) ? filtervalues : Object.values(filtervalues ?? {}))) {
            this.userFilters.some(userfilter => {
                if (userfilter.fieldid == filtervalue.fieldid) {
                    userfilter.operator = filtervalue.operator;
                    userfilter.value = filtervalue.value;
                    userfilter.valuekey = filtervalue.valuekey;
                    userfilter.valueto = filtervalue.valueto;
                    userfilter.valuetokey = filtervalue.valuetokey;
                    return true;
                }
            });
        }
        this.refresh();
    }

    /**
     * the user filters as the where conditions of a run of the report, and the handed over values of the conditions no user filter shows, e.g. in a dashlet
     */
    public getWhereConditions(): ReporterWhereConditionI[] {
        const conditions: ReporterWhereConditionI[] = this.userFilters.map(userFilter => ({
            fieldid: userFilter.fieldid,
            operator: userFilter.operator,
            value: userFilter.value,
            valuekey: userFilter.valuekey,
            valueto: userFilter.valueto,
            valuetokey: userFilter.valuetokey
        }));

        return [...conditions, ...this.startFilters.filter(startFilter => !conditions.some(condition => condition.fieldid == startFilter.fieldid))];
    }

    /**
     * the body of a run of the presentation or the visualization: the user filters, the runtime filters and whether the interaction keys are returned
     */
    public getRunBody(): ReporterRunBodyI {
        return {
            whereConditions: JSON.stringify(this.getWhereConditions()),
            filters: this.interactionFilters(),
            interactionkeys: this.interactionKeys()
        };
    }

    /**
     * the display value of a raw report value: the label of an enum, radioenum or multienum value from the domain of the field at the path, the value itself for every other type
     * @param field the report field with its path and type
     * @param value the raw value of the field in the row
     */
    public getFieldDisplayValue(field: {path: string, type: string, options?: string}, value: unknown): string {
        if (field.options && field.type == 'enum') {
            const label: string = this.metadata.getDomainValidationValues(field.options)?.[String(value ?? '')]?.label;
            return label ? this.language.getLabel(label) : String(value ?? '');
        }
        const pathParts: string[] = field.path?.split('::') ?? [];
        const fieldName: string = pathParts.at(-1)?.split(':')[1];
        const moduleParts: string[] = pathParts.at(-2)?.split(':') ?? [];
        const moduleName: string = moduleParts[0] == 'link' ? this.metadata.getFieldDefs(moduleParts[1], moduleParts[2])?.module : moduleParts[1];
        const rawValue: string = String(value ?? '');

        if (!fieldName || !moduleName || !['enum', 'radioenum', 'multienum'].includes(field.type)) return rawValue;
        if (field.type == 'multienum') {
            return rawValue.split(',').filter(item => item != '').map(item => this.language.getFieldDisplayOptionValue(moduleName, fieldName, item.replaceAll('^', ''))).join(', ');
        }
        return this.language.getFieldDisplayOptionValue(moduleName, fieldName, rawValue);
    }

    /**
     * the values the JSON schema defines, each with its JSON path, title and report type; empty for an unknown schema
     * @param schemaId
     */
    public getJsonSchemaPaths(schemaId: string): ReporterJsonSchemaPathI[] {
        if (!schemaId) return [];
        return this.jsonSchemaPaths[schemaId] ??= this.collectJsonPaths(this.configurationService.getObjectJsonSchemaDefinition(schemaId) as unknown as Record<string, unknown>, '');
    }

    /**
     * the report type of the value at the JSON path of the schema, any array index matching; undefined when the schema or the path is unknown
     * @param schemaId
     * @param path the JSON path with or without the leading $.
     */
    public getJsonValueType(schemaId: string, path: string): ReporterJsonValueTypeI | undefined {
        const anyIndex = (value: string): string => value.trim().replace(/^\$\.?/, '').replace(/\[\d+\]/g, '[0]');
        return this.getJsonSchemaPaths(schemaId).find(item => item.path == anyIndex(path ?? ''));
    }

    /**
     * the type a where condition filters by: its override type, the type of the JSON schema property its JSON value reads, else the type of its field
     * @param condition
     */
    public getConditionType(condition: ReporterConditionTypeSourceI): string {
        return condition.overrideType || this.getConditionJsonType(condition)?.type || condition.type;
    }

    /**
     * the type of the JSON schema property the JSON value of a where condition reads, undefined without a schema
     * @param condition
     */
    public getConditionJsonType(condition: ReporterConditionTypeSourceI): ReporterJsonValueTypeI | undefined {
        if (!condition.customfunction || !condition.customfunctionschemaid) return undefined;
        return this.getJsonValueType(condition.customfunctionschemaid, condition.customfunctionparameter);
    }

    /**
     * the values below a schema node, recursing into objects and the items of arrays with index 0
     * @param node the schema of an object
     * @param prefix the path of the node followed by a dot, empty for the root
     */
    private collectJsonPaths(node: Record<string, unknown> | undefined, prefix: string): ReporterJsonSchemaPathI[] {
        const paths: ReporterJsonSchemaPathI[] = [];
        for (const [name, property] of Object.entries(this.getJsonProperties(node))) {
            const isArray: boolean = property.type == 'array' && this.isJsonNode(property.items);
            const valueNode: Record<string, unknown> = isArray ? property.items as Record<string, unknown> : property;
            const path: string = prefix + name + (isArray ? '[0]' : '');
            if (valueNode.type == 'object' || this.isJsonNode(valueNode.properties)) {
                paths.push(...this.collectJsonPaths(valueNode, path + '.'));
            } else {
                paths.push({path, title: String(property.title ?? ''), ...this.toJsonValueType(valueNode)});
            }
        }
        return paths;
    }

    /**
     * the properties of an object schema, including the ones of its oneOf variants
     * @param node
     */
    private getJsonProperties(node: Record<string, unknown> | undefined): {[name: string]: Record<string, unknown>} {
        if (!node) return {};
        const variants: unknown[] = Array.isArray(node.oneOf) ? node.oneOf : [];
        return Object.assign({}, ...[...variants, node].filter(item => this.isJsonNode(item) && this.isJsonNode(item.properties)).map(item => (item as Record<string, unknown>).properties));
    }

    /**
     * the report type of a schema property: int, float, bool, date, datetime, enum with its domain validation, else text
     * @param property
     */
    private toJsonValueType(property: Record<string, unknown>): ReporterJsonValueTypeI {
        const validation: unknown = property['x-domainvalidation'];
        if (typeof validation == 'string' && validation) return {type: 'enum', options: validation};
        switch (property.type) {
            case 'integer':
                return {type: 'int'};
            case 'number':
                return {type: 'float'};
            case 'boolean':
                return {type: 'bool'};
            case 'string':
                return {type: property.format == 'date' ? 'date' : property.format == 'date-time' ? 'datetime' : 'text'};
            default:
                return {type: 'text'};
        }
    }

    /**
     * whether the value is a schema node, an object
     * @param value
     */
    private isJsonNode(value: unknown): value is Record<string, unknown> {
        return typeof value == 'object' && value !== null && !Array.isArray(value);
    }

    /**
     * switches the clicks on the report on when the drilldown plugin is switched on and enables the click filters or has a link, and the part taking the clicks is installed
     * @param presentationParams the presentation settings of the report
     * @param integrationParams the integration settings of the report
     */
    public setInteractionEnabled(presentationParams: ReporterPresentationParamsI | undefined, integrationParams: ReporterIntegrationParamsI | undefined): void {
        this.clickFilters.set(presentationParams?.interactionfilters === true && integrationParams?.activePlugins?.kpdrilldown == 1);
        this.drilldown.set(this.hasDrilldown(integrationParams));
        this.interactionKeys.set(this.hasInteractionFilters && (this.clickFilters() || this.drilldown()));
    }

    /**
     * whether the drilldown plugin of the report is switched on and has a link
     * @param integrationParams the integration settings of the report
     */
    private hasDrilldown(integrationParams: ReporterIntegrationParamsI | undefined): boolean {
        const links = integrationParams?.kpdrilldown;
        return integrationParams?.activePlugins?.kpdrilldown == 1 && Array.isArray(links) && links.length > 0;
    }

    /**
     * opens a report in place of the current one and adds it to the trail, which starts with the given origin on the first drilldown
     * @param step the report to open with the conditions and the clicked values it is opened with
     * @param origin the report shown now, used as the start of the trail
     */
    public openDrilldown(step: ReporterDrilldownStepI, origin: ReporterDrilldownStepI): void {
        this.drilldownSteps.update(steps => [...(steps.length == 0 ? [origin] : steps), step]);
        this.drilldownShow$.next(step);
    }

    /**
     * goes back to the report at the given position of the trail, dropping the reports after it; back at the start the trail is cleared
     * @param index
     */
    public goToDrilldownStep(index: number): void {
        const step = this.drilldownSteps()[index];
        if (!step) return;
        this.drilldownSteps.update(steps => index == 0 ? [] : steps.slice(0, index + 1));
        this.drilldownShow$.next(step);
    }
}
