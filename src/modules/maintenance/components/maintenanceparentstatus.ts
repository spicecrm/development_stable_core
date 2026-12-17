/**
 * @module ModuleMaintenance
 */
import {Component, computed, DestroyRef, inject, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {merge} from 'rxjs';
import {debounceTime} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {language} from '../../../services/language.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {MaintenanceService} from '../services/maintenance.service';
import {MaintenanceParentChildI, MaintenanceParentOverviewI} from '../interfaces/maintenance.interfaces';

/** @ignore */
declare var moment: any;

/**
 * the maintenance state of an asset or equipment with its last and next maintenance, its open findings and the roll-up over its child records, reloaded whenever its tasks change
 */
@Component({
    selector: 'maintenance-parent-status',
    templateUrl: '../templates/maintenanceparentstatus.html',
    standalone: false
})
export class MaintenanceParentStatus {
    /**
     * the asset or equipment
     */
    public model = inject(model);

    /**
     * the overview of the asset or equipment, null until loaded
     */
    public overview: WritableSignal<MaintenanceParentOverviewI | null> = signal<MaintenanceParentOverviewI | null>(null);

    /**
     * whether the overview is loading
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * loads the overview and gives the badge classes
     */
    public maintenance = inject(MaintenanceService);

    /**
     * translates the states
     */
    private language = inject(language);

    /**
     * formats the dates
     */
    private userpreferences = inject(userpreferences);

    /**
     * ends the requests when the component goes
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the maintenance state as displayed, empty while not calculated
     */
    public stateDisplay = computed<string>(() => this.displayState(this.overview()?.state.maintenanceState ?? null));

    /**
     * the last maintenance date in the format of the user
     */
    public lastDate = computed<string>(() => this.formatDay(this.overview()?.state.lastMaintenanceDate ?? null));

    /**
     * the next maintenance date in the format of the user
     */
    public nextDate = computed<string>(() => this.formatDay(this.overview()?.state.nextMaintenanceDate ?? null));

    /**
     * the result of the last task as displayed
     */
    public lastResult = computed<string>(() => {
        const result = this.overview()?.state.lastTask?.result;
        return result ? this.language.getFieldDisplayOptionValue('MaintenanceTasks', 'result', result) : '';
    });

    /**
     * the plans the last task covered, or its name without plans
     */
    public lastTaskTitle = computed<string>(() => {
        const lastTask = this.overview()?.state.lastTask;
        return lastTask ? (lastTask.plans.join(', ') || lastTask.name) : '';
    });

    /**
     * the plans due on the next maintenance date, comma separated
     */
    public nextPlans = computed<string>(() => (this.overview()?.state.nextPlans ?? []).join(', '));

    /**
     * the child records with their state as displayed
     */
    public children = computed<{child: MaintenanceParentChildI, state: string}[]>(() =>
        (this.overview()?.children ?? []).map(child => ({child, state: this.displayState(child.maintenanceState)}))
    );

    /**
     * the worst maintenance state of the child records, null without children or states
     */
    public worstChildState = computed<string | null>(() => {
        const order = ['ok', 'due', 'overdue', 'out_of_service'];
        let worst: string | null = null;
        for (const child of this.overview()?.children ?? []) {
            if (child.maintenanceState && order.indexOf(child.maintenanceState) > order.indexOf(worst ?? '')) worst = child.maintenanceState;
        }
        return worst;
    });

    /**
     * the worst state of the child records as displayed
     */
    public worstChildDisplay = computed<string>(() => this.displayState(this.worstChildState()));

    constructor() {
        this.load();
        merge(this.maintenance.watchOverviewChanges(), this.maintenance.watchTaskListReloads(this.model.module, this.model.id)).pipe(
            debounceTime(300),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.load());
    }

    /**
     * loads the overview of the asset or equipment
     */
    public load(): void {
        this.maintenance.loadParentOverview(this.model.module, this.model.id).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(overview => {
            this.overview.set(overview);
            this.isLoading.set(false);
        });
    }

    /**
     * a maintenance state as displayed, empty for none
     * @param state
     */
    private displayState(state: string | null): string {
        return state ? this.language.getFieldDisplayOptionValue(this.model.module, 'maintenance_state', state) : '';
    }

    /**
     * a day in the date format of the user, empty for none
     * @param day Y-m-d
     */
    private formatDay(day: string | null): string {
        return day ? this.userpreferences.formatDate(moment(day, 'YYYY-MM-DD')) : '';
    }
}
