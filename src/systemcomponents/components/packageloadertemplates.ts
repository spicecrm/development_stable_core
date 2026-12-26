/**
 * @module SystemComponents
 */
import {Component, computed, DestroyRef, effect, inject, input, InputSignal, Signal, signal, untracked, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {HttpErrorResponse} from '@angular/common/http';
import {of, Subscription} from 'rxjs';
import {filter, finalize, switchMap, tap} from 'rxjs/operators';
import {PackageLoaderService} from '../services/packageloader.service';
import {configurationService} from '../../services/configuration.service';
import {language} from '../../services/language.service';
import {modal} from '../../services/modal.service';
import {toast} from '../../services/toast.service';
import {
    PackageLoaderTemplateFilterOptionI,
    PackageLoaderTemplateFilterT,
    PackageLoaderTemplateI,
    PackageLoaderTemplateStatusFilterT,
    PackageLoaderTemplateStatusT,
    PackageLoaderTemplateTypeT,
    PackageLoaderTemplateViewI
} from '../interfaces/systemcomponents.interfaces';

/**
 * the output, email and text message templates and the stylesheets of the repository, compared with this system, to select and load single ones
 */
@Component({
    selector: 'package-loader-templates',
    templateUrl: '../templates/packageloadertemplates.html',
    standalone: false
})
export class PackageLoaderTemplates {

    /**
     * true for the layout of the package loader modal
     */
    public isCompact: InputSignal<boolean> = input<boolean>(false);

    /**
     * the repository and the running loads of the package loader
     */
    public packageLoader = inject(PackageLoaderService);

    /**
     * the configuration service, to reload the stylesheets the editors use
     */
    private configurationService = inject(configurationService);

    /**
     * the language service
     */
    private language = inject(language);

    /**
     * the modal service, for the overwrite prompt
     */
    private modal = inject(modal);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * ends the running request when the tab is left
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the running request for the list, replaced when another repository is chosen
     */
    private listRequest: Subscription;

    /**
     * the types in the order of the filter, with label and the module whose type field translates the use of a template
     */
    private types: {type: PackageLoaderTemplateTypeT; label: string; module: string}[] = [
        {type: 'outputtemplates', label: 'LBL_OUTPUT_TEMPLATES', module: 'OutputTemplates'},
        {type: 'emailtemplates', label: 'LBL_EMAILTEMPLATES', module: 'EmailTemplates'},
        {type: 'textmessagetemplates', label: 'LBL_TEXTMESSAGETEMPLATES', module: 'TextMessageTemplates'},
        {type: 'stylesheets', label: 'LBL_STYLESHEETS', module: ''}
    ];

    /**
     * label and badge theme of every state
     */
    private statusDisplay: Record<PackageLoaderTemplateStatusT, {label: string; theme: string}> = {
        new: {label: 'LBL_NEW', theme: 'slds-badge_lightest'},
        identical: {label: 'LBL_IDENTICAL', theme: 'slds-theme_success'},
        changed: {label: 'LBL_CHANGED', theme: 'slds-theme_warning'},
        unavailable: {label: 'LBL_NOT_AVAILABLE', theme: ''}
    };

    /**
     * true while the list is retrieved
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * true while the selected templates are loaded
     */
    public isLoadingSelection: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the label of the message shown instead of the list, empty when the list was retrieved
     */
    public errorLabel: WritableSignal<string> = signal<string>('');

    /**
     * the templates and stylesheets of the repository
     */
    private templates: WritableSignal<PackageLoaderTemplateI[]> = signal<PackageLoaderTemplateI[]>([]);

    /**
     * the keys of the ticked templates
     */
    private selectedKeys: WritableSignal<ReadonlySet<string>> = signal<ReadonlySet<string>>(new Set<string>());

    /**
     * the search term, matched against the name, the module and the use
     */
    public searchTerm: WritableSignal<string> = signal<string>('');

    /**
     * the type the list is filtered to
     */
    public typeFilter: WritableSignal<PackageLoaderTemplateFilterT> = signal<PackageLoaderTemplateFilterT>('all');

    /**
     * the module the list is filtered to, empty for all modules
     */
    public moduleFilter: WritableSignal<string> = signal<string>('');

    /**
     * the status the list is filtered to
     */
    public statusFilter: WritableSignal<PackageLoaderTemplateStatusFilterT> = signal<PackageLoaderTemplateStatusFilterT>('all');

    /**
     * the states the status filters let through
     */
    private filterStates: Record<Exclude<PackageLoaderTemplateStatusFilterT, 'all' | 'selected'>, PackageLoaderTemplateStatusT[]> = {
        open: ['new', 'changed'],
        new: ['new'],
        changed: ['changed']
    };

    /**
     * the placeholder of the search field
     */
    public searchPlaceholder: string = this.language.getLabel('LBL_SEARCH');

    /**
     * all templates with the texts of their row
     */
    private views: Signal<PackageLoaderTemplateViewI[]> = computed(() => this.templates().map(template => this.buildView(template, this.selectedKeys())));

    /**
     * the templates matching the search term
     */
    private matchingViews: Signal<PackageLoaderTemplateViewI[]> = computed(() => {
        const term = this.searchTerm().trim().toLowerCase();
        return this.views().filter(view => !term || [view.template.name, view.moduleName, view.templateTypeName].some(text => text.toLowerCase().includes(term)));
    });

    /**
     * the rows of the table
     */
    public visibleViews: Signal<PackageLoaderTemplateViewI[]> = computed(() => this.matchingViews().filter(view => this.matchesType(view) && this.matchesModule(view) && this.matchesStatus(view)));

    /**
     * the options of the type dropdown with the number of templates matching the search and the other filters
     */
    public typeOptions: Signal<PackageLoaderTemplateFilterOptionI<PackageLoaderTemplateFilterT>[]> = computed(() => {
        const views = this.matchingViews().filter(view => this.matchesModule(view) && this.matchesStatus(view));
        return [
            {filter: 'all', text: this.getAllText('LBL_TYPE', views.length)},
            ...this.types.map(type => ({filter: type.type, text: `${this.language.getLabel(type.label)} (${views.filter(view => view.template.type == type.type).length})`}))
        ];
    });

    /**
     * the options of the module dropdown with the number of templates matching the search and the other filters, without the modules that have none
     */
    public moduleOptions: Signal<PackageLoaderTemplateFilterOptionI<string>[]> = computed(() => {
        const views = this.matchingViews().filter(view => this.matchesType(view) && this.matchesStatus(view));
        const counts = new Map<string, number>();
        // the chosen module stays in the list, otherwise the dropdown would be empty
        if (this.moduleFilter()) counts.set(this.moduleFilter(), 0);
        views.filter(view => view.template.module).forEach(view => counts.set(view.template.module, (counts.get(view.template.module) ?? 0) + 1));
        const options = [...counts].map(([module, count]) => ({filter: module, text: `${this.language.getModuleName(module)} (${count})`}));
        return [
            {filter: '', text: this.getAllText('LBL_MODULE', views.length)},
            ...options.sort((a, b) => a.text.localeCompare(b.text))
        ];
    });

    /**
     * the options of the status dropdown with the number of templates matching the search and the other filters, plus all ticked ones when there are any
     */
    public statusOptions: Signal<PackageLoaderTemplateFilterOptionI<PackageLoaderTemplateStatusFilterT>[]> = computed(() => {
        const views = this.matchingViews().filter(view => this.matchesType(view) && this.matchesModule(view));
        const filters: (keyof typeof this.filterStates)[] = ['open', 'new', 'changed'];
        const selectedCount = this.selectedViews().length;
        const options: PackageLoaderTemplateFilterOptionI<PackageLoaderTemplateStatusFilterT>[] = [
            {filter: 'all', text: this.getAllText('LBL_STATUS', views.length)},
            ...filters.map(filter => {
                const states = this.filterStates[filter];
                const names = states.map(status => this.language.getLabel(this.statusDisplay[status].label)).join(' + ');
                return {filter, text: `${names} (${views.filter(view => states.includes(view.template.status)).length})`};
            })
        ];
        if (selectedCount > 0) options.push({filter: 'selected', text: `${this.language.getLabel('LBL_SELECTED')} (${selectedCount})`});
        return options;
    });

    /**
     * the ticked templates, also the ones the filter hides
     */
    public selectedViews: Signal<PackageLoaderTemplateViewI[]> = computed(() => this.views().filter(view => view.isSelected));

    /**
     * the rows of the table that can be ticked
     */
    private selectableViews: Signal<PackageLoaderTemplateViewI[]> = computed(() => this.visibleViews().filter(view => view.isSelectable));

    /**
     * true when the table has rows that can be ticked
     */
    public hasSelectable: Signal<boolean> = computed(() => this.selectableViews().length > 0);

    /**
     * true when all rows that can be ticked are ticked
     */
    public isAllSelected: Signal<boolean> = computed(() => this.hasSelectable() && this.selectableViews().every(view => view.isSelected));

    constructor() {
        effect(() => {
            this.packageLoader.repository();
            untracked(() => {
                this.moduleFilter.set('');
                this.retrieveTemplates();
            });
        });
    }

    /**
     * retrieves the list and clears the selection
     */
    public retrieveTemplates(): void {
        this.listRequest?.unsubscribe();
        this.isLoading.set(true);
        this.errorLabel.set('');
        this.setSelectedKeys(new Set<string>());
        this.listRequest = this.packageLoader.getTemplates().pipe(
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: templates => {
                this.templates.set(templates);
                this.isLoading.set(false);
            },
            error: (err: HttpErrorResponse) => {
                this.templates.set([]);
                this.errorLabel.set(err?.error?.error?.errorCode == 'templatesNotProvided' ? 'MSG_TEMPLATES_NOT_PROVIDED' : 'ERR_LOADING_RECORDS');
                this.isLoading.set(false);
            }
        });
    }

    /**
     * sets the status filter, choosing the ticked templates also clears the search and the other filters so that all of them are shown
     * @param statusFilter
     */
    public setStatusFilter(statusFilter: PackageLoaderTemplateStatusFilterT): void {
        this.statusFilter.set(statusFilter);
        if (statusFilter != 'selected') return;
        this.searchTerm.set('');
        this.typeFilter.set('all');
        this.moduleFilter.set('');
    }

    /**
     * ticks or unticks one template
     * @param view
     * @param isSelected
     */
    public setSelected(view: PackageLoaderTemplateViewI, isSelected: boolean): void {
        this.changeSelection([view], isSelected);
    }

    /**
     * ticks or unticks all rows of the table that can be ticked
     * @param isSelected
     */
    public setAllSelected(isSelected: boolean): void {
        this.changeSelection(this.selectableViews(), isSelected);
    }

    /**
     * loads the ticked templates, asking first when some would overwrite a template of this system
     */
    public loadSelected(): void {
        const templates = this.selectedViews().map(view => view.template);
        const overwrittenNames = templates.filter(template => template.status == 'changed').map(template => template.localName);
        const isConfirmed$ = overwrittenNames.length > 0
            ? this.modal.confirm(this.language.getLabelFormatted('MSG_TEMPLATES_OVERWRITE', [overwrittenNames.join(', ')]), this.language.getLabel('LBL_TEMPLATES'))
            : of(true);

        isConfirmed$.pipe(
            filter(isConfirmed => !!isConfirmed),
            tap(() => this.setLoadingSelection(true)),
            switchMap(() => this.packageLoader.loadTemplates(templates).pipe(finalize(() => this.setLoadingSelection(false))))
        ).subscribe({
            next: result => {
                this.toast.sendToast(this.language.getLabelFormatted('MSG_TEMPLATES_LOADED', [result.templates, result.stylesheets]), 'success');
                if (result.stylesheets > 0) this.configurationService.reloadTaskData('htmlstyles');
                if (!this.destroyRef.destroyed) this.retrieveTemplates();
            },
            error: (err: HttpErrorResponse) => this.toast.sendToast(this.language.getLabel('ERR_LOADING_RECORDS'), 'error', err?.error?.error?.message ?? '')
        });
    }

    /**
     * true when the type filter lets the template through
     * @param view
     */
    private matchesType(view: PackageLoaderTemplateViewI): boolean {
        return this.typeFilter() == 'all' || view.template.type == this.typeFilter();
    }

    /**
     * true when the module filter lets the template through
     * @param view
     */
    private matchesModule(view: PackageLoaderTemplateViewI): boolean {
        return !this.moduleFilter() || view.template.module == this.moduleFilter();
    }

    /**
     * true when the status filter lets the template through
     * @param view
     */
    private matchesStatus(view: PackageLoaderTemplateViewI): boolean {
        const statusFilter = this.statusFilter();
        if (statusFilter == 'all') return true;
        return statusFilter == 'selected' ? view.isSelected : this.filterStates[statusFilter].includes(view.template.status);
    }

    /**
     * the text of the option that shows everything, naming what the dropdown filters
     * @param label
     * @param count
     */
    private getAllText(label: string, count: number): string {
        return `${this.language.getLabel(label)}: ${this.language.getLabel('LBL_PACKAGE_FILTER_ALL')} (${count})`;
    }

    /**
     * marks the load as running here and in the package loader, which blocks the other loads
     * @param isRunning
     */
    private setLoadingSelection(isRunning: boolean): void {
        this.isLoadingSelection.set(isRunning);
        this.packageLoader.setTaskRunning(isRunning);
    }

    /**
     * adds the templates to the selection or removes them
     * @param views
     * @param isSelected
     */
    private changeSelection(views: PackageLoaderTemplateViewI[], isSelected: boolean): void {
        const keys = new Set(this.selectedKeys());
        views.forEach(view => isSelected ? keys.add(view.key) : keys.delete(view.key));
        this.setSelectedKeys(keys);
    }

    /**
     * sets the ticked templates and shows all templates again when the list was filtered to the ticked ones and none is left
     * @param keys
     */
    private setSelectedKeys(keys: ReadonlySet<string>): void {
        this.selectedKeys.set(keys);
        if (keys.size == 0 && this.statusFilter() == 'selected') this.statusFilter.set('all');
    }

    /**
     * builds the row of a template
     * @param template
     * @param selectedKeys
     */
    private buildView(template: PackageLoaderTemplateI, selectedKeys: ReadonlySet<string>): PackageLoaderTemplateViewI {
        const key = template.type + ':' + template.id;
        const type = this.types.find(definition => definition.type == template.type);
        const status = this.statusDisplay[template.status];
        return {
            key,
            template,
            typeLabel: type.label,
            templateTypeName: template.templateType ? this.language.getFieldDisplayOptionValue(type.module, 'type', template.templateType) : '',
            moduleName: template.module ? this.language.getModuleName(template.module) : '',
            statusLabel: status.label,
            statusTheme: status.theme,
            isSelectable: template.status == 'new' || template.status == 'changed',
            isSelected: selectedKeys.has(key)
        };
    }
}
