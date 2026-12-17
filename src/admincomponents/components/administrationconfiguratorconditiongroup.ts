/**
 * @module AdminComponentsModule
 */
import {Component, computed, input, output, Signal} from '@angular/core';
import {ngModelProvider, SystemInputGeneric} from '../../systemcomponents/components/systeminputgeneric';
import {AdministrationConfiguratorEditRulesService} from '../services/administrationconfiguratoreditrules.service';
import {
    AdministrationConfiguratorConditionGroupI,
    AdministrationConfiguratorConditionI,
    AdministrationConfiguratorFieldI
} from '../interfaces/admincomponents.interfaces';

/**
 * ngModel two way binding component - edits a group of conditions of an edit rule that all (and) or any (or) must hold, with nested groups
 */
@Component({
    selector: 'administration-configurator-condition-group',
    templateUrl: '../templates/administrationconfiguratorconditiongroup.html',
    providers: [ngModelProvider(AdministrationConfiguratorConditionGroup)],
    standalone: false
})
export class AdministrationConfiguratorConditionGroup extends SystemInputGeneric<AdministrationConfiguratorConditionGroupI> {

    /**
     * the fields of the configurator a condition can compare
     */
    public fields = input<AdministrationConfiguratorFieldI[]>([]);

    /**
     * whether the group is nested in another one and can be removed
     */
    public isNested = input<boolean>(false);

    /**
     * emits when the nested group is to be removed
     */
    public remove$ = output<void>();

    /**
     * the conditions and nested groups of the group, each marked whether it is a group
     */
    public items: Signal<{condition: AdministrationConfiguratorConditionI | AdministrationConfiguratorConditionGroupI, isGroup: boolean}[]> = computed(() =>
        (this.value()?.conditions ?? []).map(condition => ({condition, isGroup: AdministrationConfiguratorEditRulesService.isGroup(condition)}))
    );

    /**
     * sets whether all or any of the conditions must hold
     * @param logicaloperator
     */
    public setLogicalOperator(logicaloperator: 'and' | 'or'): void {
        this.setValue({...this.group(), logicaloperator});
    }

    /**
     * replaces a condition or nested group
     * @param index
     * @param condition
     */
    public updateCondition(index: number, condition: AdministrationConfiguratorConditionI | AdministrationConfiguratorConditionGroupI): void {
        this.setValue({...this.group(), conditions: this.group().conditions.map((item, itemIndex) => itemIndex == index ? condition : item)});
    }

    /**
     * adds an empty condition
     */
    public addCondition(): void {
        this.setValue({...this.group(), conditions: [...this.group().conditions, {field: '', operator: 'equals'}]});
    }

    /**
     * adds an empty nested group
     */
    public addGroup(): void {
        this.setValue({...this.group(), conditions: [...this.group().conditions, {logicaloperator: 'and', conditions: []}]});
    }

    /**
     * removes a condition or nested group
     * @param index
     */
    public removeCondition(index: number): void {
        this.setValue({...this.group(), conditions: this.group().conditions.filter((item, itemIndex) => itemIndex != index)});
    }

    /**
     * the edited group, an empty and group while none is set
     */
    private group(): AdministrationConfiguratorConditionGroupI {
        return this.value() ?? {logicaloperator: 'and', conditions: []};
    }
}
