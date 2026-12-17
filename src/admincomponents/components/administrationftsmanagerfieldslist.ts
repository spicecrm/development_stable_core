/**
 * @module AdminComponentsModule
 */
import {Component, EventEmitter, Input, Output, ViewChild, ChangeDetectionStrategy, inject, input, output} from '@angular/core';

import {metadata} from '../../services/metadata.service';
import {modelutilities} from '../../services/modelutilities.service';
import {language} from '../../services/language.service';
import {modal} from '../../services/modal.service';
import {backend} from '../../services/backend.service';
import {ftsconfiguration} from '../services/ftsconfiguration.service';
import {CdkDragDrop, CdkDropList, moveItemInArray} from "@angular/cdk/drag-drop";
import {AdministrationActivityRoleT, AdministrationFieldPathI} from '../interfaces/admincomponents.interfaces';


/**
 * sortable list of field paths, filled by dragging fields from the add field picker; edits the fts fields of FTS Setup or the given list of paths
 */
@Component({
    selector: 'administration-ftsmanager-fields-list',
    templateUrl: '../templates/administrationftsmanagerfieldslist.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationFTSManagerFieldsList {

    /**
     * the drop list of the picker the fields are dragged from
     */
    @Input() public dragList: CdkDropList;
    /**
     * the placeholder row the picker shows while a field is dragged over the list
     */
    @Input() public dragPlaceHolderNode: Node;
    /**
     * the path of the tree node the dragged fields belong to
     */
    @Input() public nodePath: string = '';
    /**
     * the id of the selected field
     */
    @Input() public selectedField: string = '';
    /**
     * the paths to edit; when not given the list edits the fts fields of the FTS Setup
     */
    public fields = input<AdministrationFieldPathI[]>();
    /**
     * shows the role column of employee paths
     */
    public showRole = input<boolean>(false);

    /**
     * emits the id of the field selected in the list
     */
    @Output() public selectListField: EventEmitter<any> = new EventEmitter<any>();
    /**
     * emits after a path was added, removed, moved or got another role
     */
    public fieldsChanged = output<void>();

    /**
     * the drop list of this list, the picker connects its field table to it
     */
    @ViewChild('dropList', {static: false}) public dropList: CdkDropList;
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
     * the modal service
     */
    public modal = inject(modal);
    /**
     * the model utilities, used to generate the ids of new paths
     */
    public modelutilities = inject(modelutilities);

    /**
     * the paths shown: the given ones or the fts fields of FTS Setup
     */
    get rows(): AdministrationFieldPathI[] {
        return this.fields() ?? this.ftsconfiguration?.moduleFtsFields ?? [];
    }

    /**
     * registers the drop list with FTS Setup when the list edits its fts fields
     */
    public ngAfterViewInit() {
        if (!this.fields() && this.ftsconfiguration) {
            window.setTimeout(() => this.ftsconfiguration.fieldsDropList = this.dropList, 100);
        }
    }

    /**
     * moves a path within the list or adds the field dropped from the picker
     * @param dragEvent
     */
    public rightDrop(dragEvent: CdkDragDrop<any>) {
        this.removePlaceHolderElement(dragEvent.previousContainer.element.nativeElement);
        if (dragEvent.previousContainer === dragEvent.container) {
            moveItemInArray(dragEvent.container.data, dragEvent.previousIndex, dragEvent.currentIndex);
        } else {
            this.rows.splice(dragEvent.currentIndex, 0, this.buildPath(dragEvent.item.data));
        }
        this.fieldsChanged.emit();
    }

    /**
     * builds the path entry for a field dropped from the picker; an employee path over a link defaults to participant, otherwise to owner
     * @param field
     */
    private buildPath(field: {id: string, name: string, label: string}): AdministrationFieldPathI {
        const id = this.modelutilities.generateGuid();
        const path: AdministrationFieldPathI = {
            id: id,
            fieldid: id,
            fieldname: field.name,
            indexfieldname: field.name,
            name: field.label,
            path: this.nodePath + '::' + field.id
        };

        if (this.showRole()) {
            path.role = this.nodePath.includes('::link:') ? 'participant' : 'owner';
        }

        return path;
    }

    /**
     * removes the placeholder row of the picker from the list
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

    /**
     * deletes the record with the given index after a confirmation
     *
     * @param index index of the row
     */
    public deleteField(index) {
        this.modal.confirmDeleteRecord().subscribe(response => {
            if (response) {
                this.rows.splice(index, 1);
                this.fieldsChanged.emit();
            }
        });
    }

    /**
     * sets the role of an employee path
     * @param field
     * @param role
     */
    public setRole(field: AdministrationFieldPathI, role: AdministrationActivityRoleT) {
        field.role = role;
        this.fieldsChanged.emit();
    }

    /**
     * emits the selected field
     * @param fieldId
     */
    public handleSelection(fieldId) {
        this.selectListField.emit(fieldId);
    }

    /**
     * returns whether the field is the selected one
     * @param fieldId
     */
    public isSelected(fieldId) {
        return this.selectedField == fieldId;
    }
}
