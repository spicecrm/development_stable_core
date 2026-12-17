/**
 * @module ModuleActivities
 */
import {Component, computed, effect, inject, input, signal, untracked} from '@angular/core';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {ActivityAssistantDayViewI, ActivityAssistantWeekI} from '../interfaces/activities.interfaces';

declare var moment: any;

/**
 * weekly load of the Activity Assistant: per weekday the hours booked against the available hours, red above 75 %, overbooked above 100 %, days of absence hatched
 */
@Component({
    selector: 'activity-assistant-workload',
    templateUrl: '../templates/activityassistantworkload.html',
    standalone: false
})
export class ActivityAssistantWorkload {

    /**
     * a counter the parent increases to reload the load after activities changed
     */
    public reloadCount = input<number>(0);

    /**
     * the load of the week as loaded
     */
    public week = signal<ActivityAssistantWeekI | null>(null);
    /**
     * true while the load is loaded
     */
    public isLoading = signal<boolean>(false);
    /**
     * the placeholder tiles shown until the load is loaded, one per weekday
     */
    public readonly stencilDays: number[] = [1, 2, 3, 4, 5];
    /**
     * the share of the capacity above which a day turns red
     */
    private readonly highShare: number = 0.75;
    /**
     * the number of seconds of an hour
     */
    private readonly hourSeconds: number = 3600;
    /**
     * the backend service
     */
    private backend = inject(backend);
    /**
     * the language service
     */
    private language = inject(language);

    /**
     * the days of the week prepared for display, relabeled when the language is switched
     */
    public days = computed<ActivityAssistantDayViewI[]>(() => {
        this.language.loadedLanguage();
        const today = moment().format('YYYY-MM-DD');
        return (this.week()?.days ?? []).map(day => {
            const share = day.capacity > 0 ? day.booked / day.capacity : (day.booked > 0 ? Infinity : 0);
            return {
                date: day.date,
                label: moment(day.date).format('dd DD.MM.'),
                booked: this.toHours(day.booked),
                capacity: this.toHours(day.capacity),
                percent: Math.min(100, Math.round(share * 100)),
                appointments: day.appointments,
                activityLabel: day.appointments == 1 ? 'LBL_ACTIVITY' : 'LBL_ACTIVITIES',
                absenceActivityLabel: day.appointments == 1 ? 'LBL_ACTIVITY_DESPITE_ABSENCE' : 'LBL_ACTIVITIES_DESPITE_ABSENCE',
                isHigh: share > this.highShare,
                isOverbooked: share > 1,
                isToday: day.date == today,
                tooltip: `${this.language.getLabel('LBL_WORKING_SCHEDULE')} ${this.toHours(day.scheduled)} h − ${this.language.getLabel('LBL_ABSENCE')} ${this.toHours(day.absent)} h`,
                absence: day.absence ? this.language.getFieldDisplayOptionValue('EmployeeAbsences', 'type', day.absence) : null
            };
        });
    });

    /**
     * loads the week initially and whenever the reload counter changes
     */
    constructor() {
        effect(() => {
            this.reloadCount();
            untracked(() => this.load());
        });
    }

    /**
     * loads the load of the current week
     */
    private load(): void {
        this.isLoading.set(true);
        this.backend.getRequest('module/Activities/assistant/workload').subscribe({
            next: (week: ActivityAssistantWeekI) => {
                this.week.set(week);
                this.isLoading.set(false);
            },
            error: () => this.isLoading.set(false)
        });
    }

    /**
     * seconds as hours rounded to a half hour
     * @param seconds
     */
    private toHours(seconds: number): number {
        return Math.round(seconds / this.hourSeconds * 2) / 2;
    }
}
