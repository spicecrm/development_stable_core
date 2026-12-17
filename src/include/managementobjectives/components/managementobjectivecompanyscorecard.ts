/**
 * @module ModuleManagementObjectives
 */
import {Component, computed, DestroyRef, inject, OnInit, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {finalize, switchMap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {metadata} from '../../../services/metadata.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {language} from '../../../services/language.service';
import {toast} from '../../../services/toast.service';
import {ManagementObjectivesService} from '../managementobjectives.service';
import {ManagementObjectivePerspectiveI, ManagementObjectivePlanI} from '../interfaces/managementobjectives.interfaces';

declare var moment: any;

/**
 * the balanced scorecard of a company code: its objective plans to choose from, the one of today preselected, and the objectives of the chosen plan by perspective
 */
@Component({
    selector: 'management-objective-company-scorecard',
    templateUrl: '../templates/managementobjectivecompanyscorecard.html',
    providers: [ManagementObjectivesService],
    standalone: false
})
export class ManagementObjectiveCompanyScorecard implements OnInit {

    /**
     * the objective plans of the company code, the latest first
     */
    public plans = signal<ManagementObjectivePlanI[]>([]);

    /**
     * the id of the chosen plan
     */
    public selectedPlanId = signal<string>('');

    /**
     * true while the plans load
     */
    public isLoading = signal<boolean>(true);

    /**
     * true while the plan of the current year is created
     */
    public isCreating = signal<boolean>(false);

    /**
     * the id of the plan created from the empty scorecard, opened in edit mode
     */
    public createdPlanId = signal<string>('');

    /**
     * the perspectives of the balanced scorecard, shown empty while the company code has no plan
     */
    public perspectives = signal<ManagementObjectivePerspectiveI[]>([]);

    /**
     * true when the user may create objective plans
     */
    public canCreate = signal<boolean>(false);

    /**
     * the chosen plan
     */
    public selectedPlan = computed(() => this.plans().find(plan => plan.id == this.selectedPlanId()));

    /**
     * the link to the record of the chosen plan
     */
    public selectedPlanLink = computed(() => `#/module/ManagementObjectivePlans/${this.selectedPlanId()}`);

    /**
     * loads the plans
     */
    private service = inject(ManagementObjectivesService);

    /**
     * the company code record
     */
    private model = inject(model);

    /**
     * checks the access to the plans
     */
    private metadata = inject(metadata);

    /**
     * creates the id of a new plan
     */
    private modelutilities = inject(modelutilities);

    /**
     * resolves the name of a new plan and the error label
     */
    private language = inject(language);

    /**
     * shows errors
     */
    private toast = inject(toast);

    /**
     * ends the subscription with the tab
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the plans each time the company code is loaded and keeps the chosen one, else chooses the plan of today or the latest
     */
    public ngOnInit(): void {
        this.perspectives.set(this.service.getPerspectives());
        this.canCreate.set(!!this.metadata.checkModuleAcl('ManagementObjectivePlans', 'create'));
        this.model.data$.pipe(
            switchMap(() => this.service.loadPlansOfParent('CompanyCodes', this.model.id)),
            finalize(() => this.isLoading.set(false)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(plans => {
            this.plans.set(plans);
            if (!plans.some(plan => plan.id == this.selectedPlanId())) this.selectedPlanId.set(this.findCurrentPlan(plans)?.id ?? '');
            this.isLoading.set(false);
        });
    }

    /**
     * creates the plan of the current year for the company code, chooses it and opens its objectives in edit mode
     */
    public createPlan(): void {
        const start = moment().startOf('year');
        const plan: Partial<ManagementObjectivePlanI> = {
            name: `${this.language.getLabel('LBL_MANAGEMENTOBJECTIVEPLAN_COMPANY_NAME')} ${start.format('YYYY')}`,
            parent_type: 'CompanyCodes',
            parent_id: this.model.id,
            date_start: start.format('YYYY-MM-DD'),
            date_end: start.clone().endOf('year').format('YYYY-MM-DD')
        };
        this.isCreating.set(true);
        this.service.savePlan(this.modelutilities.generateGuid(), plan).pipe(
            finalize(() => this.isCreating.set(false)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: saved => {
                this.createdPlanId.set(saved.id);
                this.plans.set([saved]);
                this.selectedPlanId.set(saved.id);
            },
            error: error => this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error', error?.error?.error?.message ?? '')
        });
    }

    /**
     * the plan whose period contains today, else the latest
     * @param plans the plans, the latest first
     */
    private findCurrentPlan(plans: ManagementObjectivePlanI[]): ManagementObjectivePlanI | undefined {
        const today = new Date().toISOString().substring(0, 10);
        return plans.find(plan => plan.date_start <= today && plan.date_end >= today) ?? plans[0];
    }
}
