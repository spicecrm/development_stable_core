/**
 * @module ModuleMaintenance
 */
import {inject, Injectable, Injector, signal, WritableSignal} from '@angular/core';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {HttpErrorResponse} from '@angular/common/http';
import {Router} from '@angular/router';
import {forkJoin, merge, Observable, of, Subject} from 'rxjs';
import {catchError, debounceTime, filter, map, skip, switchMap, take} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {broadcast} from '../../../services/broadcast.service';
import {language} from '../../../services/language.service';
import {modal} from '../../../services/modal.service';
import {model} from '../../../services/model.service';
import {session} from '../../../services/session.service';
import {toast} from '../../../services/toast.service';
import {MaintenanceTaskActionModal} from '../components/maintenancetaskactionmodal';
import {MaintenanceParentOverviewI, MaintenanceOutputTemplateI, MaintenanceCombinedAssignmentI, MaintenanceSplitTaskI, MaintenanceTaskReferenceFilesI, MaintenanceCompletionCheckI, MaintenanceTaskActionI, MaintenanceTaskActionInputI, MaintenanceTaskStepRecordI, MaintenancePlannerBoardI,
    MaintenancePlannerFilterI, MaintenancePlannerSlotI, MaintenancePlannerSuggestionI, MaintenancePlannerTaskI} from '../interfaces/maintenance.interfaces';

/**
 * runs the lifecycle actions of maintenance tasks: which are possible, asking for reason and date, posting them and showing refused ones
 */
@Injectable({providedIn: 'root'})
export class MaintenanceService {
    /**
     * the lifecycle actions with the statuses they are possible in
     */
    public static readonly ACTIONS: MaintenanceTaskActionI[] = [
        {action: 'unschedule', label: 'LBL_MAINTENANCE_UNSCHEDULE', needsReason: false, needsDate: false, statuses: ['planned', 'deferred']},
        {action: 'release', label: 'LBL_RELEASE', needsReason: false, needsDate: false, statuses: ['planned', 'deferred']},
        {action: 'start', label: 'LBL_MAINTENANCE_START', needsReason: false, needsDate: false, statuses: ['planned', 'deferred']},
        {action: 'pause', label: 'LBL_PAUSE', needsReason: true, needsDate: false, statuses: ['in_progress']},
        {action: 'resume', label: 'LBL_MAINTENANCE_RESUME', needsReason: false, needsDate: false, statuses: ['paused']},
        {action: 'defer', label: 'LBL_MAINTENANCE_DEFER', needsReason: true, needsDate: true, statuses: ['planned', 'deferred']},
        {action: 'skipplan', label: 'LBL_MAINTENANCE_SKIP_OCCURRENCE', needsReason: true, needsDate: false, statuses: ['planned', 'in_progress', 'deferred']},
        {action: 'cancel', label: 'LBL_CANCEL', needsReason: true, needsDate: false, statuses: ['planned', 'deferred']},
        {action: 'reopen', label: 'LBL_REOPEN', needsReason: true, needsDate: false, statuses: ['completed']},
    ];

    /**
     * the id of the task whose plans were changed last, so its panels and execution view reload their plans and steps
     */
    public plansChangedTaskId: WritableSignal<{taskId: string}> = signal<{taskId: string}>({taskId: ''});

    /**
     * the modules whose saved or deleted records change the maintenance overview of an asset or equipment
     */
    private static readonly OVERVIEW_MODULES: string[] = ['MaintenanceTasks', 'MaintenanceTaskSteps', 'MaintenancePlans', 'MaintenanceCounterReadings'];

    /**
     * posts the actions
     */
    private backend = inject(backend);

    /**
     * tells about saved and deleted records
     */
    private broadcast = inject(broadcast);

    /**
     * navigates to the preview of a file
     */
    private router = inject(Router);

    /**
     * emits when an action changed a task outside a save
     */
    private tasksChanged$: Subject<void> = new Subject<void>();

    /**
     * reloads a task whose plans changed, as its execution rules may have changed, and tells the views of the task
     * @param taskModel
     */
    private afterPlansChanged(taskModel: model): Observable<boolean> {
        return taskModel.getData(false, '', false).pipe(
            catchError(() => of(null)),
            map(() => {
                this.plansChangedTaskId.set({taskId: taskModel.id});
                return true;
            })
        );
    }

