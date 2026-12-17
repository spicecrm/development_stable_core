/**
 * @module ModuleMaintenance
 */
import {Component, computed, DestroyRef, effect, inject, signal, untracked, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {Router} from '@angular/router';
import {CdkDragDrop} from '@angular/cdk/drag-drop';
import {Subscription} from 'rxjs';
import {language} from '../../../services/language.service';
import {modal} from '../../../services/modal.service';
import {session} from '../../../services/session.service';
import {navigationtab} from '../../../services/navigationtab.service';
import {MaintenanceService} from '../services/maintenance.service';
import {
    MaintenancePlannerAvailabilityI,
    MaintenancePlannerBacklogCardI,
    MaintenancePlannerBacklogSortT,
    MaintenancePlannerBoardI,
    MaintenancePlannerCellI,
    MaintenancePlannerDayI,
    MaintenancePlannerFilterI,
    MaintenancePlannerFilterRecordI,
    MaintenancePlannerLaneI,
    MaintenancePlannerRowI,
    MaintenancePlannerSlotI,
    MaintenancePlannerSuggestionDisplayI,
    MaintenancePlannerSuggestionI,
    MaintenancePlannerTaskDisplayI,
    MaintenancePlannerTaskI,
    MaintenancePlannerTaskRowI,
    MaintenancePlannerWeekI
} from '../interfaces/maintenance.interfaces';

/** @ignore */
declare var moment: any;

/**
 * planning board of maintenance tasks laid out like the project console: resources with their load by day from their service calendar, a tray of unscheduled tasks to drag onto them with the days they fit on highlighted, suggested free slots, conflicts, absences and a drawer of the selected task
 */
@Component({
    selector: 'maintenance-planner-board',
    templateUrl: '../templates/maintenanceplannerboard.html',
    standalone: false
})
export class MaintenancePlannerBoard {
    /**
     * the format of a date and time sent to the backend
     */
    private static readonly DB_FORMAT = 'YYYY-MM-DD HH:mm:ss';

    /**
     * the format of a day key
     */
    private static readonly DAY_FORMAT = 'YYYY-MM-DD';

    /**
     * the module of an internal resource lane
     */
    private static readonly EMPLOYEE_MODULE = 'Employees';

    /**
     * the module of the assets of a company code, the only parents with a company code and a location
     */
    private static readonly ASSET_MODULE = 'CompanyCodeAssets';

    /**
     * the number of days shown, chosen by the user
     */
    public dayCount: WritableSignal<number> = signal<number>(14);

    /**
     * the choices of the number of days shown
     */
    public readonly dayCounts: number[] = [7, 14, 28];

    /**
     * the monday the period starts on, in the time zone of the user
     */
    public periodStart: WritableSignal<any> = signal<any>(null);

    /**
     * the board of the period, null until loaded
     */
    public board: WritableSignal<MaintenancePlannerBoardI | null> = signal<MaintenancePlannerBoardI | null>(null);

    /**
     * whether the board is loading
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * whether a change is being saved
     */
    public isSaving: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the lanes added by the user, as module:id
     */
    public addedLanes: WritableSignal<string[]> = signal<string[]>([]);

    /**
     * which tasks the board shows, each empty for all
     */
    public filter: WritableSignal<MaintenancePlannerFilterI> = signal<MaintenancePlannerFilterI>({parenttype: '', companycode: '', location: ''});

    /**
     * the keys of the collapsed lanes as module:id
     */
    public collapsed: WritableSignal<Set<string>> = signal<Set<string>>(new Set<string>());

    /**
     * the id of the task shown in the drawer
     */
    public selectedId: WritableSignal<string | null> = signal<string | null>(null);

    /**
     * whether the tray of the unscheduled tasks shows its cards
     */
    public isTrayOpen: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the text the unscheduled tasks are filtered by
     */
    public backlogSearch: WritableSignal<string> = signal<string>('');

    /**
     * the order of the unscheduled tasks
     */
    public backlogSort: WritableSignal<MaintenancePlannerBacklogSortT> = signal<MaintenancePlannerBacklogSortT>('due');

    /**
     * the task being dragged, null when none is
     */
    public draggedTask: WritableSignal<MaintenancePlannerTaskI | null> = signal<MaintenancePlannerTaskI | null>(null);

    /**
     * the free slots suggested for the selected task
     */
    public suggestions: WritableSignal<MaintenancePlannerSuggestionI[]> = signal<MaintenancePlannerSuggestionI[]>([]);

    /**
     * whether the suggestions are loading
     */
    public isSuggesting: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the request of the board still running, cancelled by the next load so an older answer never overwrites a newer one
     */
    private loadSubscription: Subscription | null = null;

    /**
     * the placeholder rows while the board loads
     */
    public readonly stencils: number[] = [1, 2, 3, 4, 5];

    /**
     * loads the board and schedules the tasks
     */
    private maintenance = inject(MaintenanceService);

    /**
     * translates the labels and enum values
     */
    private language = inject(language);

    /**
     * the placeholder of the search of the unscheduled tasks
     */
    public readonly searchPlaceholder: string = this.language.getLabel('LBL_SEARCH');

    /**
     * opens the lookup of a new resource
     */
    private modal = inject(modal);

    /**
     * gives the time zone of the user
     */
    private session = inject(session);

    /**
     * opens the records
     */
    private router = inject(Router);

    /**
     * sets the title of the tab
     */
    private navigationtab = inject(navigationtab, {optional: true});

    /**
     * ends the requests when the component goes
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the time zone of the user, the days of the board are its days
     */
    private timeZone: string = this.session.getSessionData('timezone') || moment.tz.guess(true);

    /**
     * the days of the period
     */
    public days = computed<MaintenancePlannerDayI[]>(() => {
        const start = this.periodStart();
        if (!start) return [];
        const today = this.now().format(MaintenancePlannerBoard.DAY_FORMAT);
        return Array.from({length: this.dayCount()}, (_, index) => {
            const day = start.clone().add(index, 'days');
            return {
                key: day.format(MaintenancePlannerBoard.DAY_FORMAT),
                label: day.format('DD'),
                title: day.format('dddd DD.MM.YYYY'),
                isToday: day.format(MaintenancePlannerBoard.DAY_FORMAT) === today,
                isWeekend: day.isoWeekday() > 5
            };
        });
    });

    /**
     * the calendar weeks over the day columns
     */
    public weeks = computed<MaintenancePlannerWeekI[]>(() => {
        const weeks: MaintenancePlannerWeekI[] = [];
        this.days().forEach(day => {
            const date = moment(day.key, MaintenancePlannerBoard.DAY_FORMAT);
            const name = `${date.isoWeekYear()}/${String(date.isoWeek()).padStart(2, '0')}`;
            if (weeks.at(-1)?.name === name) {
                weeks.at(-1).span++;
            } else {
                weeks.push({name, span: 1});
            }
        });
        return weeks;
    });

    /**
     * the unscheduled tasks as cards, filtered by the search text and sorted by due date or priority
     */
    public backlog = computed<MaintenancePlannerBacklogCardI[]>(() => {
        const search = this.backlogSearch().trim().toLowerCase();
        const today = this.now().format(MaintenancePlannerBoard.DAY_FORMAT);
        const cards = (this.board()?.backlog ?? [])
            .filter(task => !search || `${task.task_number} ${task.name} ${task.parent_name}`.toLowerCase().includes(search))
            .map(task => ({
                task,
                hours: task.planned_duration || 0,
                due: task.date_planned ? this.toUserTime(task.date_planned).format('DD.MM.YYYY') : '',
                isOverdue: !!task.date_planned && this.toDayKey(task.date_planned) < today
            }));
        return cards.sort((a, b) => this.backlogSort() === 'priority' ? this.comparePriority(a.task, b.task) || this.compareDue(a.task, b.task) : this.compareDue(a.task, b.task));
    });

    /**
     * the number of unscheduled tasks, unfiltered
     */
    public backlogCount = computed<number>(() => this.board()?.backlog.length ?? 0);

    /**
     * the resource rows with their cells by day, their task rows, their hours and their load
     */
    public rows = computed<MaintenancePlannerRowI[]>(() => (this.board()?.lanes ?? []).map(lane => this.buildRow(lane)));

    /**
     * the cells the dragged task fits in: present, not in the past and with enough free working hours
     */
    public fittingCells = computed<Set<MaintenancePlannerCellI>>(() => {
        const task = this.draggedTask();
        if (!task) return new Set<MaintenancePlannerCellI>();
        const hours = this.getHours(task) || 1;
        const today = this.now().format(MaintenancePlannerBoard.DAY_FORMAT);
        return new Set(this.rows().flatMap(row => row.cells).filter(cell => !cell.absence && cell.day.key >= today && cell.freeHours !== null && cell.freeHours >= hours));
    });

    /**
     * the suggested free slots as the drawer shows them
     */
    public suggestionDisplays = computed<MaintenancePlannerSuggestionDisplayI[]>(() => this.suggestions().map(suggestion => ({
        suggestion,
        slot: `${this.toUserTime(suggestion.start).format('dd DD.MM.YYYY HH:mm')} – ${this.toUserTime(suggestion.end).format('HH:mm')}`
    })));

    /**
     * the parent modules of the open tasks to filter by, with their names
     */
    public parentTypeOptions = computed<MaintenancePlannerFilterRecordI[]>(() =>
        (this.board()?.filterOptions.parentTypes ?? []).map(module => ({id: module, name: this.language.getModuleName(module)}))
    );

    /**
     * the company codes of the assets with open tasks to filter by
     */
    public companyCodeOptions = computed<MaintenancePlannerFilterRecordI[]>(() => this.board()?.filterOptions.companyCodes ?? []);

    /**
     * the locations of the assets with open tasks to filter by, those of the selected company code when one is
     */
    public locationOptions = computed<MaintenancePlannerFilterRecordI[]>(() => {
        const companyCodeId = this.filter().companycode;
        return (this.board()?.filterOptions.locations ?? []).filter(location => !companyCodeId || location.companyCodeId === companyCodeId);
    });

    /**
     * whether the board can be filtered by company code and location, which only assets have
     */
    public isAssetFilterable = computed<boolean>(() => !this.filter().parenttype || this.filter().parenttype === MaintenancePlannerBoard.ASSET_MODULE);

    /**
     * the number of scheduled tasks with a conflict
     */
    public conflictCount = computed<number>(() => (this.board()?.tasks ?? []).filter(task => task.conflicts.length > 0).length);

    /**
     * the task shown in the drawer, null when none is selected
     */
    public selectedTask = computed<MaintenancePlannerTaskI | null>(() => {
        const id = this.selectedId();
        const board = this.board();
        if (!id || !board) return null;
        return [...board.tasks, ...board.backlog].find(task => task.id === id) ?? null;
    });

    /**
     * what the drawer offers for the selected task
     */
    public selectedDisplay = computed<MaintenancePlannerTaskDisplayI | null>(() => {
        const task = this.selectedTask();
        if (!task) return null;
        return {isScheduled: !!task.date_scheduled_start, isMovable: this.isMovable(task)};
    });

    /**
     * starts the period at the monday of the current week, keeps the tab title in the language of the user and reloads the board when the period or the lanes change or a task changes elsewhere
     */
    constructor() {
        this.periodStart.set(this.now().startOf('isoWeek'));
        effect(() => {
            this.language.loadedLanguage();
            untracked(() => this.navigationtab?.setTabInfo({displayname: this.language.getLabel('LBL_MAINTENANCE_PLANNER'), displaymodule: 'MaintenanceTasks'}));
        });
        effect(() => {
            this.periodStart();
            this.dayCount();
            this.addedLanes();
            this.filter();
            untracked(() => this.load());
        });
        this.maintenance.watchOverviewChanges().pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.load(false));
    }

    /**
     * moves the period back by its length
     */
    public previousPeriod(): void {
        this.periodStart.set(this.periodStart().clone().subtract(this.dayCount(), 'days'));
    }

    /**
     * moves the period on by its length
     */
    public nextPeriod(): void {
        this.periodStart.set(this.periodStart().clone().add(this.dayCount(), 'days'));
    }

    /**
     * starts the period at the monday of the current week
     */
    public currentPeriod(): void {
        this.periodStart.set(this.now().startOf('isoWeek'));
    }

    /**
     * loads the board of the period, cancelling a load still running
     * @param showsLoading whether the stencils replace the board while it loads
     */
    public load(showsLoading: boolean = true): void {
        if (showsLoading) this.isLoading.set(true);
        const period = this.getPeriod();
        this.loadSubscription?.unsubscribe();
        this.loadSubscription = this.maintenance.loadPlannerBoard(period.start, period.end, this.addedLanes(), this.filter()).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(board => {
            this.board.set(board);
            this.isLoading.set(false);
        });
    }

    /**
     * filters the board by the module of the parents, and drops the company code and location when the module has none
     * @param parentType the module, empty for all
     */
    public setParentType(parentType: string): void {
        const isAsset = !parentType || parentType === MaintenancePlannerBoard.ASSET_MODULE;
        this.filter.update(current => isAsset ? {...current, parenttype: parentType} : {parenttype: parentType, companycode: '', location: ''});
    }

    /**
     * filters the board by the company code of the assets, and drops a location of another company code
     * @param companyCodeId the company code, empty for all
     */
    public setCompanyCode(companyCodeId: string): void {
        const location = (this.board()?.filterOptions.locations ?? []).find(entry => entry.id === this.filter().location);
        const keepsLocation = !companyCodeId || location?.companyCodeId === companyCodeId;
        this.filter.update(current => ({...current, companycode: companyCodeId, location: keepsLocation ? current.location : ''}));
    }

    /**
     * filters the board by the location of the assets
     * @param locationId the location, empty for all
     */
    public setLocation(locationId: string): void {
        this.filter.update(current => ({...current, location: locationId}));
    }

    /**
     * whether a row is expanded
     * @param key module:id of a lane
     */
    public isExpanded(key: string): boolean {
        return !this.collapsed().has(key);
    }

    /**
     * expands or collapses a row
     * @param key module:id of a lane
     */
    public toggleExpand(key: string): void {
        const collapsed = new Set(this.collapsed());
        if (collapsed.has(key)) {
            collapsed.delete(key);
        } else {
            collapsed.add(key);
        }
        this.collapsed.set(collapsed);
    }

    /**
     * expands or collapses all rows
     * @param isExpanded
     */
    public toggleExpandAll(isExpanded: boolean): void {
        this.collapsed.set(isExpanded ? new Set<string>() : new Set<string>(this.rows().map(row => this.laneKey(row.lane))));
    }

    /**
     * the key of a lane as module:id
     * @param lane
     */
    public laneKey(lane: MaintenancePlannerLaneI): string {
        return `${lane.module}:${lane.id}`;
    }

    /**
     * schedules a task dropped on a day of a lane at the start of the working time of that day, or takes it back into the backlog when dropped there; moved within its lane it keeps its time of day, and moved within the lane of a participant also its resource
     * @param event
     */
    public drop(event: CdkDragDrop<MaintenancePlannerCellI | null, MaintenancePlannerCellI | null, MaintenancePlannerTaskI>): void {
        this.draggedTask.set(null);
        if (event.previousContainer === event.container) return;

        const task = event.item.data;
        const cell = event.container.data;
        if (!cell) {
            if (task.date_scheduled_start) this.unschedule(task);
            return;
        }
        const origin = event.previousContainer.data;
        const isResourceLane = task.resource_type === cell.lane.module && task.resource_id === cell.lane.id;
        const isWithinLane = !!origin && this.laneKey(origin.lane) === this.laneKey(cell.lane);
        const lane = isWithinLane && !isResourceLane && task.resource_id ? {...cell.lane, module: task.resource_type, id: task.resource_id} : cell.lane;
        this.schedule(task, lane, this.getDroppedStart(task, cell, isResourceLane || isWithinLane));
    }

    /**
     * takes a task out of its slot back into the backlog, and loads its free slots when it is shown in the drawer
     * @param task
     */
    public unschedule(task: MaintenancePlannerTaskI): void {
        this.isSaving.set(true);
        this.maintenance.unscheduleOnPlanner(task.id).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            this.isSaving.set(false);
            this.load(false);
            if (this.selectedId() === task.id) this.loadSuggestions(task);
        });
    }

    /**
     * shows a task in the drawer, or closes the drawer when it is shown already; loads the free slots of an unscheduled task
     * @param task
     */
    public select(task: MaintenancePlannerTaskI): void {
        if (this.selectedId() === task.id) {
            this.closeDrawer();
            return;
        }
        this.selectedId.set(task.id);
        this.suggestions.set([]);
        if (!task.date_scheduled_start && this.isMovable(task)) this.loadSuggestions(task);
    }

    /**
     * shows an unscheduled task in the drawer with its free slots
     * @param task
     */
    public planTask(task: MaintenancePlannerTaskI): void {
        if (this.selectedId() !== task.id) this.select(task);
    }

    /**
     * schedules the selected task into a suggested slot and shows the period of that slot
     * @param suggestion
     */
    public applySuggestion(suggestion: MaintenancePlannerSuggestionI): void {
        const task = this.selectedTask();
        const lane = this.board()?.lanes.find(entry => entry.module === MaintenancePlannerBoard.EMPLOYEE_MODULE && entry.id === suggestion.employeeId);
        if (!task || !lane) return;

        const start = this.toUserTime(suggestion.start);
        this.suggestions.set([]);
        this.schedule(task, lane, start);
        const periodEnd = this.periodStart().clone().add(this.dayCount(), 'days');
        if (start.isBefore(this.periodStart()) || !start.isBefore(periodEnd)) this.periodStart.set(start.clone().startOf('isoWeek'));
    }

    /**
     * closes the drawer
     */
    public closeDrawer(): void {
        this.selectedId.set(null);
        this.suggestions.set([]);
    }

    /**
     * the label of a conflict type
     * @param type
     */
    public conflictLabel(type: string): string {
        switch (type) {
            case 'absence':
                return 'LBL_ABSENCE';
            case 'workingtime':
                return 'LBL_MAINTENANCE_OUTSIDE_WORKING_TIME';
            default:
                return 'LBL_MAINTENANCE_TASK';
        }
    }

    /**
     * opens the lookup of an employee or a provider account and adds it as a lane
     * @param module Employees or Accounts
     */
    public addLane(module: string): void {
        this.modal.openModal('ObjectModalModuleLookup').subscribe(lookup => {
            lookup.instance.module = module;
            lookup.instance.multiselect = false;
            lookup.instance.selectedItems.pipe(takeUntilDestroyed(this.destroyRef)).subscribe((items: {id: string}[]) => {
                const key = items.length ? `${module}:${items[0].id}` : '';
                if (key && !this.addedLanes().includes(key)) this.addedLanes.update(lanes => [...lanes, key]);
            });
        });
    }

    /**
     * opens a record in a new view
     * @param module
     * @param id
     */
    public openRecord(module: string, id: string): void {
        this.router.navigate([`/module/${module}/${id}`]);
    }

    /**
     * loads the free slots of the employees on the board for a task
     * @param task
     */
    private loadSuggestions(task: MaintenancePlannerTaskI): void {
        const employeeIds = (this.board()?.lanes ?? []).filter(lane => lane.module === MaintenancePlannerBoard.EMPLOYEE_MODULE).map(lane => lane.id);
        if (employeeIds.length === 0) return;

        this.isSuggesting.set(true);
        this.maintenance.loadPlannerSuggestions(task.id, employeeIds).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(suggestions => {
            if (this.selectedId() === task.id) this.suggestions.set(suggestions);
            this.isSuggesting.set(false);
        });
    }

    /**
     * compares two tasks by due date, tasks without one last
     * @param a
     * @param b
     */
    private compareDue(a: MaintenancePlannerTaskI, b: MaintenancePlannerTaskI): number {
        return (a.date_planned || '9999').localeCompare(b.date_planned || '9999');
    }

    /**
     * compares two tasks by priority, the highest first
     * @param a
     * @param b
     */
    private comparePriority(a: MaintenancePlannerTaskI, b: MaintenancePlannerTaskI): number {
        const order = ['h', 'm', 'l'];
        const rank = (task: MaintenancePlannerTaskI): number => {
            const index = order.indexOf(task.priority);
            return index < 0 ? order.length : index;
        };
        return rank(a) - rank(b);
    }

    /**
     * the current moment in the time zone of the user
     */
    private now(): any {
        return moment().tz(this.timeZone);
    }

    /**
     * a database date and time in the time zone of the user
     * @param dateTime UTC
     */
    private toUserTime(dateTime: string): any {
        return moment.utc(dateTime).tz(this.timeZone);
    }

    /**
     * the day of a database date and time in the time zone of the user, empty when there is none
     * @param dateTime UTC
     */
    private toDayKey(dateTime: string | null): string {
        return dateTime ? this.toUserTime(dateTime).format(MaintenancePlannerBoard.DAY_FORMAT) : '';
    }

    /**
     * schedules a task into a lane from the given start, keeping the length of its slot, and reloads the board
     * @param task
     * @param lane
     * @param start in the time zone of the user
     */
    private schedule(task: MaintenancePlannerTaskI, lane: MaintenancePlannerLaneI, start: any): void {
        const period = this.getPeriod();
        const slot: MaintenancePlannerSlotI = {
            date_scheduled_start: start.clone().utc().format(MaintenancePlannerBoard.DB_FORMAT),
            resource_type: lane.module,
            resource_id: lane.id,
            period_start: period.start,
            period_end: period.end
        };
        if (task.date_scheduled_start && task.date_scheduled_end) {
            const minutes = moment.utc(task.date_scheduled_end).diff(moment.utc(task.date_scheduled_start), 'minutes');
            slot.date_scheduled_end = start.clone().add(minutes, 'minutes').utc().format(MaintenancePlannerBoard.DB_FORMAT);
        }

        this.isSaving.set(true);
        this.maintenance.scheduleOnPlanner(task.id, slot).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            this.isSaving.set(false);
            this.load(false);
        });
    }

    /**
     * the start of a task dropped on a cell: the time of day of its slot when it keeps it, else the start of the working time of the employee on that day, else 08:00
     * @param task
     * @param cell
     * @param keepsTime whether a scheduled task keeps its time of day
     */
    private getDroppedStart(task: MaintenancePlannerTaskI, cell: MaintenancePlannerCellI, keepsTime: boolean): any {
        const day = moment.tz(cell.day.key, MaintenancePlannerBoard.DAY_FORMAT, this.timeZone);
        if (task.date_scheduled_start && keepsTime) {
            const current = this.toUserTime(task.date_scheduled_start);
            return day.hours(current.hours()).minutes(current.minutes());
        }

        // without a calendar a task starts at the beginning of a regular working day
        const [hours, minutes] = (cell.lane.availability?.[cell.day.key]?.times[0]?.start ?? '08:00').split(':').map(Number);
        return day.hours(hours).minutes(minutes);
    }

    /**
     * the period as UTC dates in database format, the end exclusive
     */
    private getPeriod(): {start: string, end: string} {
        const start = this.periodStart().clone();
        return {
            start: start.clone().utc().format(MaintenancePlannerBoard.DB_FORMAT),
            end: start.clone().add(this.dayCount(), 'days').utc().format(MaintenancePlannerBoard.DB_FORMAT)
        };
    }

    /**
     * the row of a lane: its tasks as resource or participant, its cells by day with load, working time and absence, and its totals
     * @param lane
     */
    private buildRow(lane: MaintenancePlannerLaneI): MaintenancePlannerRowI {
        const isEmployee = lane.module === MaintenancePlannerBoard.EMPLOYEE_MODULE;
        const tasks: MaintenancePlannerTaskRowI[] = [];
        (this.board()?.tasks ?? []).forEach(task => {
            const isResource = task.resource_type === lane.module && task.resource_id === lane.id;
            const isSupport = !isResource && isEmployee && task.participants.some(participant => participant.id === lane.id);
            if (!isResource && !isSupport) return;

            const start = task.date_scheduled_start ?? task.provider_appointment;
            tasks.push({task, dayKey: this.toDayKey(start), time: start ? this.toUserTime(start).format('HH:mm') : '', hours: this.getHours(task), isSupport, isMovable: this.isMovable(task)});
        });
        tasks.sort((a, b) => `${a.dayKey} ${a.time}`.localeCompare(`${b.dayKey} ${b.time}`));

        const cells = this.days().map(day => this.buildCell(lane, day, tasks));
        const hours = tasks.reduce((sum, row) => sum + row.hours, 0);
        const capacity = lane.availability ? cells.reduce((sum, cell) => sum + (cell.capacity ?? 0), 0) : null;
        return {
            lane,
            cells,
            tasks,
            hours: Math.round(hours * 10) / 10,
            capacity: capacity === null ? null : Math.round(capacity * 10) / 10,
            intensity: capacity ? Math.round(hours / capacity * 100) : null
        };
    }

    /**
     * the cell of a lane on a day: the hours scheduled against the working hours, the absence and whether the employee works that day
     * @param lane
     * @param day
     * @param tasks the task rows of the lane
     */
    private buildCell(lane: MaintenancePlannerLaneI, day: MaintenancePlannerDayI, tasks: MaintenancePlannerTaskRowI[]): MaintenancePlannerCellI {
        const hours = tasks.filter(row => row.dayKey === day.key).reduce((sum, row) => sum + row.hours, 0);
        const absence = lane.module === MaintenancePlannerBoard.EMPLOYEE_MODULE
            ? (this.board()?.absences ?? []).find(entry => entry.employeeId === lane.id && entry.date_start <= day.key && entry.date_end >= day.key)
            : undefined;
        const availability = lane.availability?.[day.key];
        const capacity = availability ? (absence ? 0 : availability.hours) : null;
        const isOff = !!availability && availability.hours === 0;
        return {
            lane,
            day,
            hours,
            capacity,
            load: capacity ? Math.min(100, hours / capacity * 100) : 100,
            isOverloaded: capacity !== null && hours > capacity,
            absence: absence ? this.language.getFieldDisplayOptionValue('EmployeeAbsences', 'type', absence.type) : '',
            isOff,
            title: this.getCellTitle(day, availability, hours),
            freeHours: capacity === null ? null : Math.max(0, capacity - hours)
        };
    }

    /**
     * the title of a cell: the day, its working time or why there is none, and the hours scheduled
     * @param day
     * @param availability
     * @param hours
     */
    private getCellTitle(day: MaintenancePlannerDayI, availability: MaintenancePlannerAvailabilityI | undefined, hours: number): string {
        let workingTime = '';
        if (availability?.reason === 'holiday') {
            workingTime = this.language.getLabel('LBL_MAINTENANCE_HOLIDAY');
        } else if (availability) {
            workingTime = availability.times.map(time => `${time.start}–${time.end}`).join(', ') || this.language.getLabel('LBL_MAINTENANCE_NO_WORKING_TIME');
        }
        return [day.title, workingTime, hours > 0 ? `${hours} h` : ''].filter(part => part).join(' · ');
    }

    /**
     * the hours of the slot of a task, its planned duration when the slot has no end
     * @param task
     */
    private getHours(task: MaintenancePlannerTaskI): number {
        if (task.date_scheduled_start && task.date_scheduled_end) {
            return moment.utc(task.date_scheduled_end).diff(moment.utc(task.date_scheduled_start), 'minutes') / 60;
        }
        return task.planned_duration || 0;
    }

    /**
     * whether a task can be moved on the board
     * @param task
     */
    private isMovable(task: MaintenancePlannerTaskI): boolean {
        return ['planned', 'deferred'].includes(task.status);
    }
}
