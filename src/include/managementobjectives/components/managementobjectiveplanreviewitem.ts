/**
 * @module ModuleManagementObjectives
 */
import {Component, computed, inject, input, output} from '@angular/core';
import {language} from '../../../services/language.service';
import {ManagementObjectiveRatingLevelI, ManagementObjectiveRowI} from '../interfaces/managementobjectives.interfaces';

/**
 * an objective in the review: its target, the achieved value, the rating levels with the calculated achievement, and the result
 */
@Component({
    selector: 'management-objective-plan-review-item',
    templateUrl: '../templates/managementobjectiveplanreviewitem.html',
    standalone: false
})
export class ManagementObjectivePlanReviewItem {

    /**
     * the objective
     */
    public row = input.required<ManagementObjectiveRowI>();

    /**
     * the levels of the rating scale
     */
    public scale = input<ManagementObjectiveRatingLevelI[]>([]);

    /**
     * true while the review can be changed
     */
    public isEditable = input<boolean>(false);

    /**
     * true for the objective of a company code, which has no weight
     */
    public isScorecard = input<boolean>(false);

    /**
     * emits changed fields of the objective
     */
    public change$ = output<Partial<ManagementObjectiveRowI>>();

    /**
     * the sign of the direction
     */
    public directionSign = computed(() => this.row().target_direction == 'lte' ? '≤' : '≥');

    /**
     * the target as text: direction, value and unit of a quantity, the description otherwise
     */
    public targetDisplay = computed(() => this.row().objective_type == 'quantity' ? `${this.directionSign()} ${this.row().target_value ?? ''} ${this.row().target_unit ?? ''}` : this.row().target_description ?? '');

    /**
     * the target value without unit: direction and value of a quantity, the description otherwise
     */
    public targetValueDisplay = computed(() => this.row().objective_type == 'quantity' ? `${this.directionSign()} ${this.row().target_value ?? ''}` : this.row().target_description ?? '');

    /**
     * the achieved value as text: value and unit of a quantity, fulfilled for a yes/no objective, the description otherwise
     */
    public actualDisplay = computed(() => {
        switch (this.row().objective_type) {
            case 'quantity':
                return `${this.row().actual_value ?? '–'} ${this.row().target_unit ?? ''}`;
            case 'binary':
                return this.fulfilledLabel() || '–';
            default:
                return this.row().actual_description || '–';
        }
    });

    /**
     * the level of the rating
     */
    public level = computed(() => this.scale().find(level => level.value === String(this.row().rating ?? '')));

    /**
     * the share of the result in the total: the result of the rating level times the weight, rounded
     */
    public weightedResult = computed(() => this.level() ? Math.round(Number(this.level().percent) * (Number(this.row().weight) || 0) / 100) : null);

    /**
     * true when an achievement in % is calculated
     */
    public hasAchievement = computed(() => this.row().achievement_calculated !== '' && this.row().achievement_calculated !== null && this.row().achievement_calculated !== undefined);

    /**
     * the translated answer whether a binary objective is fulfilled
     */
    public fulfilledLabel = computed(() => this.row().actual_fulfilled ? this.language.getFieldDisplayOptionValue('ManagementObjectives', 'actual_fulfilled', this.row().actual_fulfilled) : '');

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
