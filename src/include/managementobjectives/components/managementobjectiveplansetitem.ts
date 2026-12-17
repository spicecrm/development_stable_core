/**
 * @module ModuleManagementObjectives
 */
import {Component, computed, inject, input, output} from '@angular/core';
import {language} from '../../../services/language.service';
import {ManagementObjectiveRowI} from '../interfaces/managementobjectives.interfaces';

/**
 * an objective in the panel to set the objectives: name, type, target, weight or perspective, description, and the company objective it contributes to
 */
@Component({
    selector: 'management-objective-plan-set-item',
    templateUrl: '../templates/managementobjectiveplansetitem.html',
    standalone: false
})
export class ManagementObjectivePlanSetItem {

    /**
     * the objective
     */
    public row = input.required<ManagementObjectiveRowI>();

    /**
     * true while the objective can be changed
     */
    public isEditable = input<boolean>(false);

    /**
     * true when the objective can contribute to a company objective
     */
    public isParentPickable = input<boolean>(true);

    /**
     * true for the objective of a company code: it has a perspective of the balanced scorecard instead of a weight
     */
    public isScorecard = input<boolean>(false);

    /**
     * true when the tile can be dragged to another position or perspective
     */
    public isSortable = input<boolean>(false);

    /**
     * emits changed fields of the objective
     */
    public change$ = output<Partial<ManagementObjectiveRowI>>();

    /**
     * emits when the objective is removed
     */
    public delete$ = output<void>();

    /**
     * emits when the company objective it contributes to is to be picked
     */
    public pickParent$ = output<void>();

    /**
     * the placeholder of the description input
     */
    public descriptionPlaceholder = computed<string>(() => this.language.getLabel('LBL_DESCRIPTION'));

    /**
     * true for a quantity
     */
    public isQuantity = computed(() => this.row().objective_type == 'quantity');

    /**
     * true when direction and unit are taken over from the quantity it contributes to
     */
    public isInherited = computed(() => this.isQuantity() && this.row().parentObjective?.objective_type == 'quantity');

    /**
     * the translated type
     */
    public typeLabel = computed(() => this.language.getFieldDisplayOptionValue('ManagementObjectives', 'objective_type', this.row().objective_type));

    /**
     * the sign of the direction
     */
    public directionSign = computed(() => this.row().target_direction == 'lte' ? '≤' : '≥');

    /**
     * the target as text: direction, value and unit of a quantitative objective, else its description
     */
    public targetDisplay = computed(() => this.isQuantity() ? `${this.directionSign()} ${this.row().target_value} ${this.row().target_unit ?? ''}`.trim() : this.row().target_description);

    /**
     * resolves the enum labels
     */
    private language = inject(language);

    /**
     * changes one field of the objective
     * @param field
     * @param value
     */
    public setField(field: keyof ManagementObjectiveRowI, value: unknown): void {
        this.change$.emit({[field]: value} as Partial<ManagementObjectiveRowI>);
    }
}
