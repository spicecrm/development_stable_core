/**
 * @module AdminComponentsModule
 */
import {Injectable} from '@angular/core';
import {
    AdministrationConfiguratorConditionGroupI,
    AdministrationConfiguratorConditionI,
    AdministrationConfiguratorEditRuleI,
    AdministrationConfiguratorFieldAttributesT
} from '../interfaces/admincomponents.interfaces';

/**
 * runs the edit rules of an administration configurator on its entries: writes the values of rules that start to hold and derives the field attributes of the rules that hold
 */
@Injectable()
export class AdministrationConfiguratorEditRulesService {

    /**
     * the attributes the holding rules set, per entry id and field name, replaced as a whole whenever they are recomputed
     */
    public attributes: {[entryId: string]: AdministrationConfiguratorFieldAttributesT} = {};

    /**
     * the rules in the order they run
     */
    private rules: AdministrationConfiguratorEditRuleI[] = [];

    /**
     * the fields the condition of each rule reads, keyed by rule id
     */
    private referencedFields: {[ruleId: string]: Set<string>} = {};

    /**
     * the ids of the rules holding for each entry, keyed by entry id
     */
    private holdingRuleIds: {[entryId: string]: Set<string>} = {};

    /**
     * sets the rules of the component config
     * @param rules
     */
    public setRules(rules: AdministrationConfiguratorEditRuleI[] | undefined): void {
        this.rules = (Array.isArray(rules) ? rules : []).filter(rule => rule.condition);
        this.referencedFields = Object.fromEntries(this.rules.map(rule => [rule.id, this.getReferencedFields(rule.condition)]));
        this.holdingRuleIds = {};
        this.attributes = {};
    }

    /**
     * records which rules hold for an entry and derives its attributes, without writing any value
     * @param entry
     */
    public initializeEntry(entry: {id: string, data: {[field: string]: unknown}}): void {
        if (this.rules.length == 0) return;

        this.holdingRuleIds[entry.id] = new Set(this.rules.filter(rule => this.evaluate(rule.condition, entry.data)).map(rule => rule.id));
        this.deriveAttributes(entry.id);
    }

    /**
     * re-checks the rules reading a changed field: writes the values of the rules that start to hold and derives the attributes again; written values trigger no further rules
     * @param entry
     * @param fieldName
     */
    public applyFieldChange(entry: {id: string, data: {[field: string]: unknown}}, fieldName: string): void {
        if (this.rules.length == 0) return;
        if (!this.holdingRuleIds[entry.id]) this.initializeEntry(entry);

        const holding = this.holdingRuleIds[entry.id];
        const startingRules = this.rules.filter(rule => this.referencedFields[rule.id].has(fieldName)).filter(rule => {
            const holds = this.evaluate(rule.condition, entry.data);
            const starts = holds && !holding.has(rule.id);
            holds ? holding.add(rule.id) : holding.delete(rule.id);
            return starts;
        });

        startingRules.forEach(rule => rule.actions.forEach(action => {
            if (action.type == 'setValue') entry.data[action.field] = action.value;
        }));
        this.deriveAttributes(entry.id);
    }

    /**
     * forgets an entry that was removed
     * @param entryId
     */
    public removeEntry(entryId: string): void {
        delete this.holdingRuleIds[entryId];
        const {[entryId]: removed, ...remaining} = this.attributes;
        this.attributes = remaining;
    }

    /**
     * whether a condition group holds for the values of an entry
     * @param group
     * @param data
     */
    public evaluate(group: AdministrationConfiguratorConditionGroupI, data: {[field: string]: unknown}): boolean {
        const conditions = group?.conditions ?? [];
        if (conditions.length == 0) return true;

        const results = conditions.map(condition => AdministrationConfiguratorEditRulesService.isGroup(condition) ? this.evaluate(condition, data) : this.evaluateCondition(condition, data));
        return group.logicaloperator == 'or' ? results.some(result => result) : results.every(result => result);
    }

    /**
     * the fields a condition group reads, nested groups included
     * @param group
     */
    public getReferencedFields(group: AdministrationConfiguratorConditionGroupI): Set<string> {
        const fields = new Set<string>();
        for (const condition of group?.conditions ?? []) {
            if (AdministrationConfiguratorEditRulesService.isGroup(condition)) {
                this.getReferencedFields(condition).forEach(field => fields.add(field));
            } else if (condition.field) {
                fields.add(condition.field);
            }
        }
        return fields;
    }

    /**
     * whether an entry of a condition group is a nested group
     * @param condition
     */
    public static isGroup(condition: AdministrationConfiguratorConditionI | AdministrationConfiguratorConditionGroupI): condition is AdministrationConfiguratorConditionGroupI {
        return Array.isArray((condition as AdministrationConfiguratorConditionGroupI).conditions);
    }

    /**
     * a value as conditions compare it: a string without a leading backslash
     * @param value
     */
    private static normalize(value: unknown): string {
        return String(value ?? '').replace(/^\\/, '');
    }

    /**
     * whether a single condition holds for the values of an entry
     * @param condition
     * @param data
     */
    private evaluateCondition(condition: AdministrationConfiguratorConditionI, data: {[field: string]: unknown}): boolean {
        const value = AdministrationConfiguratorEditRulesService.normalize(data[condition.field]);
        const compared = AdministrationConfiguratorEditRulesService.normalize(condition.value);
        const comparedList = (Array.isArray(condition.value) ? condition.value : [condition.value]).map(item => AdministrationConfiguratorEditRulesService.normalize(item));

        switch (condition.operator) {
            case 'equals': return value == compared;
            case 'notequals': return value != compared;
            case 'oneof': return comparedList.includes(value);
            case 'notoneof': return !comparedList.includes(value);
            case 'starts': return value.startsWith(compared);
            case 'contains': return value.includes(compared);
            case 'ncontains': return !value.includes(compared);
            case 'empty': return value === '';
            case 'notempty': return value !== '';
            default: return false;
        }
    }

    /**
     * derives the attributes of an entry from the rules holding for it, a later rule winning over an earlier one
     * @param entryId
     */
    private deriveAttributes(entryId: string): void {
        const holding = this.holdingRuleIds[entryId];
        const attributes: AdministrationConfiguratorFieldAttributesT = {};

        this.rules.filter(rule => holding.has(rule.id)).forEach(rule => rule.actions.forEach(action => {
            if (action.type == 'setAttribute') attributes[action.field] = {...attributes[action.field], [action.attribute]: action.value};
        }));

        this.attributes = {...this.attributes, [entryId]: attributes};
    }
}
