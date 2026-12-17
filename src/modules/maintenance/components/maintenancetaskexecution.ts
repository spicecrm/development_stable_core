/**
 * @module ModuleMaintenance
 */
import {Component, computed, DestroyRef, effect, inject, Injector, OnInit, signal, untracked, WritableSignal} from '@angular/core';
import {outputToObservable, takeUntilDestroyed, toSignal} from '@angular/core/rxjs-interop';
import {forkJoin, from, Observable, of, Subject} from 'rxjs';
import {debounceTime, distinctUntilChanged, filter, map, switchMap, take, tap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {modal} from '../../../services/modal.service';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {language} from '../../../services/language.service';
import {MaintenanceService} from '../services/maintenance.service';
import {MaintenanceTaskCompletionModal} from './maintenancetaskcompletionmodal';
import {
    MaintenanceCompletionCheckI,
    MaintenanceFindingI,
    MaintenancePlanFilterOptionI,
    MaintenanceTaskReferenceFilesI,
    MaintenanceStepGroupI,
    MaintenanceTaskActionI,
    MaintenanceTaskCompletionInputI,
    MaintenanceTaskStepRecordI, MaintenanceTaskExecutionConfigI} from '../interfaces/maintenance.interfaces';

/**
 * the execution view of a maintenance task: the steps with their results, the findings, live completion check, sign-off and completion
 */
@Component({
    selector: 'maintenance-task-execution',
    templateUrl: '../templates/maintenancetaskexecution.html',
    providers: [view],
    host: {
        '(document:keydown.escape)': 'exitFullscreen()'
    },
    standalone: false
})
export class MaintenanceTaskExecution implements OnInit {
    /**
     * the actions of the execution offered in the button group next to the progress: release, start, pause, resume and defer
     */
    private static readonly EXECUTION_ACTIONS: string[] = ['release', 'start', 'pause', 'resume', 'defer'];

    /**
     * the configuration of the view, set where it is placed: showheader shows the title and the other actions also outside full screen
     */
    public componentconfig: MaintenanceTaskExecutionConfigI = {};

    /**
     * the steps of the task in their sequence
     */
    public steps: WritableSignal<MaintenanceTaskStepRecordI[]> = signal<MaintenanceTaskStepRecordI[]>([]);

    /**
     * whether the steps are being loaded
     */
    public isLoadingSteps: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the stencil steps shown while the steps load
     */
    public readonly stencils: number[] = [1, 2, 3];

    /**
     * the latest completion check of the task, undefined before the first one
     */
    public check: WritableSignal<MaintenanceCompletionCheckI> = signal<MaintenanceCompletionCheckI>(undefined);

    /**
     * whether the view covers the whole screen
     */
    public isFullscreen: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * whether an action request is running
     */
    public isBusy: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the task being executed
     */
    public model = inject(model);

    /**
     * keeps the read-only task fields of the view in display mode
     */
    public view = inject(view);

    /**
     * the current data of the task
     */
    private taskData = toSignal<Record<string, unknown>>(this.model.data$, {requireSync: true});

    /**
     * the status of the task
     */
    public status = computed(() => (this.taskData().status as string) ?? '');

    /**
     * whether the task is being carried out, in progress or paused
     */
    public isRunning = computed(() => ['in_progress', 'paused'].includes(this.status()));

    /**
     * whether the steps can be answered, which is only while the task is in progress
     */
    public isEditable = computed(() => this.status() === 'in_progress');

    /**
     * whether the task is completed and locked
     */
    public isCompleted = computed(() => this.status() === 'completed');

    /**
     * whether the task is signed off
     */
    public isSigned = computed(() => !!this.taskData().signature && !!this.taskData().date_signed);

    /**
     * the signature as image source, empty when the task is not signed
     */
    public signatureSource = computed(() => this.taskData().signature ? `data:image/jpeg;base64,${this.taskData().signature}` : '');

    /**
     * whether a ServiceTicket can be created for a finding, which needs the equipment as parent
     */
    public canCreateServiceTicket = computed(() => this.taskData().parent_type === 'ServiceEquipments');

    /**
     * the lifecycle actions possible for the task now
     */
    public actions = computed(() => MaintenanceService.ACTIONS.filter(action => this.maintenance.isActionAvailable(action, this.taskData())));

    /**
     * the execution actions possible now, shown in the button group next to the progress
     */
    public executionActions = computed(() => this.actions().filter(action => MaintenanceTaskExecution.EXECUTION_ACTIONS.includes(action.action)));

    /**
     * the other actions possible now, offered in full screen where the record header is covered
     */
    public otherActions = computed(() => this.actions().filter(action => !MaintenanceTaskExecution.EXECUTION_ACTIONS.includes(action.action)));

    /**
     * the answered share of the steps in percent
     */
    public progress = computed(() => {
        const check = this.check();
        return check?.steps ? Math.round(check.answeredSteps / check.steps * 100) : 0;
    });

    /**
     * the documents and attached files of the plans of the task and, by task step, of their plan steps
     */
    public referenceFiles: WritableSignal<MaintenanceTaskReferenceFilesI> = signal<MaintenanceTaskReferenceFilesI>({plans: [], steps: {}});

    /**
     * the steps grouped by the plan they come from, in the order of the steps, for the plan filter; a single group for a task of one plan
     */
    public stepGroups = computed<MaintenanceStepGroupI[]>(() => {
        const groups = new Map<string, MaintenanceStepGroupI>();
        for (const step of this.steps()) {
            const planId = step.maintenanceplan_id ?? '';
            if (!groups.has(planId)) groups.set(planId, {planId, planName: step.maintenanceplan_name ?? '', steps: [], answeredCount: 0});
            const group = groups.get(planId);
            group.steps.push(step);
            if (this.maintenance.isStepAnswered(step)) group.answeredCount++;
        }
        return [...groups.values()];
    });

    /**
     * whether the task covers several plans, so its steps show their plan and can be filtered by it
     */
    public isCombined = computed(() => this.stepGroups().length > 1);

    /**
     * whether the steps show their plan: on a combined task, except in the condensed view of a panel outside full screen
     */
    public showsPlanNames = computed<boolean>(() => this.isCombined() && (this.isFullscreen() || !this.componentconfig?.showheader));

    /**
     * the plan the steps are filtered by, empty for all steps
     */
    public planFilter: WritableSignal<string> = signal<string>('');

    /**
     * the steps shown: all, or those of the plan filtered by
     */
    public visibleSteps = computed(() => this.isCombined() && this.planFilter()
        ? this.steps().filter(step => (step.maintenanceplan_id ?? '') === this.planFilter())
        : this.steps());

    /**
     * the choices of the plan filter: all steps, then each plan, each with its answered and total steps
     */
    public planFilterOptions = computed<MaintenancePlanFilterOptionI[]>(() => [
        {value: '', label: `${this.language.getLabel('LBL_ALL')} ${this.answeredCount()} / ${this.steps().length}`},
        ...this.stepGroups().map(group => ({
            value: group.planId,
            label: `${group.planName || this.language.getLabel('LBL_STEPS')} ${group.answeredCount} / ${group.steps.length}`
        }))
    ]);

    /**
     * the steps that have a result, over all plans
     */
    public answeredCount = computed(() => this.stepGroups().reduce((count, group) => count + group.answeredCount, 0));

    /**
     * the steps whose result is a finding
     */
    public findings = computed<MaintenanceFindingI[]>(() => this.steps()
        .filter(step => this.isTrue(step.is_finding))
        .map(step => ({id: step.id, name: step.name, comment: step.comment})));

    /**
     * the result of the completed task as label
     */
    public resultLabel = computed(() => this.taskData().result ? `LBL_${(this.taskData().result as string).toUpperCase()}` : '');

    /**
     * whether completing first asks for the signature: the task requires a sign-off and is not signed yet
     */
    public needsSignature = computed(() => this.isTrue(this.taskData().requires_signoff) && !this.isSigned());

    /**
     * whether the completion modal can be opened: the task is in progress and no request is running
     */
    public canComplete = computed(() => this.isEditable() && !this.isBusy());

    /**
     * reads the steps and the completion check of the task
     */
    private backend = inject(backend);

    /**
     * posts the actions of the task
     */
    private maintenance = inject(MaintenanceService);

    /**
     * translates the choices of the plan filter
     */
    private language = inject(language);

    /**
     * opens the signature and new record modals
     */
    private modal = inject(modal);

    /**
     * the injector the modals and new records are created in
     */
    private injector = inject(Injector);

    /**
     * ends the check requests when the view is destroyed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the steps again whenever plans were added to or split off the task
     */
    private reloadOnPlanChange = effect(() => {
        const changed = this.maintenance.plansChangedTaskId();
        if (changed.taskId && changed.taskId === this.model.id) untracked(() => this.loadSteps());
    });

    /**
     * requests a new completion check, the latest one wins
     */
    private checkRequests$ = new Subject<void>();

    /**
     * loads the steps and starts the completion checks
     */
    public ngOnInit(): void {
        this.checkRequests$.pipe(
            debounceTime(300),
            switchMap(() => this.loadCheck()),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(check => this.check.set(check));

        this.model.data$.pipe(
            map(data => data?.status as string),
            distinctUntilChanged(),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.checkRequests$.next());

        this.loadSteps();
    }

    /**
     * takes the saved result of a step over and checks the completion again
     * @param step
     */
    public onStepChanged(step: MaintenanceTaskStepRecordI): void {
        this.steps.update(steps => steps.map(current => current.id === step.id ? {...current, ...step} : current));
        this.checkRequests$.next();
    }

    /**
     * switches the view between full screen and its place in the record
     */
    public toggleFullscreen(): void {
        this.isFullscreen.update(isFullscreen => !isFullscreen);
    }

    /**
     * leaves full screen, used for the escape key
     */
    public exitFullscreen(): void {
        this.isFullscreen.set(false);
    }

    /**
     * runs a lifecycle action of the task, asking for reason and date first where it needs them
     * @param action
     */
    public runAction(action: MaintenanceTaskActionI): void {
        this.isBusy.set(true);
        this.maintenance.runAction(this.model, action, this.injector).subscribe({
            next: () => this.isBusy.set(false),
            error: () => this.isBusy.set(false),
            complete: () => {
                this.isBusy.set(false);
                this.checkRequests$.next();
            }
        });
    }

    /**
     * opens the completion modal and completes and locks the task with what it hands back, signing the task off first when a signature was asked for
     */
    public complete(): void {
        let completion: MaintenanceTaskCompletionInputI;
        this.modal.openStaticModal(MaintenanceTaskCompletionModal, true, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.setInput('taskId', this.model.id);
                modalRef.setInput('requiresSignature', this.needsSignature());
                return outputToObservable(modalRef.instance.response);
            }),
            take(1),
            tap(input => completion = input),
            switchMap(input => input.signature ? from(this.toJpeg(input.signature)).pipe(switchMap(signature => this.postAction('sign', {signature}))) : of(true)),
            filter(isSigned => isSigned),
            switchMap(() => this.postAction('complete', {result: completion.result, closing_remark: completion.closing_remark || undefined}))
        ).subscribe();
    }

    /**
     * opens a new corrective task for the asset of the task, linked to the task as its follow-up
     * @param finding
     */
    public createCorrectiveTask(finding: MaintenanceFindingI): void {
        const data = this.taskData();
        this.maintenance.newRecord('MaintenanceTasks', {
            name: finding.name, maintenance_type: 'corrective', priority: data.priority,
            parent_type: data.parent_type, parent_id: data.parent_id, parent_name: data.parent_name,
            followup_of_id: data.id, followup_of_name: data.name, findings_summary: finding.comment
        }, this.injector);
    }

    /**
     * opens a new ServiceTicket for the equipment of the task with the finding as description
     * @param finding
     */
    public createServiceTicket(finding: MaintenanceFindingI): void {
        const data = this.taskData();
        this.maintenance.newRecord('ServiceTickets', {
            name: finding.name, description: finding.comment, serviceequipment_id: data.parent_id, serviceequipment_name: data.parent_name
        }, this.injector);
    }

    /**
     * loads the steps of the task in their sequence with the documents and attached files of the plans and plan steps
     */
    private loadSteps(): void {
        forkJoin([this.maintenance.loadSteps(this.model.id), this.maintenance.loadReferenceFiles(this.model.id)]).subscribe(([steps, files]) => {
            this.steps.set(steps);
            this.referenceFiles.set(files);
            this.isLoadingSteps.set(false);
        });
    }

    /**
     * reads the completion check for the proposed result, undefined when it fails
     */
    private loadCheck(): Observable<MaintenanceCompletionCheckI> {
        return this.maintenance.getCompletionCheck(this.model.id);
    }

    /**
     * converts the png data url of the signature pad to a base64 jpeg without the data url prefix, the format the task stores
     * @param pngDataUrl
     */
    private toJpeg(pngDataUrl: string): Promise<string> {
        return new Promise((resolve, reject) => {
            const image = new Image();
            image.onload = () => {
                const canvas = document.createElement('canvas');
                canvas.width = image.width;
                canvas.height = image.height;
                canvas.getContext('2d').drawImage(image, 0, 0);
                resolve(canvas.toDataURL('image/jpeg', 0.8).split('base64,')[1] ?? '');
            };
            image.onerror = () => reject(new Error('signature cannot be read'));
            image.src = pngDataUrl;
        });
    }

    /**
     * posts an action of the task through the maintenance service and checks the completion again afterwards
     * @param action
     * @param body
     */
    private postAction(action: string, body: Record<string, unknown>): Observable<boolean> {
        this.isBusy.set(true);
        return this.maintenance.postAction(this.model, action, body).pipe(
            tap(() => {
                this.isBusy.set(false);
                this.checkRequests$.next();
            })
        );
    }

    /**
     * whether a flag of the backend is set, whatever form it comes in
     * @param flag
     */
    private isTrue(flag: unknown): boolean {
        return this.maintenance.isTrue(flag);
    }
}