    /**
     * opens the reason and date modal
     */
    private modal = inject(modal);

    /**
     * tells whether the user may reopen a task
     */
    private session = inject(session);

    /**
     * translates the messages of refused actions
     */
    private language = inject(language);

    /**
     * shows refused actions
     */
    private toast = inject(toast);

    /**
     * the lifecycle action with the given name, undefined for an unknown one
     * @param name
     */
    public getAction(name: string): MaintenanceTaskActionI | undefined {
        return MaintenanceService.ACTIONS.find(action => action.action === name);
    }

    /**
     * whether an action is possible for a task in its current state and for the current user
     * @param action
     * @param task the data of the task
     */
    public isActionAvailable(action: MaintenanceTaskActionI, task: Record<string, unknown>): boolean {
        if (!action.statuses.includes(task.status as string)) return false;
        switch (action.action) {
            case 'release':
                return this.isTrue(task.requires_release) && !task.date_released;
            case 'unschedule':
                return !!task.date_scheduled_start;
            case 'skipplan':
                return !!task.trigger_reason;
            case 'reopen':
                return !!this.session.isAdmin;
            default:
                return true;
        }
    }

    /**
     * runs a lifecycle action on a task, asking for the reason and the new due date first where the action needs them
     * @param taskModel
     * @param action
     * @param injector the injector the modal is created in
     */
    public runAction(taskModel: model, action: MaintenanceTaskActionI, injector: Injector): Observable<boolean> {
        const input$: Observable<MaintenanceTaskActionInputI> = action.needsReason ? this.openActionModal(action, injector) : of({reason: '', date_planned: ''});
        return input$.pipe(
            switchMap(input => this.postAction(taskModel, action.action, {reason: input.reason || undefined, date_planned: input.date_planned || undefined}))
        );
    }

    /**
     * posts an action of a task, takes the updated task over into its model and tells the overviews; a refused action is shown as a toast and answers false
     * @param taskModel
     * @param action
     * @param body
     */
    public postAction(taskModel: model, action: string, body: Record<string, unknown>): Observable<boolean> {
        return this.backend.postRequest(`module/MaintenanceTasks/${taskModel.id}/actions/${action}`, {}, body).pipe(
            map((task: Record<string, unknown>) => {
                taskModel.setData(task);
                this.notifyTasksChanged();
                return true;
            }),
            catchError((error: HttpErrorResponse) => {
                this.showError(error);
                return of(false);
            })
        );
    }

    /**
     * the steps of a task in their sequence, an empty list when they cannot be read
     * @param taskId
     */
    public loadSteps(taskId: string): Observable<MaintenanceTaskStepRecordI[]> {
        const params = {
            fields: JSON.stringify(['name', 'sequence', 'instructions', 'step_type', 'is_required', 'allow_not_applicable', 'unit', 'min_value', 'max_value',
                'result_check', 'result_value', 'result_text', 'is_finding', 'comment', 'maintenanceplan_id', 'maintenanceplan_name']),
            limit: -99,
            sort: JSON.stringify({sortfield: 'sequence', sortdirection: 'ASC'})
        };
        return this.backend.getRequest(`module/MaintenanceTasks/${taskId}/related/maintenancetasksteps`, params).pipe(
            map((response: MaintenanceTaskStepRecordI[] | {list: MaintenanceTaskStepRecordI[]}) => Array.isArray(response) ? response : (response?.list ?? [])),
            catchError(() => of([]))
        );
    }

    /**
     * the assignments of the further plans a combined task covers, an empty list when it covers none or they cannot be read
     * @param taskId
     */
    public loadCombinedAssignments(taskId: string): Observable<MaintenanceCombinedAssignmentI[]> {
        return this.backend.getRequest(`module/MaintenanceTasks/${taskId}/plans/combined`).pipe(
            map((response: MaintenanceCombinedAssignmentI[]) => Array.isArray(response) ? response : []),
            catchError(() => of([]))
        );
    }

