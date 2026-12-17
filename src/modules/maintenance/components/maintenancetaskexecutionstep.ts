/**
 * @module ModuleMaintenance
 */
import {Component, computed, DestroyRef, inject, input, OnInit, output, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {HttpErrorResponse} from '@angular/common/http';
import {EMPTY, Observable, Subject, timer} from 'rxjs';
import {catchError, concatMap, debounce, tap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {toast} from '../../../services/toast.service';
import {view} from '../../../services/view.service';
import {MaintenanceReferenceFilesI, MaintenanceTaskStepRecordI} from '../interfaces/maintenance.interfaces';

/**
 * one step of a maintenance task being executed, with the result control of its type, a comment and photos, saving every change on its own
 */
@Component({
    selector: 'maintenance-task-execution-step',
    templateUrl: '../templates/maintenancetaskexecutionstep.html',
    providers: [model, view],
    standalone: false
})
export class MaintenanceTaskExecutionStep implements OnInit {
    public step = input.required<MaintenanceTaskStepRecordI>();

    /**
     * whether the results can no longer be changed because the task is not in progress
     */
    public isLocked = input<boolean>(false);

    /**
     * the name of the plan the step comes from, shown on steps of a task that covers several plans; empty to show none
     */
    public planName = input<string>('');

    /**
     * the documents and attached files of the plan step, undefined when it has none
     */
    public files = input<MaintenanceReferenceFilesI>();

    /**
     * emits the step with its saved result after every save
     */
    public changed$ = output<MaintenanceTaskStepRecordI>();

    /**
     * the result of a check or confirmation: ok, not_ok or na
     */
    public resultCheck: WritableSignal<string> = signal<string>('');

    /**
     * the value of a measurement or counter reading
     */
    public resultValue: WritableSignal<number | string | null> = signal<number | string | null>(null);

    /**
     * the result of a text step
     */
    public resultText: WritableSignal<string> = signal<string>('');

    /**
     * the comment of the performer
     */
    public comment: WritableSignal<string> = signal<string>('');

    /**
     * whether the saved result is a finding
     */
    public isFinding: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the placeholder of the comment input, translated once
     */
    public commentPlaceholder: string = '';

    /**
     * whether a measurement value lies outside the range of the step, evaluated while typing
     */
    public isOutOfRange = computed(() => {
        const step = this.step();
        const value = this.resultValue();
        if (step.step_type !== 'measurement' || value === null || value === '') return false;
        const number = Number(value);
        return (this.hasLimit(step.min_value) && number < Number(step.min_value)) || (this.hasLimit(step.max_value) && number > Number(step.max_value));
    });

    /**
     * the range of a measurement for display, empty without limits
     */
    public range = computed(() => {
        const step = this.step();
        if (!this.hasLimit(step.min_value) && !this.hasLimit(step.max_value)) return '';
        return `${this.hasLimit(step.min_value) ? step.min_value : '…'} – ${this.hasLimit(step.max_value) ? step.max_value : '…'}`;
    });

    /**
     * the config of the slim attachments bar of the step, as in the e-mails, while the step can be answered
     */
    public readonly openAttachmentsConfig = {compact: true, embedded: true};

    /**
     * the config of the slim attachments bar while the task is locked: without upload and hidden when empty
     */
    public readonly lockedAttachmentsConfig = {compact: true, embedded: true, disableupload: true, hideWhenEmpty: true};

    /**
     * whether the step may be marked as not applicable
     */
    public allowsNotApplicable = computed(() => this.isTrue(this.step().allow_not_applicable));

    /**
     * the step as a record, so the attachments of the step are read and written for it
     */
    public model = inject(model);

    /**
     * saves the step
     */
    private backend = inject(backend);

    /**
     * translates the message of a refused save
     */
    private language = inject(language);

    /**
     * shows a refused save
     */
    private toast = inject(toast);

    /**
     * ends the save queue when the step is destroyed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the changes not saved yet
     */
    private pendingChanges: Partial<MaintenanceTaskStepRecordI> = {};

    /**
     * the save requests with the delay to wait for further typing, saved one after the other
     */
    private saveRequests$ = new Subject<number>();

    /**
     * takes the result of the step over, sets up the step record and starts the save queue
     */
    /**
     * the reference files of the plan step as a list for the file badges, empty when it has none
     */
    public fileSets = computed<MaintenanceReferenceFilesI[]>(() => this.files() ? [this.files()] : []);

    public ngOnInit(): void {
        const step = this.step();
        this.resultCheck.set(step.result_check ?? '');
        this.resultValue.set(step.result_value ?? null);
        this.resultText.set(step.result_text ?? '');
        this.comment.set(step.comment ?? '');
        this.isFinding.set(this.isTrue(step.is_finding));
        this.commentPlaceholder = this.language.getLabel('LBL_COMMENT');

        this.model.module = 'MaintenanceTaskSteps';
        this.model.id = step.id;
        this.model.setData({...step}, true, true);

        this.saveRequests$.pipe(
            debounce(delay => timer(delay)),
            concatMap(() => this.persist()),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe();
    }

    /**
     * sets the result of a check or confirmation and saves it at once; choosing the current result again clears it
     * @param result ok, not_ok or na
     */
    public setCheck(result: string): void {
        if (this.isLocked()) return;
        const value = this.resultCheck() === result ? '' : result;
        this.resultCheck.set(value);
        this.queue({result_check: value}, 0);
    }

    /**
     * sets the value of a measurement or counter reading and saves it once typing stops
     * @param value
     */
    public setValue(value: number | string | null): void {
        this.resultValue.set(value);
        this.queue({result_value: value === '' ? null : value}, 800);
    }

    /**
     * sets the result of a text step and saves it once typing stops
     * @param value
     */
    public setText(value: string): void {
        this.resultText.set(value);
        this.queue({result_text: value}, 800);
    }

    /**
     * sets the comment and saves it once typing stops
     * @param value
     */
    public setComment(value: string): void {
        this.comment.set(value);
        this.queue({comment: value}, 800);
    }

    /**
     * collects a change and requests a save after the given delay
     * @param changes
     * @param delay milliseconds to wait for further changes
     */
    private queue(changes: Partial<MaintenanceTaskStepRecordI>, delay: number): void {
        this.pendingChanges = {...this.pendingChanges, ...changes};
        this.saveRequests$.next(delay);
    }

    /**
     * saves the collected changes and emits the step with its saved result; a refused save is shown as a toast
     */
    private persist(): Observable<MaintenanceTaskStepRecordI> {
        const changes = this.pendingChanges;
        this.pendingChanges = {};
        if (Object.keys(changes).length === 0) return EMPTY;

        return (this.backend.save('MaintenanceTaskSteps', this.step().id, changes) as unknown as Observable<MaintenanceTaskStepRecordI>).pipe(
            tap(saved => {
                this.isFinding.set(this.isTrue(saved.is_finding));
                this.changed$.emit({
                    ...this.step(), result_check: this.resultCheck(), result_value: this.resultValue(), result_text: this.resultText(),
                    comment: this.comment(), is_finding: this.isFinding()
                });
            }),
            catchError((error: HttpErrorResponse) => {
                const label: string | undefined = error?.error?.error?.lbl;
                this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error', label ? this.language.getLabel(label) : error?.error?.error?.message);
                return EMPTY;
            })
        );
    }

    /**
     * whether a range limit is set
     * @param limit
     */
    private hasLimit(limit: number | string | null): boolean {
        return limit !== null && limit !== undefined && limit !== '';
    }

    /**
     * whether a flag of the backend is set, whatever form it comes in
     * @param flag
     */
    private isTrue(flag: boolean | number | string): boolean {
        return flag === true || flag === 1 || flag === '1';
    }

}
