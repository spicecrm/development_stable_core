/**
 * @module ModuleManagementObjectives
 */
import {Component, computed, DestroyRef, effect, inject, Injector, input, output, signal, untracked} from '@angular/core';
import {outputToObservable, takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {CdkDragDrop, moveItemInArray} from '@angular/cdk/drag-drop';
import {Observable} from 'rxjs';
import {finalize, map, switchMap} from 'rxjs/operators';
import {language} from '../../../services/language.service';
import {modal} from '../../../services/modal.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {toast} from '../../../services/toast.service';
import {ManagementObjectivesService} from '../managementobjectives.service';
import {
    ManagementObjectiveCandidateI,
    ManagementObjectivePerspectiveGroupI,
    ManagementObjectivePlanI,
    ManagementObjectiveRowI
} from '../interfaces/managementobjectives.interfaces';
import {ManagementObjectiveParentLookupModal} from './managementobjectiveparentlookupmodal';

/**
 * the objectives of a plan: edited while it is a draft, weighted for an employee and arranged as balanced scorecard by perspective for a company code
 */
@Component({
    selector: 'management-objective-plan-set-panel',
    templateUrl: '../templates/managementobjectiveplansetpanel.html',
    providers: [ManagementObjectivesService],
    standalone: false
})
export class ManagementObjectivePlanSetPanel {

    /**
     * the id of the plan
     */
    public planId = input.required<string>();

    /**
     * the status of the plan in the record; the plan is loaded again when it or the plan id changes
     */
    public planStatus = input<string>();

    /**
     * true to open the objectives in edit mode once the plan is loaded, e.g. for a plan just created
     */
    public isEditingOnLoad = input<boolean>(false);

    /**
     * emits the plan after it was saved, so the record can be loaded again
     */
    public response = output<ManagementObjectivePlanI>();


    /**
     * the plan
     */
    public plan = signal<ManagementObjectivePlanI>(null);

    /**
     * the objectives as rows of the dialog
     */
    public rows = signal<ManagementObjectiveRowI[]>([]);

    /**
     * the company objectives the objectives can contribute to
     */
    public candidates = signal<ManagementObjectiveCandidateI[]>([]);


    /**
     * true while the plan loads the first time
     */
    public isLoading = signal<boolean>(true);

    /**
     * true while the objectives are shown as inputs instead of tiles
     */
    public isEditing = signal<boolean>(false);

    /**
     * true while a save is running
     */
    public isSaving = signal<boolean>(false);

    /**
     * the ids of saved objectives removed in the dialog
     */
    private deletedIds = signal<string[]>([]);

    /**
     * the role of the current user on the plan
     */
    public role = computed(() => this.plan() ? this.service.getRole(this.plan()) : 'none');

    /**
     * true while the objectives may be changed: a draft for the manager, the planner or HR, an agreed company plan for the planner or HR
     */
    public isEditable = computed(() => {
        const status = this.plan()?.plan_status;
        if (status == 'draft') return ['manager', 'planner', 'hr'].includes(this.role());
        return status == 'agreed' && this.isScorecard() && ['planner', 'hr'].includes(this.role());
    });

    /**
     * the sum of the weights
     */
    public weightSum = computed(() => this.service.sumWeights(this.rows()));

    /**
     * true when the weights add up to 100 %
     */
    public isWeightComplete = computed(() => this.weightSum() == 100);

    /**
     * the number of objectives that contribute to no company objective
     */
    public withoutParentCount = computed(() => this.rows().filter(row => !row.parent_id).length);

    /**
     * true for the plan of a company code: its objectives are shown as balanced scorecard by perspective instead of weighted
     */
    public isScorecard = computed(() => this.service.isScorecard(this.plan()?.parent_type));

    /**
     * the objectives by perspective of the balanced scorecard, plus those without a perspective when there are any
     */
    public perspectiveGroups = computed<ManagementObjectivePerspectiveGroupI[]>(() => this.service.groupByPerspective(this.rows()));

    /**
     * the number of objectives in no perspective of the balanced scorecard
     */
    public withoutPerspectiveCount = computed(() => this.perspectiveGroups().find(group => !group.perspective.value)?.rows.length ?? 0);


    /**
     * the width of the weight bar, at most 100
     */
    public weightBarWidth = computed(() => Math.min(this.weightSum(), 100));

    /**
     * loads, calculates and saves the objectives
     */
    private service = inject(ManagementObjectivesService);

    /**
     * shows errors
     */
    private toast = inject(toast);

    /**
     * opens the lookup of the company objectives
     */
    private modal = inject(modal);

    /**
     * creates the ids of new objectives
     */
    private modelutilities = inject(modelutilities);

    /**
     * resolves the error label
     */
    private language = inject(language);


    /**
     * the injector the lookup is opened with
     */
    private injector = inject(Injector);

    /**
     * ends the subscriptions with the panel
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the plan initially and again when the plan or the status of the record changes
     */
    constructor() {
        effect(() => {
            this.planId();
            this.planStatus();
            untracked(() => {
                this.isEditing.set(this.isEditingOnLoad());
                this.reload();
            });
        });
    }

    /**
     * adds an empty quantity objective
     */
    public addRow(): void {
        this.rows.update(rows => [...rows, this.service.newObjective(this.modelutilities.generateGuid(), this.plan())]);
    }

    /**
     * adds an empty quantity objective in the perspective of the balanced scorecard
     * @param category
     */
    public addRowTo(category: string): void {
        this.rows.update(rows => [...rows, this.service.newObjective(this.modelutilities.generateGuid(), this.plan(), category)]);
    }

    /**
     * the index of the objective in the rows
     * @param row
     */
    public indexOfRow(row: ManagementObjectiveRowI): number {
        return this.rows().indexOf(row);
    }

    /**
     * moves the dragged objective to the position and the perspective it was dropped at, saved right away outside the edit mode
     * @param event the drop, its containers hold the perspective values
     */
    public moveRowToPerspective(event: CdkDragDrop<string>): void {
        const groups = this.perspectiveGroups().map(group => ({value: group.perspective.value, rows: [...group.rows]}));
        const source = groups.find(group => group.value == event.previousContainer.data);
        const target = groups.find(group => group.value == event.container.data);
        const [moved] = source.rows.splice(event.previousIndex, 1);
        target.rows.splice(event.currentIndex, 0, {...moved, category: target.value});
        this.rows.set(groups.flatMap(group => group.rows));
        this.saveIfDisplayed();
    }

    /**
     * saves the objectives right away when they were moved as tiles, outside the edit mode
     */
    private saveIfDisplayed(): void {
        if (!this.isEditing()) this.saveDraft();
    }

    /**
     * changes fields of the objective at the index
     * @param index
     * @param changes
     */
    public updateRow(index: number, changes: Partial<ManagementObjectiveRowI>): void {
        this.rows.update(rows => rows.map((row, rowIndex) => rowIndex == index ? this.applyInheritance({...row, ...changes}) : row));
    }

    /**
     * moves the dragged objective to the position it was dropped at, saved right away outside the edit mode
     * @param event
     */
    public moveRow(event: CdkDragDrop<ManagementObjectiveRowI[]>): void {
        this.rows.update(rows => {
            const moved = [...rows];
            moveItemInArray(moved, event.previousIndex, event.currentIndex);
            return moved;
        });
        this.saveIfDisplayed();
    }

    /**
     * removes the objective at the index; a saved one is deleted on save
     * @param index
     */
    public removeRow(index: number): void {
        const row = this.rows()[index];
        if (!row.isNew) this.deletedIds.update(ids => [...ids, row.id]);
        this.rows.update(rows => rows.filter((candidate, rowIndex) => rowIndex != index));
    }

    /**
     * lets the user pick the company objective the objective at the index contributes to, or remove it
     * @param index
     */
    public pickParent(index: number): void {
        this.modal.openStaticModal(ManagementObjectiveParentLookupModal, false, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.setInput('groups', this.service.groupCandidates(this.candidates()));
                modalRef.setInput('selectedId', this.rows()[index].parent_id ?? '');
                return outputToObservable(modalRef.instance.response);
            }),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(candidate => this.updateRow(index, {parent_id: candidate?.id ?? '', parent_name: candidate?.name ?? '', parentObjective: candidate ?? undefined}));
    }

    /**
     * saves the objectives and shows them as tiles again
     */
    public saveDraft(): void {
        this.run(this.saveTargets());
    }

    /**
     * discards the changes, shows the objectives as tiles again and loads the plan again
     */
    public discard(): void {
        this.isEditing.set(false);
        this.reload(true);
    }

    /**
     * saves the objectives and deletions, then reads the plan again
     */
    private saveTargets(): Observable<ManagementObjectivePlanI> {
        const rows = this.isScorecard() ? this.perspectiveGroups().flatMap(group => group.rows) : this.rows();
        return this.service.saveObjectives(rows.map((row, index) => this.service.toTargetData(row, index)), this.deletedIds()).pipe(
            switchMap(() => this.service.loadPlan(this.planId()))
        );
    }

    /**
     * runs a save behind a saving dialog with the inputs disabled, confirms it with a toast, ends the edit mode, emits the saved plan and loads the plan again; shows the error of the backend
     * @param request
     */
    private run(request: Observable<ManagementObjectivePlanI>): void {
        this.isSaving.set(true);
        const awaitStopper = this.modal.await('LBL_SAVING');
        request.pipe(
            finalize(() => {
                this.isSaving.set(false);
                awaitStopper.emit(true);
            }),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: plan => {
                this.toast.sendToast(this.language.getLabel('LBL_DATA_SAVED'), 'success');
                this.isEditing.set(false);
                this.response.emit(plan);
                this.reload(true);
            },
            error: error => this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error', error?.error?.error?.message ?? '')
        });
    }

    /**
     * loads the plan, its objectives and the candidates to contribute to
     * @param isQuiet keeps the objectives shown instead of the spinner while loading
     */
    private reload(isQuiet: boolean = false): void {
        this.isLoading.set(!isQuiet);
        this.service.loadPlan(this.planId()).pipe(
            switchMap(plan => this.service.loadObjectives(plan.id).pipe(
                switchMap(objectives => this.service.loadCandidates(plan).pipe(map(candidates => ({plan, objectives, candidates}))))
            )),
            finalize(() => this.isLoading.set(false)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(({plan, objectives, candidates}) => {
            this.plan.set(plan);
            this.candidates.set(candidates);
            this.deletedIds.set([]);
            this.rows.set(objectives.map(objective => ({...objective, parentObjective: candidates.find(candidate => candidate.id == objective.parent_id)})));
        });
    }

    /**
     * takes over direction and unit from the quantity the objective contributes to
     * @param row
     */
    private applyInheritance(row: ManagementObjectiveRowI): ManagementObjectiveRowI {
        if (row.objective_type != 'quantity' || row.parentObjective?.objective_type != 'quantity') return row;
        return {...row, target_direction: row.parentObjective.target_direction, target_unit: row.parentObjective.target_unit};
    }
}