    /**
     * the plan assignments of the asset or equipment of a task whose plan can be added to it, an empty list when there are none or they cannot be read
     * @param taskId
     */
    public loadAddablePlans(taskId: string): Observable<MaintenanceCombinedAssignmentI[]> {
        return this.backend.getRequest(`module/MaintenanceTasks/${taskId}/plans/addable`).pipe(
            map((response: MaintenanceCombinedAssignmentI[]) => Array.isArray(response) ? response : []),
            catchError(() => of([]))
        );
    }

    /**
     * adds the plan of an assignment to a task with its steps, then reloads the task and tells its views; shows the reason when it is refused
     * @param taskModel
     * @param assignmentId
     */
    public addPlan(taskModel: model, assignmentId: string): Observable<boolean> {
        return this.backend.postRequest(`module/MaintenanceTasks/${taskModel.id}/plans/${assignmentId}`).pipe(
            switchMap(() => this.afterPlansChanged(taskModel)),
            catchError((error: HttpErrorResponse) => {
                this.showError(error);
                return of(false);
            })
        );
    }

    /**
     * takes a combined plan out of a task into a task of its own, then reloads the task and tells its views; shows the reason when it is refused
     * @param taskModel
     * @param assignmentId
     */
    public splitPlan(taskModel: model, assignmentId: string): Observable<MaintenanceSplitTaskI | null> {
        return this.backend.postRequest(`module/MaintenanceTasks/${taskModel.id}/plans/${assignmentId}/split`).pipe(
            switchMap((newTask: MaintenanceSplitTaskI) => this.afterPlansChanged(taskModel).pipe(map(() => newTask))),
            catchError((error: HttpErrorResponse) => {
                this.showError(error);
                return of(null);
            })
        );
    }

    /**
     * the reference files of a task, of its plans and by task step, empty lists when there are none or they cannot be read
     * @param taskId
     */
    public loadReferenceFiles(taskId: string): Observable<MaintenanceTaskReferenceFilesI> {
        return this.backend.getRequest(`module/MaintenanceTasks/${taskId}/referencefiles`).pipe(
            map((response: MaintenanceTaskReferenceFilesI) => ({plans: response?.plans ?? [], steps: response?.steps ?? {}})),
            catchError(() => of({plans: [], steps: {}}))
        );
    }

    /**
     * saves the given steps with their position as sequence, numbered from 1, and only those whose sequence changed
     * @param steps the steps in their new order
     */
    public saveStepOrder(steps: MaintenanceTaskStepRecordI[]): Observable<MaintenanceTaskStepRecordI[]> {
        const ordered = steps.map((step, index) => ({...step, sequence: index + 1}));
        const changed = ordered.filter((step, index) => Number(steps[index].sequence) !== step.sequence);
        if (changed.length === 0) return of(ordered);
        return forkJoin(changed.map(step => this.backend.postRequest(`module/MaintenanceTaskSteps/${step.id}`, {}, {sequence: step.sequence}))).pipe(
            map(() => ordered)
        );
    }

    /**
     * whether a step has a result as the completion check counts it: not applicable, a confirmation given, a check, a value or a text
     * @param step
     */
    public isStepAnswered(step: MaintenanceTaskStepRecordI): boolean {
        if (step.result_check === 'na') return true;
        switch (step.step_type) {
            case 'measurement':
            case 'counter_reading':
                return step.result_value !== null && step.result_value !== undefined && step.result_value !== '';
            case 'text':
                return !!(step.result_text ?? '').trim();
            case 'confirmation':
                return step.result_check === 'ok';
            default:
                return !!step.result_check;
        }
    }

    /**
     * the completion check of a task, for the given result or the proposed one; undefined when it fails
     * @param taskId
     * @param result empty for the proposed result
     */
    public getCompletionCheck(taskId: string, result?: string): Observable<MaintenanceCompletionCheckI> {
        return this.backend.getRequest(`module/MaintenanceTasks/${taskId}/completioncheck`, result ? {result} : {}).pipe(
            catchError(() => of(undefined))
        );
    }

