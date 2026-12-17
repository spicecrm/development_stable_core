/**
 * @module ModuleActivities
 */
import {ChangeDetectorRef, Component, computed, DestroyRef, effect, inject, OnInit, signal, untracked} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {filter} from 'rxjs/operators';
import {language} from '../../../services/language.service';
import {navigationtab} from '../../../services/navigationtab.service';
import {broadcast} from '../../../services/broadcast.service';
import {modellist} from '../../../services/modellist.service';
import {model} from '../../../services/model.service';
import {ActivityAssistantModellist, ActivityAssistantService} from '../services/activities.service';
import {ActivityAssistantDueT, ActivityAssistantGroupI, ActivityAssistantItemI} from '../interfaces/activities.interfaces';

declare var moment: any;

/**
 * Activity Assistant page: aggregates panel, weekly load and the open activities of the user grouped by due date, with a detail panel for the selected activity
 */
@Component({
    selector: 'activity-assistant',
    templateUrl: '../templates/activityassistant.html',
    providers: [ActivityAssistantService, {provide: modellist, useClass: ActivityAssistantModellist}, model],
    standalone: false
})
export class ActivityAssistant implements OnInit {

    /**
     * the state of the assistant
     */
    public assistant = inject(ActivityAssistantService);
    /**
     * the list state of the aggregates panel, loads the items of the assistant
     */
    private modellist = inject(modellist);
    /**
     * the model the aggregates panel names its aggregates against, set to the activities
     */
    private model = inject(model);
    /**
     * the language service
     */
    private language = inject(language);
    /**
     * the tab the assistant is shown in
     */
    private navigationtab = inject(navigationtab, {optional: true});
    /**
     * the broadcast service, announces saved and deleted records
     */
    private broadcast = inject(broadcast);
    /**
     * the destroy reference ending the subscriptions
     */
    private destroyRef = inject(DestroyRef);
    /**
     * the change detector of the page, marks the aggregates panel for check when its values are relabeled
     */
    private changeDetectorRef = inject(ChangeDetectorRef);

    /**
     * the current day in the meta line of the header
     */
    public today: string = moment().format('dddd, LL');

    /**
     * the placeholder rows shown until the items are loaded
     */
    public readonly stencilRows: number[] = [1, 2, 3, 4, 5];
    /**
     * the tab of the list: the items with a due date or those without
     */
    public activeTab = signal<'dated' | 'undated'>('dated');

    /**
     * shows the aggregates below the header on small screens, where they are hidden by default; large screens always show them beside the list
     */
    public showAggregates = signal<boolean>(false);

    /**
     * the groups of the items with a due date
     */
    public datedGroups = computed<ActivityAssistantGroupI[]>(() => this.assistant.groups().filter(group => group.due != 'none'));

    /**
     * the items without a due date
     */
    public undatedItems = computed<ActivityAssistantItemI[]>(() => this.assistant.groups().find(group => group.due == 'none')?.items ?? []);

    /**
     * the number of items with a due date
     */
    public datedCount = computed<number>(() => this.datedGroups().reduce((count, group) => count + group.items.length, 0));

    /**
     * the groups of the list the user collapsed
     */
    public collapsedGroups = signal<Set<ActivityAssistantDueT>>(new Set());

    /**
     * keeps the tab title and the values of the aggregates panel in the language of the user
     */
    constructor() {
        effect(() => {
            this.language.loadedLanguage();
            untracked(() => {
                this.navigationtab?.setTabInfo({displayname: this.language.getLabel('LBL_ASSISTANT'), displaymodule: 'Home'});
                this.changeDetectorRef.markForCheck();
            });
        });
    }

    /**
     * loads the items and reloads when a listed record is saved or deleted elsewhere
     */
    public ngOnInit(): void {
        this.model.module = this.modellist.module;
        this.modellist.getListData().subscribe();

        this.broadcast.message$.pipe(
            filter(message => ['model.save', 'model.delete'].includes(message.messagetype)),
            filter(message => this.assistant.items().some(item => item.id == message.messagedata?.id && item.module == message.messagedata?.module)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.refresh());
    }

    /**
     * reloads the list, the aggregates and the weekly load
     */
    public refresh(): void {
        this.assistant.changeCount.update(count => count + 1);
        this.modellist.reLoadList();
    }

    /**
     * collapses or expands a group of the list
     * @param due
     */
    public toggleGroup(due: ActivityAssistantDueT): void {
        this.collapsedGroups.update(groups => {
            const updated = new Set(groups);
            if (!updated.delete(due)) updated.add(due);
            return updated;
        });
    }
}
