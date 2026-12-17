/**
 * @module ModuleActivities
 */
import {Component, computed, effect, inject, input} from '@angular/core';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {metadata} from '../../../services/metadata.service';
import {language} from '../../../services/language.service';
import {session} from '../../../services/session.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {ActivityAssistantService} from '../services/activities.service';
import {ActivityAssistantItemI} from '../interfaces/activities.interfaces';

declare var moment: any;

/**
 * row of the Activity Assistant list: module icon, headline and subline from the fieldsets of the module, participant marker, the dates and the actions of the module
 */
@Component({
    selector: 'activity-assistant-item',
    templateUrl: '../templates/activityassistantitem.html',
    providers: [model, view],
    standalone: false
})
export class ActivityAssistantItem {

    /**
     * the item shown in the row
     */
    public item = input.required<ActivityAssistantItemI>();

    /**
     * shows the due date rail left of the row
     */
    public showRail = input<boolean>(true);

    /**
     * the number of minutes of an hour
     */
    private readonly hourMinutes: number = 60;
    /**
     * the model of the record of the row
     */
    public model = inject(model);
    /**
     * the view of the row, never editable
     */
    private view = inject(view);
    /**
     * the metadata service
     */
    private metadata = inject(metadata);
    /**
     * the language service
     */
    private language = inject(language);
    /**
     * the session service, holds the time zone of the user
     */
    private session = inject(session);
    /**
     * the user preferences, hold the date and time formats
     */
    private userpreferences = inject(userpreferences);
    /**
     * the state of the assistant
     */
    private assistant = inject(ActivityAssistantService);

    /**
     * whether the row is shown in the detail panel
     */
    public isSelected = computed<boolean>(() => {
        const selected = this.assistant.selectedItem();
        return !!selected && selected.id == this.item().id && selected.module == this.item().module;
    });

    /**
     * the names of the participants, shown when hovering their count
     */
    public participantNames = computed<string>(() => this.item().participants.map(participant => participant.name).join(', '));

    /**
     * the fieldsets of the headline, the subline and the owner, from the component config of the module or the default one
     */
    public fieldsets = computed<{header: string, subheader: string, owner: string}>(() => {
        const config = this.metadata.getComponentConfig('ActivityAssistantItem', this.item().module) ?? {};
        return {header: config.headerfieldset || '', subheader: config.subheaderfieldset || '', owner: config.ownerfieldset || ''};
    });

    /**
     * the due date on the rail left of the row, empty for an item without date
     */
    public railDate = computed<{day: string, year: string}>(() => {
        const date = this.toLocal(this.item().date_end) ?? this.toLocal(this.item().date_start);
        return date ? {day: date.format('DD.MM.'), year: date.format('YYYY')} : {day: '', year: ''};
    });

    /**
     * the times of the row: with a start and an end the times and on the same day the duration, else the time of the due date; relabeled when the language is switched
     */
    public dates = computed<{times: string, duration: string}>(() => {
        this.language.loadedLanguage();
        const item = this.item();
        const start = this.toLocal(item.date_start);
        const end = this.toLocal(item.date_end);
        const timeFormat = this.userpreferences.getTimeFormat();

        // a record spanning several days shows its start instead of a duration
        if (start && end && !start.isSame(end, 'day')) {
            return {times: `${start.format(this.userpreferences.getDateFormat())} ${start.format(timeFormat)} – ${end.format(timeFormat)}`, duration: ''};
        }

        if (start && end) {
            return {times: `${start.format(timeFormat)}–${end.format(timeFormat)}`, duration: this.formatDuration(end.diff(start, 'minutes'))};
        }

        const date = end ?? start;
        return {times: date && this.hasTime(item.date_end ?? item.date_start) ? date.format(timeFormat) : '', duration: ''};
    });

    /**
     * the actionset of the row: the one configured for the row of the module, else the one of the former assistant tile, else the one of the list rows
     */
    public actionset = computed<string>(() => this.assistant.getItemActionset(this.item().module));

    /**
     * keeps the model of the row in sync with the item
     */
    constructor() {
        this.view.isEditable = false;
        this.view.displayLabels = false;

        effect(() => {
            const item = this.item();
            this.model.module = item.module;
            this.model.id = item.id;
            this.model.setData(item.data);
        });
    }

    /**
     * shows the item in the detail panel
     */
    public select(): void {
        this.assistant.selectedItem.set(this.item());
    }

    /**
     * a UTC ISO date in the time zone of the user, null when empty
     * @param date
     */
    private toLocal(date: string | null): any {
        return date ? moment.utc(date).tz(this.session.getSessionData('timezone') || moment.tz.guess(true)) : null;
    }

    /**
     * whether a date carries a time, a date only field is indexed without one
     * @param date
     */
    private hasTime(date: string | null): boolean {
        return !!date && date.includes('T');
    }

    /**
     * a duration in minutes, or in hours from one hour on
     * @param minutes
     */
    private formatDuration(minutes: number): string {
        if (minutes < this.hourMinutes) return `${minutes} ${this.language.getLabel('LBL_MINUTES_SHORT')}`;
        const hours = Math.round(minutes / this.hourMinutes * 10) / 10;
        return `${hours.toLocaleString()} ${this.language.getLabel('LBL_HOURS_SHORT')}`;
    }
}
