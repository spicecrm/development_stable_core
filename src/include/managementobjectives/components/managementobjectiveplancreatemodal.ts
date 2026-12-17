/**
 * @module ModuleManagementObjectives
 */
import {Component, ComponentRef, computed, DestroyRef, inject, input, OnInit, output, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {finalize} from 'rxjs/operators';
import {broadcast} from '../../../services/broadcast.service';
import {language} from '../../../services/language.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {toast} from '../../../services/toast.service';
import {ManagementObjectivesService} from '../managementobjectives.service';
import {ManagementObjectiveDateInputT, ManagementObjectivePlanI} from '../interfaces/managementobjectives.interfaces';

declare var moment: any;

/**
 * dialog to create the next objective plan of a company code or an employee, taking over the objectives of the latest plan
 */
@Component({
    selector: 'management-objective-plan-create-modal',
    templateUrl: '../templates/managementobjectiveplancreatemodal.html',
    providers: [ManagementObjectivesService],
    standalone: false
})
export class ManagementObjectivePlanCreateModal implements OnInit {

    /**
     * the module of the parent: CompanyCodes or Employees
     */
    public parentType = input.required<string>();

    /**
     * the id of the parent
     */
    public parentId = input.required<string>();

    /**
     * emits the created plan
     */
    public response = output<ManagementObjectivePlanI>();

    /**
     * the modal wrapper reference, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the name of the new plan
     */
    public name = signal<string>('');

    /**
     * the first day of the new plan
     */
    public dateStart = signal<string>('');

    /**
     * the last day of the new plan
     */
    public dateEnd = signal<string>('');

    /**
     * the latest plan of the parent, the objectives can be taken over from
     */
    public latestPlan = signal<ManagementObjectivePlanI>(null);

    /**
     * true when the objectives of the latest plan are taken over
     */
    public isCopying = signal<boolean>(false);

    /**
     * true while the plans of the parent load
     */
    public isLoading = signal<boolean>(true);

    /**
     * true while the plan is saved
     */
    public isSaving = signal<boolean>(false);

    /**
     * true when name and a valid period are given and no save is running
     */
    public canSave = computed(() => !this.isSaving() && !!this.name() && !!this.dateStart() && !!this.dateEnd() && this.dateEnd() >= this.dateStart());

    /**
     * loads and saves the plans
     */
    private service = inject(ManagementObjectivesService);

    /**
     * creates the id of the plan
     */
    private modelutilities = inject(modelutilities);

    /**
     * resolves the default name
     */
    private language = inject(language);

    /**
     * tells the lists about the new plan
     */
    private broadcast = inject(broadcast);

    /**
     * shows errors
     */
    private toast = inject(toast);

    /**
     * ends the subscriptions with the dialog
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the latest plan of the parent and presets period, name and the take over
     */
    public ngOnInit(): void {
        this.service.loadPlansOfParent(this.parentType(), this.parentId()).pipe(
            finalize(() => this.isLoading.set(false)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(plans => {
            const latest = plans[0] ?? null;
            const start = latest?.date_end ? moment(latest.date_end, 'YYYY-MM-DD').add(1, 'day') : moment().startOf('year');
            this.latestPlan.set(latest);
            this.isCopying.set(!!latest);
            this.setPeriod(start.format('YYYY-MM-DD'));
        });
    }

    /**
     * sets the start, the end one year later and the name with the year of the start
     * @param value
     */
    public setPeriod(value: ManagementObjectiveDateInputT): void {
        const dateStart = this.toDateString(value);
        this.dateStart.set(dateStart);
        if (!dateStart) return;
        const start = moment(dateStart, 'YYYY-MM-DD');
        const label = this.parentType() == 'CompanyCodes' ? 'LBL_MANAGEMENTOBJECTIVEPLAN_COMPANY_NAME' : 'LBL_MANAGEMENTOBJECTIVEPLAN_EMPLOYEE_NAME';
        this.dateEnd.set(start.clone().add(1, 'year').subtract(1, 'day').format('YYYY-MM-DD'));
        this.name.set(`${this.language.getLabel(label)} ${start.format('YYYY')}`);
    }

    /**
     * sets the last day of the plan
     * @param value
     */
    public setDateEnd(value: ManagementObjectiveDateInputT): void {
        this.dateEnd.set(this.toDateString(value));
    }

    /**
     * the date of a date input as YYYY-MM-DD, an empty string when there is none
     * @param value
     */
    private toDateString(value: ManagementObjectiveDateInputT): string {
        return !value ? '' : typeof value == 'string' ? value : value.format('YYYY-MM-DD');
    }

    /**
     * creates the plan, emits it and closes the dialog
     */
    public save(): void {
        const plan: Partial<ManagementObjectivePlanI> = {
            name: this.name(),
            parent_type: this.parentType(),
            parent_id: this.parentId(),
            date_start: this.dateStart(),
            date_end: this.dateEnd(),
            copied_from_id: this.isCopying() ? this.latestPlan()?.id ?? '' : ''
        };
        this.isSaving.set(true);
        this.service.savePlan(this.modelutilities.generateGuid(), plan).pipe(
            finalize(() => this.isSaving.set(false)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: saved => {
                this.broadcast.broadcastMessage('model.save', {id: saved.id, module: 'ManagementObjectivePlans', data: saved});
                this.response.emit(saved);
                this.close();
            },
            error: error => this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error', error?.error?.error?.message ?? '')
        });
    }

    /**
     * closes the dialog
     */
    public close(): void {
        this.self.destroy();
    }
}