    /**
     * the maintenance overview of an asset or equipment; null when it cannot be read
     * @param parentType
     * @param parentId
     */
    public loadParentOverview(parentType: string, parentId: string): Observable<MaintenanceParentOverviewI | null> {
        return this.backend.getRequest(`module/${parentType}/${parentId}/maintenanceoverview`).pipe(
            catchError(() => of(null))
        );
    }

    /**
     * the planner board of a period, null when it cannot be read
     * @param start the start of the period, UTC in database format
     * @param end the end of the period, UTC in database format, exclusive
     * @param lanes further lanes to show without a task in the period, as module:id
     * @param boardFilter which tasks to show, an empty value for all
     */
    public loadPlannerBoard(start: string, end: string, lanes: string[], boardFilter: MaintenancePlannerFilterI): Observable<MaintenancePlannerBoardI | null> {
        const params: Record<string, string> = {start, end, lanes: lanes.join(',')};
        Object.entries(boardFilter).filter(([, value]) => !!value).forEach(([key, value]) => params[key] = value);
        return this.backend.getRequest('module/MaintenanceTasks/planner', params).pipe(
            catchError(() => of(null))
        );
    }

    /**
     * schedules a task into a slot with a resource from the planner board and tells the overviews; null and a toast with the reason when it is refused
     * @param taskId
     * @param slot
     */
    public scheduleOnPlanner(taskId: string, slot: MaintenancePlannerSlotI): Observable<MaintenancePlannerTaskI | null> {
        return this.backend.putRequest(`module/MaintenanceTasks/${taskId}/planner`, {}, slot).pipe(
            map((task: MaintenancePlannerTaskI) => {
                this.notifyTasksChanged();
                return task;
            }),
            catchError((error: HttpErrorResponse) => {
                this.showError(error);
                return of(null);
            })
        );
    }

    /**
     * takes a task out of its slot back into the backlog of the planner and tells the overviews; false and a toast with the reason when it is refused
     * @param taskId
     */
    public unscheduleOnPlanner(taskId: string): Observable<boolean> {
        return this.backend.deleteRequest(`module/MaintenanceTasks/${taskId}/planner`).pipe(
            map(() => {
                this.notifyTasksChanged();
                return true;
            }),
            catchError((error: HttpErrorResponse) => {
                this.showError(error);
                return of(false);
            })
        );
    }

    /**
     * loads the earliest free slots of the given employees for a task, an empty list when the request fails
     * @param taskId
     * @param employeeIds
     */
    public loadPlannerSuggestions(taskId: string, employeeIds: string[]): Observable<MaintenancePlannerSuggestionI[]> {
        return this.backend.getRequest(`module/MaintenanceTasks/${taskId}/planner/suggestions`, {employees: employeeIds.join(',')}).pipe(
            catchError((error: HttpErrorResponse) => {
                this.showError(error);
                return of([]);
            })
        );
    }

    /**
     * tells the maintenance overviews that an action changed a task
     */
    public notifyTasksChanged(): void {
        this.tasksChanged$.next();
    }

    /**
     * emits, debounced, whenever a task, step, plan assignment or counter reading was saved or deleted or an action changed a task
     */
    public watchOverviewChanges(): Observable<void> {
        const saved$ = this.broadcast.message$.pipe(
            filter((message: {messagetype: string, messagedata?: {module?: string}}) => ['model.save', 'model.delete'].includes(message.messagetype)
                && MaintenanceService.OVERVIEW_MODULES.includes(message.messagedata?.module)),
            map(() => undefined)
        );
        return merge(saved$, this.tasksChanged$).pipe(debounceTime(300));
    }

    /**
     * emits whenever the task list of the given asset or equipment was loaded again after its first load, e.g. by its reload button
     * @param parentType
     * @param parentId
     */
    public watchTaskListReloads(parentType: string, parentId: string): Observable<void> {
        return this.broadcast.message$.pipe(
            filter((message: {messagetype: string, messagedata?: {module?: string, id?: string, relatedModule?: string}}) => message.messagetype == 'relatedmodels.loaded'
                && message.messagedata?.module == parentType && message.messagedata?.id == parentId && message.messagedata?.relatedModule == 'MaintenanceTasks'),
            skip(1),
            map(() => undefined)
        );
    }

