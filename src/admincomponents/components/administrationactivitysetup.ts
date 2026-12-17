/**
 * @module AdminComponentsModule
 */
import {Component, computed, inject, Injector, OnInit, signal} from '@angular/core';
import {switchMap} from 'rxjs/operators';

import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {backend} from '../../services/backend.service';
import {modal} from '../../services/modal.service';
import {toast} from '../../services/toast.service';
import {configurationService} from '../../services/configuration.service';
import {AdministrationFTSManagerFieldsAdd} from './administrationftsmanagerfieldsadd';
import {AdministrationActivityConfigI, AdministrationActivityScopeT} from '../interfaces/admincomponents.interfaces';

/**
 * admin component to maintain the activity configuration of the modules: date fields, view filters and parent and employee paths
 */
@Component({
    selector: 'administration-activity-setup',
    templateUrl: '../templates/administrationactivitysetup.html',
    standalone: false
})
export class AdministrationActivitySetup implements OnInit {

    /**
     * the four view filters of a configuration with their labels
     */
    public readonly filterSelects: {field: 'activities_filter_id' | 'history_filter_id' | 'assistant_filter_id' | 'calendar_filter_id', label: string}[] = [
        {field: 'activities_filter_id', label: 'LBL_ACTIVITIES_FILTER'},
        {field: 'history_filter_id', label: 'LBL_HISTORY_FILTER'},
        {field: 'assistant_filter_id', label: 'LBL_ASSISTANT_FILTER'},
        {field: 'calendar_filter_id', label: 'LBL_CALENDAR_FILTER'}
    ];
    /**
     * the two path panels of a configuration
     */
    public readonly pathPanels: {key: 'parents' | 'employees', label: string, showRole: boolean}[] = [
        {key: 'parents', label: 'LBL_PARENTS', showRole: false},
        {key: 'employees', label: 'LBL_EMPLOYEES', showRole: true}
    ];
    /**
     * the configurations of all configured modules as loaded
     */
    public configs = signal<AdministrationActivityConfigI[]>([]);
    /**
     * the module currently edited
     */
    public module = signal<string>('');
    /**
     * the configuration currently edited, a copy of the loaded one
     */
    public config = signal<AdministrationActivityConfigI | null>(null);
    /**
     * true while the configurations are loaded or saved
     */
    public isBusy = signal<boolean>(false);
    /**
     * the metadata service
     */
    private metadata = inject(metadata);
    /**
     * the language service
     */
    private language = inject(language);
    /**
     * the backend service
     */
    private backend = inject(backend);
    /**
     * the modal service
     */
    private modal = inject(modal);
    /**
     * the toast service
     */
    private toast = inject(toast);
    /**
     * the configuration service, holds the edit mode of the configuration
     */
    private configurationService = inject(configurationService);
    /**
     * the injector the add field picker is opened with
     */
    private injector = inject(Injector);

    /**
     * the configured modules and a newly added one not saved yet, sorted by name
     */
    public modules = computed<string[]>(() => {
        const modules = this.configs().map(config => config.module);
        const edited = this.config()?.module;
        if (edited && !modules.includes(edited)) modules.push(edited);
        return modules.sort();
    });
    /**
     * the date fields of the edited module, for the end and start date
     */
    public dateFields = computed<{name: string, label: string}[]>(() => {
        const fields = this.metadata.getModuleFields(this.module());
        return Object.keys(fields)
            .filter(name => ['date', 'datetime', 'datetimecombo'].includes(fields[name].type))
            .map(name => ({name, label: fields[name].vname || name}))
            .sort((a, b) => a.name.localeCompare(b.name));
    });
    /**
     * the module filters of the edited module, for the four view filters
     */
    public moduleFilters = computed<{id: string, name: string}[]>(() =>
        this.metadata.getModuleFilters(this.module())
            .map(filter => ({id: filter.id, name: filter.name}))
            .sort((a, b) => a.name.localeCompare(b.name))
    );
    /**
     * whether the edited configuration may be changed: a custom one always, a global one only in edit mode all
     */
    public isEditable = computed<boolean>(() => this.config()?.scope == 'c' || this.editMode == 'all');

