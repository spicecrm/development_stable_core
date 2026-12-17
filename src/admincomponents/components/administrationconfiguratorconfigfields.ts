/**
 * @module AdminComponentsModule
 */
import {Component, computed, inject, input, Signal, signal, WritableSignal} from '@angular/core';
import {CdkDragDrop, moveItemInArray} from '@angular/cdk/drag-drop';
import {ngModelProvider, SystemInputGeneric} from '../../systemcomponents/components/systeminputgeneric';
import {configurationService} from '../../services/configuration.service';
import {AdministrationConfiguratorFieldValueInput} from './administrationconfiguratorfieldvalueinput';
import {
    AdministrationConfiguratorColumnI,
    AdministrationConfiguratorFieldI,
    AdministrationConfiguratorFieldOptionI,
    AdministrationConfiguratorFieldTypeT,
    AdministrationConfiguratorForeignI
} from '../interfaces/admincomponents.interfaces';

/**
 * ngModel two way binding component - edits the fields of an administration configurator as a table: the column of the dictionary, the type and the flags of each field, the settings of its type in an expandable row
 */
@Component({
    selector: 'administration-configurator-config-fields',
    templateUrl: '../templates/administrationconfiguratorconfigfields.html',
    providers: [ngModelProvider(AdministrationConfiguratorConfigFields)],
    standalone: false
})
export class AdministrationConfiguratorConfigFields extends SystemInputGeneric<AdministrationConfiguratorFieldI[]> {

    /**
     * the columns of the dictionary a field can show
     */
    public columns = input<AdministrationConfiguratorColumnI[]>([]);

    /**
     * whether the columns are being loaded
     */
    public columnsLoading = input<boolean>(false);

    /**
     * the index of the field whose type settings are shown
     */
    public expandedIndex: WritableSignal<number | undefined> = signal<number | undefined>(undefined);

    /**
     * the field types a field can be edited with
     */
    public readonly fieldTypes: AdministrationConfiguratorFieldTypeT[] = ['string', 'text', 'number', 'bool', 'boolean', 'enum', 'foreign', 'date', 'color', 'json', 'jsonschema', 'jsonschemaid', 'css', 'label', 'module', 'fieldname', 'fieldset', 'filter', 'componentset', 'companycode', 'role', 'dictionary', 'country', 'version', 'package'];

    /**
     * the settings each type has beyond the common ones, removed when the type changes
     */
    private readonly typeSettings: {[type: string]: (keyof AdministrationConfiguratorFieldI)[]} = {
        enum: ['options'],
        foreign: ['foreign'],
        json: ['jsonschema', 'jsonschemafield'],
        fieldname: ['modulefield']
    };

    /**
     * provides the json schemas
     */
    private configurationService = inject(configurationService);

    /**
     * the json schemas as options
     */
    public jsonSchemaOptions: {value: string, display: string}[] = this.configurationService.getJsonSchemas()
        .map(schema => ({value: schema.id, display: schema.label}))
        .sort((a, b) => a.display.localeCompare(b.display));

    /**
     * the fields with their name options, whether their name is no column of the dictionary, whether their type has settings and the fields their settings can point to
     */
    public rows: Signal<{field: AdministrationConfiguratorFieldI, nameOptions: string[], isNotInDictionary: boolean, hasSettings: boolean, options: AdministrationConfiguratorFieldOptionI[]}[]> = computed(() => {
        const fields = this.value() ?? [];
        const columnNames = this.columns().map(column => column.name);

        return fields.map(field => {
            const usedByOthers = new Set(fields.filter(other => other !== field).map(other => other.name));
            const isNotInDictionary = !!field.name && !this.columnsLoading() && !columnNames.includes(field.name);
            const nameOptions = columnNames.filter(name => !usedByOthers.has(name));
            return {
                field,
                nameOptions: isNotInDictionary ? [field.name, ...nameOptions] : nameOptions,
                isNotInDictionary,
                hasSettings: !!this.typeSettings[field.type],
                options: field.type == 'enum' ? AdministrationConfiguratorFieldValueInput.readOptions(field.options) : []
            };
        });
    });

    /**
     * the names of the json schema id fields, the fields a json field can take its schema from
     */
    public jsonSchemaIdFields: Signal<string[]> = computed(() => (this.value() ?? []).filter(field => field.type == 'jsonschemaid').map(field => field.name));


    /**
     * the names of the module fields, the fields a fieldname field can take its module from
     */
    public moduleFields: Signal<string[]> = computed(() => (this.value() ?? []).filter(field => field.type == 'module' && !!field.name).map(field => field.name));

