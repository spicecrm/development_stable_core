/**
 * @module AdminComponentsModule
 */
import {Component, computed, inject, input, Signal} from '@angular/core';
import {ngModelProvider, SystemInputGeneric} from '../../systemcomponents/components/systeminputgeneric';
import {language} from '../../services/language.service';
import {configurationService} from '../../services/configuration.service';
import {AdministrationConfiguratorFieldI, AdministrationConfiguratorFieldOptionI, AdministrationConfiguratorValueInputI} from '../interfaces/admincomponents.interfaces';

/**
 * ngModel two way binding component - edits a value of a field of the administration configurator with the input its type needs: the options of an enum, the json schemas of a json schema id, a checkbox, a number or a text
 */
@Component({
    selector: 'administration-configurator-field-value-input',
    templateUrl: '../templates/administrationconfiguratorfieldvalueinput.html',
    providers: [ngModelProvider(AdministrationConfiguratorFieldValueInput)],
    standalone: false
})
export class AdministrationConfiguratorFieldValueInput extends SystemInputGeneric<unknown> {

    /**
     * the field the value belongs to
     */
    public field = input<AdministrationConfiguratorFieldI>();

    /**
     * translates the labels of enum options
     */
    private language = inject(language);

    /**
     * provides the json schemas
     */
    private configurationService = inject(configurationService);

    /**
     * the input the value is edited with, from the type of the field
     */
    public valueInput: Signal<AdministrationConfiguratorValueInputI> = computed(() => {
        switch (this.field()?.type) {
            case 'enum':
                return {kind: 'select', options: AdministrationConfiguratorFieldValueInput.readOptions(this.field()?.options).map(option => ({value: option.value, display: this.language.getLabel(option.label) || option.value}))};
            case 'jsonschemaid':
                return {kind: 'select', options: this.configurationService.getJsonSchemas().map(schema => ({value: schema.id, display: schema.label})).sort((a, b) => a.display.localeCompare(b.display))};
            case 'bool':
            case 'boolean':
                return {kind: 'checkbox'};
            case 'number':
                return {kind: 'number'};
            default:
                return {kind: 'text'};
        }
    });

    /**
     * the options of an enum field as a list, also when they are still stored as json string
     * @param options
     */
    public static readOptions(options: AdministrationConfiguratorFieldI['options']): AdministrationConfiguratorFieldOptionI[] {
        if (Array.isArray(options)) return options;
        try {
            const parsed: unknown = JSON.parse(options || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    }
}