    /**
     * opens the output modal of a task with the output templates of maintenance tasks, to preview, download or send the protocol or a work order by e-mail
     * @param injector an injector providing the model of the task
     */
    public openOutput(injector: Injector): void {
        this.backend.getRequest('module/OutputTemplates/formodule/MaintenanceTasks').pipe(
            catchError(() => of([])),
            filter((templates: MaintenanceOutputTemplateI[]) => templates.length > 0),
            switchMap((templates: MaintenanceOutputTemplateI[]) => this.modal.openModal('ObjectActionOutputBeanModal', true, injector).pipe(
                map(modalRef => ({modalRef, templates}))
            ))
        ).subscribe(({modalRef, templates}) => {
            modalRef.instance.templates = [...templates].sort((a, b) => a.name.localeCompare(b.name));
        });
    }

    /**
     * opens the preview of a file in a subtab of the given navigation tab
     * @param route the preview route, e.g. attachment/<id>/<module>/<record id>
     * @param tabId the navigation tab to open the subtab in, the main tab when empty
     */
    public openFilePreview(route: string, tabId?: string): void {
        const tabPrefix = tabId ? `/tab/${tabId}` : '';
        this.router.navigate([`${tabPrefix}/${route}`]);
    }

    /**
     * opens the edit modal of a new record with the given values preset
     * @param module
     * @param presets
     * @param injector the injector of the calling component
     */
    public newRecord(module: string, presets: Record<string, unknown>, injector: Injector): void {
        const record: model = Injector.create({providers: [{provide: model}], parent: injector}).get(model);
        record.module = module;
        record.addModel('', null, presets, true).subscribe();
    }

    /**
     * a model of a maintenance task in a new child injector of the given one, for opening a modal on a task that is not the current record
     * @param task the id, name and number of the task
     * @param injector the injector of the calling component
     */
    public createTaskInjector(task: {id: string, name: string, task_number: string}, injector: Injector): Injector {
        const taskInjector = Injector.create({providers: [{provide: model}], parent: injector});
        const taskModel = taskInjector.get(model);
        taskModel.module = 'MaintenanceTasks';
        taskModel.id = task.id;
        taskModel.setData({...task}, true, true);
        return taskInjector;
    }

    /**
     * the badge class of a maintenance state or a task result: green when fine, orange when due or with findings, red when overdue, out of service or failed
     * @param value
     */
    public getStateClass(value: string | null): string {
        switch (value) {
            case 'ok':
            case 'passed':
                return 'slds-theme_success';
            case 'due':
            case 'passed_with_findings':
                return 'slds-theme_warning';
            case 'overdue':
            case 'out_of_service':
            case 'failed':
                return 'slds-theme_error';
            default:
                return 'slds-badge_lightest';
        }
    }

    /**
     * whether a flag of the backend is set, whatever form it comes in
     * @param flag
     */
    public isTrue(flag: unknown): boolean {
        return flag === true || flag === 1 || flag === '1';
    }

    /**
     * opens the modal asking for the reason and the date of an action and answers what was entered
     * @param action
     * @param injector
     */
    private openActionModal(action: MaintenanceTaskActionI, injector: Injector): Observable<MaintenanceTaskActionInputI> {
        return this.modal.openStaticModal(MaintenanceTaskActionModal, true, injector).pipe(
            switchMap(modalRef => {
                modalRef.setInput('actionLabel', action.label);
                modalRef.setInput('needsDate', action.needsDate);
                return outputToObservable(modalRef.instance.response);
            }),
            take(1)
        );
    }

    /**
     * shows a refused action with its label, listing the completion rules not met when there are any
     * @param error
     */
    private showError(error: HttpErrorResponse): void {
        const details: {lbl?: string, message?: string, details?: {violations?: string[]}} = error?.error?.error ?? {};
        const violations = (details.details?.violations ?? []).map(violation => this.language.getLabel(violation)).join(' ');
        this.toast.sendToast(details.lbl ? this.language.getLabel(details.lbl) : this.language.getLabel('LBL_ERROR'), 'error', violations || details.message);
    }
}
