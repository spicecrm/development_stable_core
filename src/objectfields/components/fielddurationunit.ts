/**
 * @module ObjectFields
 */
import {ChangeDetectorRef, Component, DestroyRef, inject, OnInit, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {merge} from 'rxjs';
import {fieldGeneric} from './fieldgeneric';
import {SystemDurationUnitOptionI, SystemDurationUnitValueI} from '../../systemcomponents/interfaces/systemcomponents.interfaces';

/**
 * duration of an amount field and its time unit field, shown and edited as one field; the unit field is named in fieldconfig field_unit
 */
@Component({
    selector: 'field-duration-unit',
    templateUrl: '../templates/fielddurationunit.html',
    standalone: false
})
export class fieldDurationUnit extends fieldGeneric implements OnInit {
    /**
     * the amount and unit of the record
     */
    public duration = signal<SystemDurationUnitValueI>({amount: null, unit: null});

    /**
     * the duration formatted for display, e.g. "2 Weeks"
     */
    public durationDisplay = signal<string>('');

    /**
     * the units of the unit field
     */
    public unitOptions: SystemDurationUnitOptionI[] = [];

    /**
     * the destroy reference cleaning up the subscriptions
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the change detector marked when the view mode changes, the field reads the mode from a plain method
     */
    private cdRef = inject(ChangeDetectorRef);

    /**
     * the name of the unit field
     */
    public get unitFieldName(): string {
        return this.fieldconfig.field_unit;
    }

    /**
     * reads the units and follows the record and the view mode
     */
    public ngOnInit(): void {
        super.ngOnInit();
        this.unitOptions = this.unitFieldName ? this.language.getFieldDisplayOptions(this.model.module, this.unitFieldName, true) : [];
        this.readDuration();
        merge(this.model.data$, this.view.mode$).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            this.readDuration();
            this.cdRef.markForCheck();
        });
    }

    /**
     * writes the amount and unit to the record
     * @param duration
     */
    public setDuration(duration: SystemDurationUnitValueI): void {
        this.model.setFields({[this.fieldname]: duration.amount, [this.unitFieldName]: duration.unit});
    }

    /**
     * reads amount and unit from the record into the signals
     */
    private readDuration(): void {
        const amount = this.model.getField(this.fieldname);
        const unit = this.unitFieldName ? this.model.getField(this.unitFieldName) : null;
        const isEntered = amount !== null && amount !== undefined && amount !== '';
        this.duration.set({amount: isEntered ? Number(amount) : null, unit: unit || null});

        const unitDisplay = this.unitOptions.find(option => option.value === unit)?.display ?? '';
        this.durationDisplay.set(isEntered ? `${Number(amount)} ${unitDisplay}`.trim() : '');
    }
}
