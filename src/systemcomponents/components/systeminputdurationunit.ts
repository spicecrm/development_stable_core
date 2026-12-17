/**
 * @module SystemComponents
 */
import {Component, computed, input} from '@angular/core';
import {ngModelProvider, SystemInputGeneric} from './systeminputgeneric';
import {SystemDurationUnitOptionI, SystemDurationUnitValueI} from '../interfaces/systemcomponents.interfaces';

/**
 * ngModel two way binding component - a duration entered as an amount and a time unit picked from the given units
 */
@Component({
    selector: 'system-input-duration-unit',
    templateUrl: '../templates/systeminputdurationunit.html',
    providers: [ngModelProvider(SystemInputDurationUnit)],
    standalone: false
})
export class SystemInputDurationUnit extends SystemInputGeneric<SystemDurationUnitValueI> {
    /**
     * the time units to choose from
     */
    public units = input<SystemDurationUnitOptionI[]>([]);

    /**
     * the entered amount, null when empty
     */
    public amount = computed<number | null>(() => this.value()?.amount ?? null);

    /**
     * the selected unit, empty when none is selected
     */
    public unit = computed<string>(() => this.value()?.unit ?? '');

    /**
     * sets the amount and emits the duration
     * @param amount
     */
    public setAmount(amount: number | string | null): void {
        const isEntered = amount !== null && amount !== undefined && String(amount) !== '';
        this.setValue({amount: isEntered ? Number(amount) : null, unit: this.value()?.unit ?? null});
    }

    /**
     * sets the unit and emits the duration
     * @param unit
     */
    public setUnit(unit: string): void {
        this.setValue({amount: this.value()?.amount ?? null, unit: unit || null});
    }
}
