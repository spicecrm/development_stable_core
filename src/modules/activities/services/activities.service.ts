/**
 * @module ModuleActivities
 */
import {computed, inject, Injectable, signal} from '@angular/core';
import {Observable, Subject} from 'rxjs';
import {backend} from '../../../services/backend.service';
import {broadcast} from '../../../services/broadcast.service';
import {metadata} from '../../../services/metadata.service';
import {language} from '../../../services/language.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {session} from '../../../services/session.service';
import {configurationService} from '../../../services/configuration.service';
import {toast} from '../../../services/toast.service';
import {modellist} from '../../../services/modellist.service';
import {
    ActivityAssistantAggregateI,
    ActivityAssistantDueT,
    ActivityAssistantFacetT,
    ActivityAssistantGroupI,
    ActivityAssistantItemI,
    ActivityAssistantResponseI,
    ActivityAssistantRoleT,
    ActivityAssistantSelectionI
} from '../interfaces/activities.interfaces';

/**
 * state of the Activity Assistant page: the items matching the selection of the aggregates panel and the selected item
 */
@Injectable()
export class ActivityAssistantService {

    /**
     * the due buckets in the order the list shows them, with their labels
     */
    public readonly dueGroups: {due: ActivityAssistantDueT, label: string}[] = [
        {due: 'overdue', label: 'LBL_DUE_OVERDUE'},
        {due: 'today', label: 'LBL_DUE_TODAY'},
        {due: 'tomorrow', label: 'LBL_DUE_TOMORROW'},
        {due: 'later', label: 'LBL_DUE_LATER'},
        {due: 'none', label: 'LBL_NO_DUE_DATE'}
    ];
    /**
     * the items matching the selection
     */
    public items = signal<ActivityAssistantItemI[]>([]);
    /**
     * the number of items matching the selection
     */
    public total = signal<number>(0);
    /**
     * the item shown in the detail panel
     */
    public selectedItem = signal<ActivityAssistantItemI | null>(null);
    /**
     * true while the items are loaded
     */
    public isLoading = signal<boolean>(false);
    /**
     * true once the items were loaded the first time, until then stencils are shown
     */
    public hasLoaded = signal<boolean>(false);
    /**
     * increased whenever activities changed, so the weekly load reloads
     */
    public changeCount = signal<number>(0);
    /**
     * the backend service
     */
    private backend = inject(backend);
    /**
     * the metadata service, holds the actionsets configured for the modules
     */
    private metadata = inject(metadata);

    /**
     * the items grouped by due bucket, empty groups left out
     */
    public groups = computed<ActivityAssistantGroupI[]>(() => this.dueGroups
        .map(group => ({...group, items: this.items().filter(item => item.due == group.due)}))
        .filter(group => group.items.length > 0)
    );

    /**
     * requests the items and aggregates of a selection; the request can be cancelled with the given reference
     * @param selection
     * @param requestId
     */
    public fetch(selection: ActivityAssistantSelectionI, requestId: string): Observable<ActivityAssistantResponseI> {
        const params: Record<string, string> = {};
        for (const [facet, values] of Object.entries(selection)) {
            if (values.length > 0) params[facet] = values.join(',');
        }
        this.isLoading.set(true);
        return this.backend.getRequest('module/Activities/assistant/items', params, requestId);
    }

    /**
     * applies the items of a response, null when the request failed
     * @param response
     */
    public applyResponse(response: ActivityAssistantResponseI | null): void {
        if (response) {
            this.items.set(response.items);
            this.total.set(response.total);
            this.syncSelectedItem(response.items);
        }
        this.isLoading.set(false);
        this.hasLoaded.set(true);
    }

    /**
     * the actionset of an item of a module: the one configured for the row of the assistant, else the one of the former assistant tile, else the one of the record view header of the module
     * @param module
     */
    public getItemActionset(module: string): string {
        return this.metadata.getComponentConfig('ActivityAssistantItem', module)?.actionset
            || this.metadata.getComponentConfig('HomeAssistantTile', module)?.actionset
            || this.metadata.getComponentConfig('ObjectPageHeader', module)?.actionset
            || '';
    }

    /**
     * keeps the selected item in the detail panel up to date, or closes the panel when the item left the list
     * @param items
     */
    private syncSelectedItem(items: ActivityAssistantItemI[]): void {
        const selected = this.selectedItem();
        if (!selected) return;
        this.selectedItem.set(items.find(item => item.id == selected.id && item.module == selected.module) ?? null);
    }
}

/**
 * the list state of the Activity Assistant for the aggregates panel: the aggregates are the facets of the activity object, the list loads through the assistant
 */
