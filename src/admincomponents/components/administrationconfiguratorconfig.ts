/**
 * @module AdminComponentsModule
 */
import {Component, computed, DestroyRef, inject, OnInit, Signal, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {forkJoin} from 'rxjs';
import {backend} from '../../services/backend.service';
import {helper} from '../../services/helper.service';
import {language} from '../../services/language.service';
import {
    AdministrationConfiguratorColumnI,
    AdministrationConfiguratorConfigI,
    AdministrationConfiguratorEditRuleI,
    AdministrationConfiguratorFieldI,
    AdministrationConfiguratorReloadTaskRowI
} from '../interfaces/admincomponents.interfaces';

/**
 * config component of the administration configurator: edits the dictionary, the fields with the columns of the dictionary, the reload tasks and the edit rules of its component config in place
 */
@Component({
    selector: 'administration-configurator-config',
    templateUrl: '../templates/administrationconfiguratorconfig.html',
    standalone: false
})
export class AdministrationConfiguratorConfig implements OnInit {

    /**
     * the module the configured component belongs to, set by the workbench config
     */
    public module: string;

    /**
     * the table the configurator edits
     */
    public dictionary: WritableSignal<string> = signal<string>('');

    /**
     * the fields of the configurator
     */
    public fields: WritableSignal<AdministrationConfiguratorFieldI[]> = signal<AdministrationConfiguratorFieldI[]>([]);

    /**
     * the edit rules of the configurator
     */
    public editRules: WritableSignal<AdministrationConfiguratorEditRuleI[]> = signal<AdministrationConfiguratorEditRuleI[]>([]);

    /**
     * the load tasks reloaded after a save
     */
    public reloadTasks: WritableSignal<string[]> = signal<string[]>([]);

    /**
     * the names of the load task items, global and custom, sorted
     */
    public taskItemNames: WritableSignal<string[]> = signal<string[]>([]);

    /**
     * the reload tasks with the names each one may select: its own and the ones no other row uses; a name that is no load task item is kept and flagged
     */
    public reloadTaskRows: Signal<AdministrationConfiguratorReloadTaskRowI[]> = computed(() => {
        const tasks = this.reloadTasks();
        const names = this.taskItemNames();
        return tasks.map((task, index) => ({
            task,
            isUnknown: !!task && names.length > 0 && !names.includes(task),
            options: [...(task && !names.includes(task) ? [task] : []), ...names.filter(name => name == task || !tasks.some((other, otherIndex) => otherIndex != index && other == name))]
        }));
    });

    /**
     * the columns of the dictionary's table
     */
    public columns: WritableSignal<AdministrationConfiguratorColumnI[]> = signal<AdministrationConfiguratorColumnI[]>([]);

    /**
     * whether the columns are being loaded
     */
    public columnsLoading: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the config object edited in place, shared with the workbench config
     */
    private config: AdministrationConfiguratorConfigI = {};

    /**
     * loads the columns of the dictionary
     */
    private backend = inject(backend);

    /**
     * asks before a dictionary change clears the fields
     */
    private helper = inject(helper);

    /**
     * translates the confirm message
     */
    private language = inject(language);

    /**
     * ends the column requests when the component is destroyed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the names of the load task items
     */
    public ngOnInit(): void {
        this.loadTaskItemNames();
    }

    /**
     * takes over the config object to edit, set by the workbench config, and loads the columns of its dictionary
     * @param values
     */
    public set configValues(values: AdministrationConfiguratorConfigI) {
        this.config = values ?? {};
        this.dictionary.set(this.config.dictionary ?? '');
        this.fields.set(Array.isArray(this.config.fields) ? this.config.fields : []);
        this.editRules.set(Array.isArray(this.config.editrules) ? this.config.editrules : []);
        this.reloadTasks.set(Array.isArray(this.config.reloadTaskItems) ? this.config.reloadTaskItems : []);
        this.loadColumns();
    }

    /**
     * the config object being edited
     */
    public get configValues(): AdministrationConfiguratorConfigI {
        return this.config;
    }

    /**
     * changes the dictionary, which clears the fields and the edit rules; asks first while there are any and keeps everything when cancelled
     * @param dictionary
     */
    public changeDictionary(dictionary: string): void {
        const previous = this.dictionary();
        if (dictionary == previous) return;

        this.dictionary.set(dictionary);
        if (this.fields().length == 0 && this.editRules().length == 0) {
            this.applyDictionary(dictionary);
            return;
        }

        this.helper.confirm(this.language.getLabel('MSG_CHANGE_DICTIONARY_CLEARS_FIELDS'), this.language.getLabel('MSG_CHANGE_DICTIONARY_CLEARS_FIELDS', 'long'))
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe(answer => answer ? this.applyDictionary(dictionary) : this.dictionary.set(previous));
    }

    /**
     * sets the fields
     * @param fields
     */
    public setFields(fields: AdministrationConfiguratorFieldI[]): void {
        this.fields.set(fields);
        this.config.fields = fields;
    }

    /**
     * sets the edit rules, an empty list is not stored
     * @param editRules
     */
    public setEditRules(editRules: AdministrationConfiguratorEditRuleI[]): void {
        this.editRules.set(editRules);
        this.storeList('editrules', editRules);
    }

    /**
     * sets the name of a reload task
     * @param index
     * @param task
     */
    public setReloadTask(index: number, task: string): void {
        this.setReloadTasks(this.reloadTasks().map((item, itemIndex) => itemIndex == index ? task : item));
    }

    /**
     * adds an empty reload task
     */
    public addReloadTask(): void {
        this.setReloadTasks([...this.reloadTasks(), '']);
    }

    /**
     * removes a reload task
     * @param index
     */
    public removeReloadTask(index: number): void {
        this.setReloadTasks(this.reloadTasks().filter((item, itemIndex) => itemIndex != index));
    }

    /**
     * sets the reload tasks, an empty list is not stored
     * @param tasks
     */
    private setReloadTasks(tasks: string[]): void {
        this.reloadTasks.set(tasks);
        this.storeList('reloadTaskItems', tasks);
    }

    /**
     * writes a list into the config, removes the key when the list is empty
     * @param key
     * @param list
     */
    private storeList(key: 'editrules' | 'reloadTaskItems', list: unknown[]): void {
        if (list.length > 0) {
            (this.config as {[key: string]: unknown})[key] = list;
        } else {
            delete this.config[key];
        }
    }

    /**
     * loads the names of the global and custom load task items
     */
    private loadTaskItemNames(): void {
        forkJoin([
            this.backend.getRequest('configuration/configurator/entries/sysuiloadtaskitems'),
            this.backend.getRequest('configuration/configurator/entries/sysuicustomloadtaskitems')
        ]).pipe(takeUntilDestroyed(this.destroyRef)).subscribe((results: {name: string}[][]) => {
            const names = new Set(results.flat().map(item => item.name).filter(name => !!name));
            this.taskItemNames.set([...names].sort((a, b) => a.localeCompare(b)));
        });
    }

    /**
     * takes over a new dictionary: clears the fields and the edit rules and loads its columns
     * @param dictionary
     */
    private applyDictionary(dictionary: string): void {
        this.config.dictionary = dictionary;
        this.setFields([]);
        this.setEditRules([]);
        this.loadColumns();
    }

    /**
     * loads the columns of the dictionary's table, none while no dictionary is set
     */
    private loadColumns(): void {
        const dictionary = this.dictionary();
        if (!dictionary) {
            this.columns.set([]);
            return;
        }

        this.columnsLoading.set(true);
        this.backend.getRequest(`dictionary/columns/${dictionary}`)
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe({
                next: (columns: AdministrationConfiguratorColumnI[]) => {
                    this.columns.set((columns ?? []).map(column => ({name: column.name, type: column.type})));
                    this.columnsLoading.set(false);
                },
                error: () => {
                    this.columns.set([]);
                    this.columnsLoading.set(false);
                }
            });
    }
}
