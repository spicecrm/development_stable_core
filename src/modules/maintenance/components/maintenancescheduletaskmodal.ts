/**
 * @module ModuleMaintenance
 */
import {Component, ComponentRef, inject, OnInit, output, signal, WritableSignal} from '@angular/core';
import {HttpErrorResponse} from '@angular/common/http';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {toast} from '../../../services/toast.service';
import {view} from '../../../services/view.service';
import {MaintenancePlanAssignmentRecordI, MaintenancePlanOptionI, MaintenanceTaskI} from '../interfaces/maintenance.interfaces';

declare var moment: any;

/**
 * modal that picks one of the active maintenance plans linked to an asset or equipment and a planned date and creates the task of that plan for an asset or equipment
 */
@Component({
    selector: 'maintenance-schedule-task-modal',
    templateUrl: '../templates/maintenancescheduletaskmodal.html',
    providers: [model, view],
    standalone: false
})
export class MaintenanceScheduleTaskModal implements OnInit {
    /**
     * emits the task created
     */
    public response = output<MaintenanceTaskI>();

    /**
     * the module of the asset or equipment the task is for, set by the caller before the modal opens
     */
    public parentType: string;

    /**
     * the id of the asset or equipment the task is for, set by the caller before the modal opens
     */
    public parentId: string;

    /**
     * the modal wrapper reference, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the active maintenance plans linked to the asset or equipment, the only ones offered
     */
    public plans: WritableSignal<MaintenancePlanOptionI[]> = signal<MaintenancePlanOptionI[]>([]);

    /**
     * true while the linked plans are loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the id of the picked plan
     */
    public planId: WritableSignal<string> = signal<string>('');

    /**
     * true while the task is being created
     */
    public isSaving: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the new task holding the picked plan and date
     */
    public model = inject(model);

    /**
     * keeps the fields of the modal in edit mode
     */
    public view = inject(view);

    /**
     * sends the schedule request
     */
    private backend = inject(backend);

    /**
     * converts the picked date to the backend format
     */
    private modelutilities = inject(modelutilities);

    /**
     * translates the error message of a refused request
     */
    private language = inject(language);

    /**
     * shows a refused request
     */
    private toast = inject(toast);

    /**
     * initializes the task with the asset or equipment and the planned date preset to now, opens its fields for editing and loads the linked plans
     */
    public ngOnInit(): void {
        this.model.module = 'MaintenanceTasks';
        this.model.initialize();
        this.model.setFields({parent_type: this.parentType, parent_id: this.parentId, date_planned: moment().seconds(0).milliseconds(0)});
        this.view.isEditable = true;
        this.view.setEditMode();
        this.loadPlans();
    }

    /**
     * loads the plans of the active assignments of the asset or equipment and picks the plan when there is only one
     */
    private loadPlans(): void {
        const params = {
            fields: JSON.stringify(['name', 'planassignment_status']),
            limit: -99,
            sort: JSON.stringify({sortfield: 'name', sortdirection: 'ASC'})
        };
        this.backend.getRequest(`module/${this.parentType}/${this.parentId}/related/maintenanceplans`, params).subscribe({
            next: (response: MaintenancePlanAssignmentRecordI[] | {list: MaintenancePlanAssignmentRecordI[]}) => {
                const records = Array.isArray(response) ? response : (response?.list ?? []);
                const activePlans: MaintenancePlanOptionI[] = records
                    .filter(plan => plan.planassignment_status === 'active')
                    .map(plan => ({id: plan.id, name: plan.name}));
                this.plans.set(activePlans);
                if (activePlans.length === 1) this.planId.set(activePlans[0].id);
                this.isLoading.set(false);
            },
            error: () => this.isLoading.set(false)
        });
    }

    /**
     * whether a plan and a date are picked and no request is running
     */
    public get canSave(): boolean {
        return !this.isSaving() && !!this.planId() && !!this.model.getField('date_planned');
    }

    /**
     * creates the task of the picked plan on the picked date, emits it and closes the modal; a refused request is shown as a toast
     */
    public save(): void {
        this.isSaving.set(true);
        const body = {
            date_planned: this.modelutilities.spice2backend('MaintenanceTasks', 'date_planned', this.model.getField('date_planned'))
        };
        this.backend.postRequest(`module/MaintenancePlans/${this.planId()}/schedule/${this.parentType}/${this.parentId}`, {}, body).subscribe({
            next: (task: MaintenanceTaskI) => {
                this.response.emit(task);
                this.self.destroy();
            },
            error: (error: HttpErrorResponse) => {
                this.isSaving.set(false);
                const message: string | undefined = error?.error?.error?.message;
                this.toast.sendToast(message ? this.language.getLabel(message) : this.language.getLabel('LBL_ERROR'), 'error');
            }
        });
    }

    /**
     * closes the modal without creating a task
     */
    public cancel(): void {
        this.self.destroy();
    }
}
