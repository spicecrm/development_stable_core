/**
 * @module AdminComponentsModule
 */
import {AfterViewInit, Component, ChangeDetectionStrategy, ComponentRef, inject, input, output, signal, viewChild} from '@angular/core';
import {CdkDropList} from '@angular/cdk/drag-drop';

import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {backend} from '../../services/backend.service';
import {ftsconfiguration} from '../services/ftsconfiguration.service';
import {AdministrationFTSManagerFieldsList} from './administrationftsmanagerfieldslist';
import {AdministrationFieldPathI} from '../interfaces/admincomponents.interfaces';

/**
 * add field picker: a module tree and the fields of the selected node, dragged into the list of selected paths; works on the fts fields of FTS Setup or on the given paths
 */
@Component({
    selector: 'administration-ftsmanager-fields-add',
    templateUrl: '../templates/administrationftsmanagerfieldsadd.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationFTSManagerFieldsAdd implements AfterViewInit {

    /**
     * the module the tree starts at; when not given the module of FTS Setup
     */
    public module = input<string>();
    /**
     * the paths to edit; when not given the fts fields of FTS Setup
     */
    public fields = input<AdministrationFieldPathI[]>();
    /**
     * shows the role column of employee paths
     */
    public showRole = input<boolean>(false);
    /**
     * label shown after the title, e.g. the panel the fields are added to
     */
    public titleLabel = input<string>();

    /**
     * emits after a path was added, removed, moved or got another role
     */
    public fieldsChanged = output<void>();

    /**
     * the reference the modal service sets to close the picker
     */
    public self: ComponentRef<this>;
    /**
     * the placeholder row shown while a field is dragged over the list
     */
    public dragPlaceHolderNode: Node;
    /**
     * the search term filtering the fields of the selected node
     */
    public filterKey: string;
    /**
     * array with the fields for the module of the current selected node
     */
    public nodefields: any[] = [];
    /**
     * holds the path to the current selected tree node
     */
    public nodePath: string = '';
    /**
     * the list of selected paths the fields are dragged into
     */
    private fieldsList = viewChild(AdministrationFTSManagerFieldsList);
    /**
     * the drop lists the field table is connected to, set once the list of selected paths is rendered
     */
    public connectedDropLists = signal<CdkDropList[]>([]);
    /**
     * the metadata service
     */
    public metadata = inject(metadata);
    /**
     * the language service
     */
    public language = inject(language);
    /**
     * the fts configuration of FTS Setup, not provided in the Activity Setup
     */
    public ftsconfiguration = inject(ftsconfiguration, {optional: true});
    /**
     * the backend service
     */
    public backend = inject(backend);

    /**
     * the module the tree starts at
     */
    get treeModule(): string {
        return this.module() ?? this.ftsconfiguration?.module ?? '';
    }

    /**
     * the fields of the selected node matching the search term
     */
    get filteredNodeFields() {
        return this.filterKey ? this.nodefields
            .filter(nodeFiled => {
                return nodeFiled.name.toLowerCase().includes(this.filterKey.toLowerCase()) ||
                    (nodeFiled.label && nodeFiled.label.toLowerCase().includes(this.filterKey.toLowerCase()));
            }) : this.nodefields;
    }

    /**
     * connects the field table to the list of selected paths once that list is rendered
     */
    public ngAfterViewInit(): void {
        window.setTimeout(() => this.connectedDropLists.set([this.fieldsList()?.dropList].filter(Boolean)));
    }

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }

    /**
     * triggered when an item in the tree is selected
     *
     * @param eventData
     */
    public itemSelected(eventData) {
        window.setTimeout(()=> this.nodePath = eventData.path);
        this.getModuleFields(eventData.module);
    }

    /**
     * loads the fields for a given module
     *
     * @param module the module
     */
    public getModuleFields(module) {
        this.nodefields = [];

        this.backend.getRequest('dictionary/browser/' + module + '/fields').subscribe(items => {
            this.nodefields = items;
        });
    }

    /**
     * shows a placeholder row in the field table for the field dragged out of it
     * @param e
     */
    public dropExited(e) {
        let tr = document.createElement('tr');
        let td = document.createElement('td');
        td.colSpan = 10;
        td.innerHTML = '&nbsp;';
        td.style.background = '#fff';
        tr.appendChild(td);
        this.dragPlaceHolderNode = tr;
        let index = e.container.data.findIndex(item => item.id == e.item.data.id);
        if (index > -1) {
            e.container.element.nativeElement.insertBefore(tr, e.container.element.nativeElement.children[index]);
        }
    }

    /**
     * removes the placeholder row when the field is dragged back
     * @param e
     */
    public dropEntered(e) {
        this.removePlaceHolderElement(e.container.element.nativeElement);
    }

    /**
     * removes the placeholder row from the field table
     * @param containerElement
     */
    public removePlaceHolderElement(containerElement) {
        if (this.dragPlaceHolderNode) {
            containerElement.removeChild(this.dragPlaceHolderNode);
            this.dragPlaceHolderNode = undefined;
        }
    }

    /**
     * track by function for the list for performance
     *
     * @param i
     * @param item
     */
    public trackByFn(i, item) {
        return item.id;
    }
}