    /**
     * the edit mode of the configuration: all allows changes to the global layer
     */
    private get editMode(): string {
        return this.configurationService.getCapabilityConfig('core')?.edit_mode;
    }

    /**
     * loads the configurations
     */
    public ngOnInit(): void {
        this.loadConfigs();
    }

    /**
     * loads the configurations of all modules
     */
    private loadConfigs(): void {
        this.isBusy.set(true);
        this.backend.getRequest('configuration/activities').subscribe({
            next: (configs: AdministrationActivityConfigI[]) => {
                this.configs.set(configs);
                this.isBusy.set(false);
            },
            error: () => this.isBusy.set(false)
        });
    }

    /**
     * switches to the configuration of a module
     * @param module
     */
    public selectModule(module: string): void {
        this.module.set(module);
        const loaded = this.configs().find(config => config.module == module);
        this.config.set(loaded ? structuredClone(loaded) : null);
    }

    /**
     * asks for a module without configuration and starts a new configuration for it, in the custom layer unless the edit mode allows global changes
     */
    public add(): void {
        const configured = this.configs().map(config => config.module);
        const options = this.metadata.getModules()
            .filter(module => !configured.includes(module))
            .map(module => ({value: module, display: this.language.getModuleName(module)}))
            .sort((a, b) => a.display.localeCompare(b.display));

        this.modal.prompt('input', null, 'LBL_ADD', 'shade', null, options, 'select').subscribe(module => {
            if (!module) return;
            this.module.set(module);
            this.config.set(this.newConfig(module));
        });
    }

    /**
     * builds an empty configuration for a module
     * @param module
     */
    private newConfig(module: string): AdministrationActivityConfigI {
        const scope: AdministrationActivityScopeT = this.editMode == 'all' ? 'g' : 'c';
        return {
            module, scope, date_end: '', date_start: '',
            activities_filter_id: '', history_filter_id: '', assistant_filter_id: '', calendar_filter_id: '',
            parents: [], employees: []
        };
    }

    /**
     * deletes the configuration of the edited module in its layer after a confirmation
     */
    public delete(): void {
        const config = this.config();
        if (!config?.id) {
            this.selectModule('');
            return;
        }

        this.modal.confirmDeleteRecord().pipe(
            switchMap(confirmed => confirmed ? this.backend.deleteRequest(`configuration/activities/${config.module}/${config.scope}`) : [])
        ).subscribe({
            next: () => {
                this.selectModule('');
                this.loadConfigs();
            },
            error: () => this.toast.sendToast('LBL_ERROR', 'error')
        });
    }

    /**
     * saves the edited configuration
     */
    public save(): void {
        const config = this.config();
        if (!config) return;

        this.isBusy.set(true);
        this.backend.postRequest(`configuration/activities/${config.module}`, {}, config).subscribe({
            next: (saved: AdministrationActivityConfigI) => {
                this.configs.update(configs => [...configs.filter(item => item.module != saved.module), saved]);
                this.config.set(structuredClone(saved));
                this.isBusy.set(false);
                this.toast.sendToast('LBL_DATA_SAVED', 'success');
            },
            error: () => {
                this.isBusy.set(false);
                this.toast.sendToast('LBL_ERROR', 'error');
            }
        });
    }

    /**
     * sets a field of the edited configuration
     * @param field
     * @param value
     */
    public setValue(field: keyof AdministrationActivityConfigI, value: string): void {
        this.config.update(config => ({...config, [field]: value}));
    }

    /**
     * marks the edited configuration as changed after the paths changed in a list or the picker
     */
    public pathsChanged(): void {
        this.config.update(config => ({...config}));
    }

    /**
     * opens the add field picker for the parent or the employee paths
     * @param pathType
     */
    public addField(pathType: 'parents' | 'employees'): void {
        this.modal.openStaticModal(AdministrationFTSManagerFieldsAdd, true, this.injector).subscribe(picker => {
            picker.setInput('module', this.module());
            picker.setInput('fields', this.config()[pathType]);
            picker.setInput('showRole', pathType == 'employees');
            picker.setInput('titleLabel', pathType == 'employees' ? 'LBL_EMPLOYEES' : 'LBL_PARENTS');
            picker.instance.fieldsChanged.subscribe(() => this.pathsChanged());
        });
    }
}
