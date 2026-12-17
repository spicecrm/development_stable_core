/**
 * @module ModuleMaintenance
 */
import {Component, ComponentRef, computed, DestroyRef, inject, input, OnInit, output, signal, viewChild, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {Subject} from 'rxjs';
import {startWith, switchMap, tap} from 'rxjs/operators';
import {language} from '../../../services/language.service';
import {MaintenanceService} from '../services/maintenance.service';
import {SystemInputSignature} from '../../../systemcomponents/components/systeminputsignature';
import {MaintenanceCompletionCheckI, MaintenanceResultOptionI, MaintenanceTaskCompletionInputI} from '../interfaces/maintenance.interfaces';

/**
 * modal completing a maintenance task: shows the completion rules not met, asks for the result, a closing remark and, when the task requires a sign-off, the signature
 */
@Component({
    selector: 'maintenance-task-completion-modal',
    templateUrl: '../templates/maintenancetaskcompletionmodal.html',
    standalone: false
})
export class MaintenanceTaskCompletionModal implements OnInit {
    /**
     * the results from best to worst; the proposed result can only be overridden by a worse one
     */
    private static readonly RESULTS: string[] = ['passed', 'passed_with_findings', 'failed'];

    /**
     * the id of the task to complete
     */
    public taskId = input.required<string>();

    /**
     * whether the signature is asked for
     */
    public requiresSignature = input<boolean>(false);

    /**
     * emits the result, the closing remark and the signature when confirmed, nothing when closed
     */
    public response = output<MaintenanceTaskCompletionInputI>();

    /**
     * the reference the modal service sets, so the modal can close itself
     */
    public self: ComponentRef<this>;

    /**
     * the completion check for the chosen result, undefined while it loads
     */
    public check: WritableSignal<MaintenanceCompletionCheckI> = signal<MaintenanceCompletionCheckI>(undefined);

    /**
     * whether a completion check is running
     */
    public isChecking: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the result the user chose, empty for the proposed one
     */
    public chosenResult: WritableSignal<string> = signal<string>('');

    /**
     * the closing remark entered
     */
    public closingRemark: WritableSignal<string> = signal<string>('');

    /**
     * the signature drawn, as png data url
     */
    public signature: WritableSignal<string> = signal<string>('');

    /**
     * the result applied on completion: the chosen one, else the proposed one
     */
    public result = computed(() => this.chosenResult() || this.check()?.proposedResult || 'passed');

    /**
     * the results offered with their translated label, the ones better than the proposed result disabled
     */
    public resultOptions = computed<MaintenanceResultOptionI[]>(() => {
        const proposedIndex = MaintenanceTaskCompletionModal.RESULTS.indexOf(this.check()?.proposedResult ?? 'passed');
        return MaintenanceTaskCompletionModal.RESULTS.map((value, index) => ({value, label: this.language.getLabel(`LBL_${value.toUpperCase()}`), isDisabled: index < proposedIndex}));
    });

    /**
     * the completion rules not met, without the missing sign-off, which is given in this modal
     */
    public violations = computed(() => (this.check()?.violations ?? []).filter(violation => violation !== 'MSG_MAINTENANCE_SIGNOFF_MISSING'));

    /**
     * whether the task can be completed: every rule met and the signature drawn where asked for
     */
    public canConfirm = computed(() => !this.isChecking() && !!this.check() && this.violations().length === 0 && (!this.requiresSignature() || !!this.signature()));

    /**
     * the signature pad, so the modal can wipe it
     */
    private pad = viewChild(SystemInputSignature);

    /**
     * translates the result options
     */
    private language = inject(language);

    /**
     * reads the completion check
     */
    private maintenance = inject(MaintenanceService);

    /**
     * ends the check requests when the modal closes
     */
    private destroyRef = inject(DestroyRef);

    /**
     * requests a new completion check, the latest one wins
     */
    private checkRequests$ = new Subject<void>();

    /**
     * starts the completion checks with the proposed result
     */
    public ngOnInit(): void {
        this.checkRequests$.pipe(
            startWith(undefined),
            tap(() => this.isChecking.set(true)),
            switchMap(() => this.maintenance.getCompletionCheck(this.taskId(), this.chosenResult())),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(check => {
            this.check.set(check);
            this.isChecking.set(false);
        });
    }

    /**
     * chooses the result applied on completion and checks the rules for it again
     * @param result
     */
    public chooseResult(result: string): void {
        this.chosenResult.set(result === this.check()?.proposedResult ? '' : result);
        this.checkRequests$.next();
    }

    /**
     * wipes the signature pad
     */
    public clearSignature(): void {
        this.pad()?.clear();
        this.signature.set('');
    }

    /**
     * emits the result, the closing remark and the signature and closes
     */
    public confirm(): void {
        if (!this.canConfirm()) return;
        this.response.emit({result: this.result(), closing_remark: this.closingRemark().trim(), signature: this.requiresSignature() ? this.signature() : ''});
        this.self.destroy();
    }

    /**
     * closes without completing the task
     */
    public cancel(): void {
        this.self.destroy();
    }
}
