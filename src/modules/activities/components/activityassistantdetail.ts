/**
 * @module ModuleActivities
 */
import {Component, computed, DestroyRef, effect, inject, input, signal, untracked} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {metadata} from '../../../services/metadata.service';
import {ActivityAssistantService} from '../services/activities.service';
import {ActivityAssistantDetailConfigI, ActivityAssistantItemI} from '../interfaces/activities.interfaces';
import {ObjectRecordPanelConfigI} from '../../../objectcomponents/interfaces/objectcomponents.interfaces';

/**
 * detail panel of the Activity Assistant: loads the record selected in the list and shows it in the component configured for its module, else in a record panel
 */
@Component({
    selector: 'activity-assistant-detail',
    templateUrl: '../templates/activityassistantdetail.html',
    providers: [model, view],
    standalone: false
})
export class ActivityAssistantDetail {

    /**
     * the item shown in the panel
     */
    public item = input.required<ActivityAssistantItemI>();

    /**
     * the model of the record
     */
    public model = inject(model);
    /**
     * the view of the panel, editable inline
     */
    private view = inject(view);
    /**
     * the metadata service
     */
    private metadata = inject(metadata);
    /**
     * the state of the assistant
     */
    private assistant = inject(ActivityAssistantService);
    /**
     * the destroy reference ending the subscriptions
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the component config of the module for the panel
     */
    public config = computed<ActivityAssistantDetailConfigI>(() => this.metadata.getComponentConfig('ActivityAssistantDetail', this.item().module) ?? {});

    /**
     * the header fieldset, the actionset and the componentset of the record panel; without any actionset of the module, the actionset of the rows of the assistant
     */
    public panelConfig = computed<ObjectRecordPanelConfigI>(() => {
        const module = this.item().module;
        const config = this.config();
        const hasActionset = !!(config.actionset || this.metadata.getComponentConfig('ObjectPageHeader', module)?.actionset);
        return hasActionset ? {...config} : {...config, actionset: this.assistant.getItemActionset(module)};
    });

    /**
     * true while the record of the item loads
     */
    public isLoading = signal<boolean>(true);

    /**
     * loads the selected item into the model
     */
    constructor() {
        this.view.isEditable = true;
        this.view.displayLabels = true;

        effect(() => {
            const item = this.item();
            untracked(() => this.loadItem(item));
        });
    }

    /**
     * sets the record of the item on the model, ending an edit of the previous record, and loads all its fields
     * @param item
     */
    private loadItem(item: ActivityAssistantItemI): void {
        if (this.model.isEditing) this.model.cancelEdit();
        this.view.setViewMode();
        this.model.module = item.module;
        this.model.id = item.id;
        this.model.setData(item.data);
        this.isLoading.set(true);
        this.model.getData(false, '', false).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
            next: () => this.isLoading.set(false),
            error: () => this.isLoading.set(false)
        });
    }

    /**
     * closes the panel
     */
    public close(): void {
        if (this.model.isEditing) this.model.cancelEdit();
        this.assistant.selectedItem.set(null);
    }
}