    /**
     * whether every column of the dictionary is configured
     */
    public isComplete: Signal<boolean> = computed(() => {
        const names = new Set((this.value() ?? []).map(field => field.name));
        return this.columns().every(column => names.has(column.name));
    });

    /**
     * adds a field, with the column already selected when only one column is left unused
     */
    public addField(): void {
        const names = new Set(this.fields().map(field => field.name));
        const unusedColumns = this.columns().filter(column => !names.has(column.name));
        this.setValue([...this.fields(), {name: unusedColumns.length == 1 ? unusedColumns[0].name : '', type: 'string'}]);
    }

    /**
     * removes a field
     * @param index
     */
    public removeField(index: number): void {
        this.expandedIndex.set(undefined);
        this.setValue(this.fields().filter((field, fieldIndex) => fieldIndex != index));
    }

    /**
     * moves the dragged field to its drop position, collapsing the expanded settings
     * @param event
     */
    public dropField(event: CdkDragDrop<unknown[]>): void {
        if (event.previousIndex == event.currentIndex) return;

        const fields = [...this.fields()];
        moveItemInArray(fields, event.previousIndex, event.currentIndex);
        this.expandedIndex.set(undefined);
        this.setValue(fields);
    }

    /**
     * shows or hides the type settings of a field
     * @param index
     */
    public toggleSettings(index: number): void {
        this.expandedIndex.update(expanded => expanded == index ? undefined : index);
    }

    /**
     * changes properties of a field, an unset flag is removed instead of stored as false
     * @param index
     * @param changes
     */
    public updateField(index: number, changes: Partial<AdministrationConfiguratorFieldI>): void {
        this.setValue(this.fields().map((field, fieldIndex) => {
            if (fieldIndex != index) return field;
            const updated: AdministrationConfiguratorFieldI = {...field, ...changes};
            (Object.keys(changes) as (keyof AdministrationConfiguratorFieldI)[]).filter(key => changes[key] === false || changes[key] === '' || changes[key] === undefined).forEach(key => delete updated[key]);
            return updated;
        }));
    }

    /**
     * changes the type of a field and removes the settings of its previous type
     * @param index
     * @param type
     */
    public setType(index: number, type: string): void {
        const field = this.fields()[index];
        const obsolete = (this.typeSettings[field.type] ?? []).filter(setting => !(this.typeSettings[type] ?? []).includes(setting));
        this.updateField(index, {type, ...Object.fromEntries(obsolete.map(setting => [setting, undefined]))});
        if (!this.typeSettings[type] && this.expandedIndex() == index) this.expandedIndex.set(undefined);
    }

    /**
     * changes a property of the foreign table of a foreign field
     * @param index
     * @param changes
     */
    public updateForeign(index: number, changes: Partial<AdministrationConfiguratorForeignI>): void {
        this.updateField(index, {foreign: {dictionary: '', value: '', display: '', ...this.fields()[index].foreign, ...changes}});
    }

    /**
     * changes an option of an enum field
     * @param index
     * @param optionIndex
     * @param changes
     */
    public updateOption(index: number, optionIndex: number, changes: Partial<AdministrationConfiguratorFieldOptionI>): void {
        this.setOptions(index, this.readFieldOptions(index).map((option, itemIndex) => itemIndex == optionIndex ? {...option, ...changes} : option));
    }

    /**
     * adds an empty option to an enum field
     * @param index
     */
    public addOption(index: number): void {
        this.setOptions(index, [...this.readFieldOptions(index), {value: '', label: ''}]);
    }

    /**
     * removes an option of an enum field
     * @param index
     * @param optionIndex
     */
    public removeOption(index: number, optionIndex: number): void {
        this.setOptions(index, this.readFieldOptions(index).filter((option, itemIndex) => itemIndex != optionIndex));
    }

    /**
     * the edited fields, an empty list while none are set
     */
    private fields(): AdministrationConfiguratorFieldI[] {
        return this.value() ?? [];
    }

    /**
     * the options of an enum field as a list
     * @param index
     */
    private readFieldOptions(index: number): AdministrationConfiguratorFieldOptionI[] {
        return AdministrationConfiguratorFieldValueInput.readOptions(this.fields()[index].options);
    }

    /**
     * sets the options of an enum field
     * @param index
     * @param options
     */
    private setOptions(index: number, options: AdministrationConfiguratorFieldOptionI[]): void {
        this.setValue(this.fields().map((field, fieldIndex) => fieldIndex == index ? {...field, options} : field));
    }
}
