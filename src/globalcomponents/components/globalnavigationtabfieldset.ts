/**
 * @module GlobalComponents
 */
import {Component, computed, inject, Injector, input, Signal} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {layout} from '../../services/layout.service';
import {fieldContainer} from '../../objectfields/components/fieldcontainer';
import {GlobalNavigationTabFieldI} from '../interfaces/globalcomponents.interfaces';

/**
 * renders the title of a navigation tab from the fieldset configured for the tab component and the module of its model, or the display name when none is configured
 */
@Component({
    selector: 'global-navigation-tab-fieldset',
    templateUrl: '../templates/globalnavigationtabfieldset.html',
    standalone: false
})
export class GlobalNavigationTabFieldset {
    /**
     * the model of the tab
     */
    public tabModel = input.required<model>();

    /**
     * the tab component whose config holds the fieldset, a subtab falls back to the config of the main tab
     */
    public component = input.required<'GlobalNavigationTabbedMenuTab' | 'GlobalNavigationTabbedSubtabItem'>();

    /**
     * the display name of the tab, shown when no fieldset is configured
     */
    public displayname = input<string>();

    /**
     * set while the model is loading, the tab then shows '---'
     */
    public loading = input<boolean>(false);

    /**
     * the field container component rendered for every field
     */
    public fieldContainerComponent = fieldContainer;

    /**
     * the metadata service to resolve the fields of the fieldset
     */
    private metadata = inject(metadata);

    /**
     * the injector of the component, parent of the injector handed to the fields
     */
    private injector = inject(Injector);

    /**
     * an injector providing the model of the tab and a display only view without links and labels to the fields
     */
    public fieldInjector: Signal<Injector> = computed(() => {
        const fieldInjector = Injector.create({
            providers: [
                {provide: model, useValue: this.tabModel()},
                {provide: view, useClass: view, deps: [model, layout]}
            ],
            parent: this.injector
        });
        const fieldView: view = fieldInjector.get(view);
        fieldView.displayLinks = false;
        fieldView.displayLabels = false;
        return fieldInjector;
    });

    /**
     * the fieldset of the tab component, for a subtab else the one of the main tab, undefined when none is configured
     */
    public fieldset: Signal<string> = computed(() =>
        this.getConfiguredFieldset(this.component()) ?? (this.component() === 'GlobalNavigationTabbedSubtabItem' ? this.getConfiguredFieldset('GlobalNavigationTabbedMenuTab') : undefined)
    );

    /**
     * the fields of the fieldset with the inputs for the field container
     */
    public fields: Signal<GlobalNavigationTabFieldI[]> = computed(() =>
        this.metadata.getFieldSetFields(this.fieldset()).map(item => ({
            id: item.id ?? item.field,
            inputs: {
                field: item.field,
                fieldconfig: item.fieldconfig ?? {},
                fielddisplayclass: 'slds-truncate'
            }
        }))
    );

    /**
     * the fieldset configured for the tab component and the module of the model, undefined when none is configured or the module lacks one of its fields
     * @param component
     */
    private getConfiguredFieldset(component: string): string {
        const module: string = this.tabModel().module;
        const fieldset: string = this.metadata.getComponentConfig(component, module)?.fieldset;
        if (!fieldset) return undefined;
        return this.metadata.getFieldSetFields(fieldset).every(item => !!this.metadata.getFieldDefs(module, item.field)) ? fieldset : undefined;
    }
}
