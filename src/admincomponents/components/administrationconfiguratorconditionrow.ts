/**
 * @module AdminComponentsModule
 */
import {Component, computed, inject, input, output, Signal} from '@angular/core';
import {ngModelProvider, SystemInputGeneric} from '../../systemcomponents/components/systeminputgeneric';
import {language} from '../../services/language.service';
import {
    AdministrationConfiguratorConditionI,
    AdministrationConfiguratorConditionOperatorT,
    AdministrationConfiguratorFieldI
} from '../interfaces/admincomponents.interfaces';

/**
 * ngModel two way binding component - edits one condition of an edit rule: the field, the operator fitting its type and the value or values compared with
 */
@Component({
    selector: 'administration-configurator-condition-row',
    templateUrl: '../templates/administrationconfiguratorconditionrow.html',
    providers: [ngModelProvider(AdministrationConfiguratorConditionRow)],
    standalone: false
})
export class AdministrationConfiguratorConditionRow extends SystemInputGeneric<AdministrationConfiguratorConditionI> {

    /**
     * the fields of the configurator a condition can compare
     */
    public fields = input<AdministrationConfiguratorFieldI[]>([]);

    /**
     * emits when the condition is to be removed
     */
    public remove$ = output<void>();

    /**
     * translates the operator labels
     */
    private language = inject(language);

    /**
     * the fields as options of the field select
     */
    public fieldOptions: Signal<{value: string, display: string}[]> = computed(() => this.fields().map(field => ({value: field.name, display: field.name})));

    /**
     * the definition of the compared field
     */
    public field: Signal<AdministrationConfiguratorFieldI | undefined> = computed(() => this.fields().find(field => field.name == this.value()?.field));

    /**
     * the operators fitting the type of the compared field, with their translated labels
     */
    public operatorOptions: Signal<{value: AdministrationConfiguratorConditionOperatorT, display: string}[]> = computed(() => {
        const labels: {[operator in AdministrationConfiguratorConditionOperatorT]: string} = {
            equals: 'LBL_OP_EQUALS', notequals: 'LBL_OP_NOTEQUAL', oneof: 'LBL_ONEOF', notoneof: 'LBL_NOTONEOF', starts: 'LBL_STARTS',
            contains: 'LBL_OP_CONTAINS', ncontains: 'LBL_OP_NOTCONTAINS', empty: 'LBL_OP_EMPTY', notempty: 'LBL_OP_NOTEMPTY'
        };
        const operators: AdministrationConfiguratorConditionOperatorT[] = ['bool', 'boolean'].includes(this.field()?.type) ? ['equals', 'notequals'] :
            ['enum', 'jsonschemaid'].includes(this.field()?.type) ? ['equals', 'notequals', 'oneof', 'notoneof', 'empty', 'notempty'] :
                ['equals', 'notequals', 'oneof', 'notoneof', 'starts', 'contains', 'ncontains', 'empty', 'notempty'];

        return operators.map(operator => ({value: operator, display: this.language.getLabel(labels[operator])}));
    });

    /**
     * whether the operator compares with a list of values
     */
    public isListOperator: Signal<boolean> = computed(() => ['oneof', 'notoneof'].includes(this.value()?.operator));

    /**
     * whether the operator compares with no value
     */
    public isValueless: Signal<boolean> = computed(() => ['empty', 'notempty'].includes(this.value()?.operator));

    /**
     * the values compared with by a list operator
     */
    public listValues: Signal<unknown[]> = computed(() => Array.isArray(this.value()?.value) ? this.value().value as unknown[] : []);

    /**
     * selects the compared field, the operator and value start over since they depend on its type
     * @param fieldName
     */
    public setField(fieldName: string): void {
        this.setValue({field: fieldName, operator: 'equals', value: undefined});
    }

    /**
     * selects the operator, the value turns into a list for a list operator and is dropped for a valueless one
     * @param operator
     */
    public setOperator(operator: AdministrationConfiguratorConditionOperatorT): void {
        const value = ['empty', 'notempty'].includes(operator) ? undefined :
            ['oneof', 'notoneof'].includes(operator) ? (Array.isArray(this.value().value) ? this.value().value : [this.value().value].filter(item => item !== undefined)) :
                (Array.isArray(this.value().value) ? (this.value().value as unknown[])[0] : this.value().value);
        this.setValue({...this.value(), operator, value});
    }

    /**
     * sets the value compared with
     * @param value
     */
    public setComparedValue(value: unknown): void {
        this.setValue({...this.value(), value});
    }

    /**
     * sets a value of the list compared with
     * @param index
     * @param value
     */
    public setListValue(index: number, value: unknown): void {
        this.setComparedValue(this.listValues().map((item, itemIndex) => itemIndex == index ? value : item));
    }

    /**
     * adds an empty value to the list compared with
     */
    public addListValue(): void {
        this.setComparedValue([...this.listValues(), undefined]);
    }

    /**
     * removes a value from the list compared with
     * @param index
     */
    public removeListValue(index: number): void {
        this.setComparedValue(this.listValues().filter((item, itemIndex) => itemIndex != index));
    }
}
