/**
 * @module AdminComponentsModule
 */
import {Component, computed, inject, input, Signal, signal, WritableSignal} from '@angular/core';
import {CdkDragDrop, moveItemInArray} from '@angular/cdk/drag-drop';
import {ngModelProvider, SystemInputGeneric} from '../../systemcomponents/components/systeminputgeneric';
import {modelutilities} from '../../services/modelutilities.service';
import {language} from '../../services/language.service';
import {AdministrationConfiguratorEditRulesService} from '../services/administrationconfiguratoreditrules.service';
import {
    AdministrationConfiguratorConditionGroupI,
    AdministrationConfiguratorEditRuleActionI,
    AdministrationConfiguratorEditRuleI,
    AdministrationConfiguratorFieldAttributeT,
    AdministrationConfiguratorFieldI
} from '../interfaces/admincomponents.interfaces';

/**
 * ngModel two way binding component - manages the edit rules of an administration configurator: the list of rules and, for the expanded rule, its condition and its actions
 */
@Component({
    selector: 'administration-configurator-edit-rules',
    templateUrl: '../templates/administrationconfiguratoreditrules.html',
    providers: [ngModelProvider(AdministrationConfiguratorEditRules)],
    standalone: false
})
export class AdministrationConfiguratorEditRules extends SystemInputGeneric<AdministrationConfiguratorEditRuleI[]> {

    /**
     * the fields of the configurator the rules read and write
     */
    public fields = input<AdministrationConfiguratorFieldI[]>([]);

    /**
     * the id of the rule shown expanded
     */
    public expandedRuleId: WritableSignal<string | undefined> = signal<string | undefined>(undefined);

    /**
     * generates the ids of new rules
     */
    private modelutilities = inject(modelutilities);

    /**
     * translates the action and attribute labels
     */
    private language = inject(language);

    /**
     * the fields as options of the field selects
     */
    public fieldOptions: Signal<{value: string, display: string}[]> = computed(() => this.fields().map(field => ({value: field.name, display: field.name})));

    /**
     * the action types as options
     */
    public actionTypeOptions: Signal<{value: string, display: string}[]> = computed(() => [
        {value: 'setValue', display: this.language.getLabel('LBL_SET_VALUE')},
        {value: 'setAttribute', display: this.language.getLabel('LBL_SET_ATTRIBUTE')}
    ]);

    /**
     * the attributes an action can set as options
     */
    public attributeOptions: Signal<{value: AdministrationConfiguratorFieldAttributeT, display: string}[]> = computed(() => [
        {value: 'required', display: this.language.getLabel('LBL_REQUIRED')},
        {value: 'readonly', display: this.language.getLabel('LBL_READONLY')},
        {value: 'hidden', display: this.language.getLabel('LBL_HIDDEN')}
    ]);

    /**
     * the rules with the number of their conditions and, per action, the definition of the field it targets
     */
    public rows: Signal<{rule: AdministrationConfiguratorEditRuleI, conditionCount: number, actions: {action: AdministrationConfiguratorEditRuleActionI, field: AdministrationConfiguratorFieldI | undefined}[]}[]> = computed(() =>
        (this.value() ?? []).map(rule => ({
            rule,
            conditionCount: this.countConditions(rule.condition),
            actions: (rule.actions ?? []).map(action => ({action, field: this.fields().find(field => field.name == action.field)}))
        }))
    );

    /**
     * adds a rule without conditions and actions and expands it
     */
    public addRule(): void {
        const rule: AdministrationConfiguratorEditRuleI = {id: this.modelutilities.generateGuid(), name: '', condition: {logicaloperator: 'and', conditions: []}, actions: []};
        this.setValue([...this.rules(), rule]);
        this.expandedRuleId.set(rule.id);
    }

    /**
     * removes a rule
     * @param index
     */
    public removeRule(index: number): void {
        this.setValue(this.rules().filter((rule, ruleIndex) => ruleIndex != index));
    }

    /**
     * moves the dragged rule to its drop position, rules run in list order
     * @param event
     */
    public dropRule(event: CdkDragDrop<unknown[]>): void {
        if (event.previousIndex == event.currentIndex) return;

        const rules = [...this.rules()];
        moveItemInArray(rules, event.previousIndex, event.currentIndex);
        this.setValue(rules);
    }

    /**
     * expands a rule or collapses it when it is expanded
     * @param ruleId
     */
    public toggleRule(ruleId: string): void {
        this.expandedRuleId.update(expanded => expanded == ruleId ? undefined : ruleId);
    }

    /**
     * changes properties of a rule
     * @param index
     * @param changes
     */
    public updateRule(index: number, changes: Partial<AdministrationConfiguratorEditRuleI>): void {
        this.setValue(this.rules().map((rule, ruleIndex) => ruleIndex == index ? {...rule, ...changes} : rule));
    }

    /**
     * sets the condition of a rule
     * @param index
     * @param condition
     */
    public setCondition(index: number, condition: AdministrationConfiguratorConditionGroupI): void {
        this.updateRule(index, {condition});
    }

    /**
     * adds a set value action to a rule
     * @param index
     */
    public addAction(index: number): void {
        this.updateRule(index, {actions: [...this.rules()[index].actions, {type: 'setValue', field: '', value: undefined}]});
    }

    /**
     * changes properties of an action, switching the type starts the action over with the same field
     * @param index
     * @param actionIndex
     * @param changes
     */
    public updateAction(index: number, actionIndex: number, changes: {type?: string, field?: string, value?: unknown, attribute?: AdministrationConfiguratorFieldAttributeT}): void {
        const actions = this.rules()[index].actions.map((action, itemIndex) => {
            if (itemIndex != actionIndex) return action;
            if (changes.type == 'setAttribute' && action.type != 'setAttribute') return {type: 'setAttribute', field: action.field, attribute: 'required', value: true} as AdministrationConfiguratorEditRuleActionI;
            if (changes.type == 'setValue' && action.type != 'setValue') return {type: 'setValue', field: action.field, value: undefined} as AdministrationConfiguratorEditRuleActionI;
            if (changes.field !== undefined && changes.field != action.field && action.type == 'setValue') return {...action, field: changes.field, value: undefined};
            const {type, ...rest} = changes;
            return {...action, ...rest} as AdministrationConfiguratorEditRuleActionI;
        });
        this.updateRule(index, {actions});
    }

    /**
     * removes an action from a rule
     * @param index
     * @param actionIndex
     */
    public removeAction(index: number, actionIndex: number): void {
        this.updateRule(index, {actions: this.rules()[index].actions.filter((action, itemIndex) => itemIndex != actionIndex)});
    }

    /**
     * the edited rules, an empty list while none are set
     */
    private rules(): AdministrationConfiguratorEditRuleI[] {
        return this.value() ?? [];
    }

    /**
     * the number of conditions of a group, nested groups included
     * @param group
     */
    private countConditions(group: AdministrationConfiguratorConditionGroupI): number {
        return (group?.conditions ?? []).reduce((count, condition) => count + (AdministrationConfiguratorEditRulesService.isGroup(condition) ? this.countConditions(condition) : 1), 0);
    }
}
