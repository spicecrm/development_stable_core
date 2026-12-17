/**
 * @module ObjectComponents
 */
import {Component, ComponentRef, inject} from '@angular/core';
import {Observable} from 'rxjs';
import {map, switchMap, take, tap} from 'rxjs/operators';
import {ObjectActionSetItemBase} from '../interfaces/objectactionsetitembase';
import {ObjectActionRescheduleConfigI, ObjectCalendarPickerI} from '../interfaces/objectcomponents.interfaces';
import {modal} from '../../services/modal.service';

declare var moment: any;

/**
 * action that opens the calendar as picker at the date of the record, with the other booked times, the groupware events and a preview of its duration, and moves the record to the picked slot; the end keeps its distance to the start
 */
@Component({
    selector: 'object-action-reschedule-button',
    templateUrl: '../templates/objectactionreschedulebutton.html',
    standalone: false
})
export class ObjectActionRescheduleButton extends ObjectActionSetItemBase {

    /**
     * the start and end fields of the record, from the actionset item
     */
    public actionconfig: ObjectActionRescheduleConfigI = {};

    /**
     * opens the calendar
     */
    private modal = inject(modal);

    /**
     * hidden while the record is edited or when no date field is configured
     */
    public get hidden(): boolean {
        return this.model.isEditing || !this.pickedField;
    }

    /**
     * the base class keeps a hidden flag of its own, this action derives it from the record and its config instead
     * @param value
     */
    public set hidden(value: boolean) {
        this._hidden = value;
    }

    /**
     * disabled without edit access or while the record is not saved yet
     */
    public get disabled(): boolean {
        return super.disabled || this.model.isNew || !this.model.id;
    }

    /**
     * the field the picked slot is set to: the start field, else the end field
     */
    private get pickedField(): string {
        return this.actionconfig?.startfield || this.actionconfig?.endfield || '';
    }

    /**
     * opens the calendar as picker at the current date of the record and saves the record with the picked slot
     */
    public execute(): void {
        this.modal.openModal('Calendar').pipe(
            map((modalRef: ComponentRef<ObjectCalendarPickerI>) => modalRef.instance),
            tap(picker => this.preparePicker(picker)),
            switchMap(picker => picker.calendar.pickerDate$.pipe(take(1), tap(() => picker.self.destroy()))),
            switchMap(date => this.saveSlot(date))
        ).subscribe();
    }

    /**
     * switches the calendar to picker mode previewing the duration of the record and shows the week of its current date
     * @param picker
     */
    private preparePicker(picker: ObjectCalendarPickerI): void {
        picker.calendar.asPicker = true;
        picker.calendar.pickerDuration = this.durationMinutes;
        const current = this.model.getField(this.pickedField);
        if (current?.isValid?.()) picker.calendar._calendarDate = moment(current);
    }

    /**
     * the minutes between the start and the end field of the record to preview in the calendar, 0 when one of them is not set or they are a day or more apart
     */
    private get durationMinutes(): number {
        const start = this.model.getField(this.actionconfig.startfield);
        const end = this.model.getField(this.actionconfig.endfield);
        if (!this.actionconfig.startfield || !this.actionconfig.endfield || !start?.isValid?.() || !end?.isValid?.()) return 0;
        const minutes = moment(end).diff(start, 'minutes');
        return minutes > 0 && minutes < 24 * 60 ? minutes : 0;
    }

    /**
     * sets the picked field to the picked slot, moves the end field by the same distance and saves the record
     * @param date
     */
    private saveSlot(date: unknown): Observable<boolean> {
        const field = this.pickedField;
        const newDate = moment(date);
        const oldDate = this.model.getField(field);
        const fields: Record<string, unknown> = {[field]: newDate};
        const endField = this.actionconfig.endfield;
        const oldEnd = endField && endField != field ? this.model.getField(endField) : null;
        if (oldEnd?.isValid?.() && oldDate?.isValid?.()) {
            fields[endField] = moment(oldEnd).add(moment(newDate).diff(oldDate));
        }
        this.model.setFields(fields);
        return this.model.save(true);
    }
}