@Injectable()
export class ActivityAssistantModellist extends modellist {
    /**
     * the facets shown as aggregates in their order, with their labels and types, module values shown with their icon
     */
    private readonly facets: {facet: ActivityAssistantFacetT, label: string, type: string}[] = [
        {facet: 'roles', label: 'LBL_MY_ROLE', type: 'activity'},
        {facet: 'modules', label: 'LBL_OPEN_BY_TYPE', type: 'module'},
        {facet: 'due', label: 'LBL_BY_DUE_DATE', type: 'activity'},
        {facet: 'parents', label: 'LBL_BY_RELATED_RECORD', type: 'module'}
    ];
    /**
     * the labels of the roles of the user
     */
    private readonly roleLabels: Record<ActivityAssistantRoleT, string> = {owner: 'LBL_OWNER', participant: 'LBL_PARTICIPANT'};
    /**
     * the labels of the due buckets
     */
    private readonly dueLabels: Record<ActivityAssistantDueT, string> = {
        overdue: 'LBL_DUE_OVERDUE', today: 'LBL_DUE_TODAY', tomorrow: 'LBL_DUE_TOMORROW', later: 'LBL_DUE_LATER', none: 'LBL_NO_DUE_DATE'
    };
    /**
     * the state of the assistant the loaded items go to
     */
    private assistant = inject(ActivityAssistantService);

    /**
     * sets up the list for the activities with their aggregates, relabeling their values when the user switches the language
     */
    constructor() {
        super(inject(broadcast), inject(backend), inject(metadata), inject(language), inject(userpreferences), inject(session), inject(configurationService), inject(toast));
        this.module = 'Activities';
        this.loadModuleAggregates();
        this.serviceSubscriptions.add(this.language.currentlanguage$.subscribe(() => {
            if (this.searchAggregates) this.searchAggregates = this.labelAggregates(this.searchAggregates);
        }));
    }

    /**
     * the aggregates of the panel, one per facet of the activity object, with the display settings the user saved for them
     */
    public loadModuleAggregates(): void {
        this.moduleAggregates = this.facets.map(({facet, label, type}) => this.applyAggregatePreferences({
            indexfieldname: facet,
            fieldname: facet,
            label,
            type,
            fielddetails: {module: this.module, field: facet}
        }));
        this.moduleAggregates.forEach(aggregate => this.moduleAggregatesByFieldname[aggregate.fieldname] = aggregate);
    }

    /**
     * loads the items and aggregates of the assistant for the selected aggregates
     * @param quiet
     */
    public getListData(quiet: boolean = false): Observable<boolean> {
        const result = new Subject<boolean>();
        const requestId = this.httpRequestsRefID + '_get_list_data';
        this.isLoading = true;

        this.assistant.fetch(this.getSelection(), requestId).subscribe({
            next: response => {
                this.searchAggregates = this.labelAggregates(response.aggregations);
                this.isLoading = false;
                this.assistant.applyResponse(response);
                result.next(true);
                result.complete();
                this.listDataChanged$.next(true);
            },
            error: error => {
                this.isLoading = false;
                this.assistant.applyResponse(null);
                result.error(error);
            }
        });

        return result.asObservable();
    }

    /**
     * the selection of the assistant from the selected aggregates, the values of a facet decoded from the panel
     */
    private getSelection(): ActivityAssistantSelectionI {
        const selection: ActivityAssistantSelectionI = {modules: [], due: [], parents: [], roles: []};
        for (const selected of this.selectedAggregates) {
            const [facet, aggdata] = selected.split('::');
            const key = JSON.parse(atob(aggdata)).key;
            if (facet in selection) (selection[facet as ActivityAssistantFacetT] as string[]).push(key);
        }
        return selection;
    }

    /**
     * sets the display names of the values of the aggregates in the language of the user
     * @param aggregations
     */
    private labelAggregates(aggregations: Record<ActivityAssistantFacetT, ActivityAssistantAggregateI>): Record<ActivityAssistantFacetT, ActivityAssistantAggregateI> {
        for (const [facet, aggregate] of Object.entries(aggregations) as [ActivityAssistantFacetT, ActivityAssistantAggregateI][]) {
            for (const bucket of aggregate.buckets) bucket.displayName = this.getDisplayName(facet, bucket.key);
        }
        return aggregations;
    }

    /**
     * the display name of a value of a facet
     * @param facet
     * @param key
     */
    private getDisplayName(facet: ActivityAssistantFacetT, key: string): string {
        switch (facet) {
            case 'roles':
                return this.language.getLabel(this.roleLabels[key as ActivityAssistantRoleT]);
            case 'due':
                return this.language.getLabel(this.dueLabels[key as ActivityAssistantDueT]);
            case 'parents':
                return key == 'none' ? this.language.getLabel('LBL_NO_RELATED_RECORD') : this.language.getModuleName(key);
            default:
                return this.language.getModuleName(key);
        }
    }
}
