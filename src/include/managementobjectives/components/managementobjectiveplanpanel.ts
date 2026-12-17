/**
 * @module ModuleManagementObjectives
 */
import {Component, computed, DestroyRef, inject, OnInit, signal} from '@angular/core';
import {ManagementObjectivePlanStatusT} from '../interfaces/managementobjectives.interfaces';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {model} from '../../../services/model.service';

/**
 * the objectives of the plan in its record view: edited while the plan is a draft, shown read only afterwards, with a toggle to the results of the review once it started
 */
@Component({
    selector: 'management-objective-plan-panel',
    templateUrl: '../templates/managementobjectiveplanpanel.html',
    standalone: false
})
export class ManagementObjectivePlanPanel implements OnInit {

    /**
     * the id of the plan
     */
    public planId = signal<string>(undefined);

    /**
     * the status of the plan
     */
    public planStatus = signal<ManagementObjectivePlanStatusT>(undefined);

    /**
     * true once the objectives are agreed, so the results can be shown
     */
    public hasResults = computed(() => ['agreed', 'reviewed'].includes(this.planStatus()));

    /**
     * true while the results are shown instead of the objectives; preset to the results once the plan is reviewed
     */
    public isResultsShown = signal<boolean>(false);

    /**
     * the plan record
     */
    private model = inject(model);

    /**
     * ends the subscription with the panel
     */
    private destroyRef = inject(DestroyRef);

    /**
     * follows the id of the plan record, and its status once it is loaded or saved
     */
    public ngOnInit(): void {
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            if (this.model.id == this.planId() && this.planStatus()) return;
            this.planId.set(this.model.id);
            this.takeStatus();
        });
        this.model.saved$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.takeStatus());
    }

    /**
     * takes over the saved status of the plan record, and shows the results once it is reviewed
     */
    private takeStatus(): void {
        const status = this.model.getField('plan_status');
        if (status == this.planStatus()) return;
        this.isResultsShown.set(status == 'reviewed');
        this.planStatus.set(status);
    }

    /**
     * loads the plan record again after the objectives were saved
     */
    public reloadRecord(): void {
        this.model.getData(false);
    }
}
