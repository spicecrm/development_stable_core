/**
 * @module WorkbenchModule
 */
import {Component, inject, Injector, input, model} from '@angular/core';
import {modal} from '../../services/modal.service';
import {language} from '../../services/language.service';
import {dictionarymanager} from '../services/dictionarymanager.service';
import {JoinFieldMappingI, Relationship, RelationshipField, RelationshipPolymorph} from "../interfaces/dictionarymanager.interfaces";

/**
 * table of the polymorph entries of a polymorphic relationship with display, add, edit and delete
 */
@Component({
    selector: 'dictionary-manager-relationship-polymorphs',
    templateUrl: '../templates/dictionarymanagerrelationshippolymorphs.html',
    standalone: false
})
export class DictionaryManagerRelationshipPolymorphs {
    /**
     * the relationship the entries belong to
     */
    public relationship = input.required<Relationship>();

    /**
     * builds the relationship name of a new entry when none was entered
     */
    public buildDefaultName = input.required<(polymorph: RelationshipPolymorph) => string>();

    /**
     * disables adding and editing entries
     */
    public readonly = input<boolean>(false);

    /**
     * the mapped join table columns of a many to many polymorph relationship with the field name on the left side, empty for other relationships
     */
    public mappedJoinItems = input<JoinFieldMappingI[]>([]);

    /**
     * the polymorph entries of the relationship
     */
    public polymorphs = model<RelationshipPolymorph[]>([]);

    /**
     * the mappings of join table columns onto fields of the records of each module
     */
    public relationshipFields = model<RelationshipField[]>([]);

    /**
     * the dictionary manager service
     */
    public dictionarymanager = inject(dictionarymanager);

    /**
     * the language service
     */
    public language = inject(language);

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the injector handed to the entry dialog
     */
    private injector = inject(Injector);

    /**
     * opens the dialog to add an entry, with the field names of the left side proposed for the mapped join table columns, and appends it to the list
     */
    public addRelated(): void {
        this.modal.openModal('DictionaryManagerRelationshipContainerOneToManyPolymorphAddRelated', true, this.injector).subscribe(modalRef => {
            modalRef.instance.relationship_id = this.relationship().id;
            modalRef.instance.relationshipscope = this.relationship().scope;
            modalRef.instance.fieldMappings = this.mappedJoinItems().map(item => ({...item}));
            modalRef.instance.newrelated.subscribe((polymorph: RelationshipPolymorph) => {
                if (!polymorph.relationship_name) polymorph.relationship_name = this.buildDefaultName()(polymorph);
                this.polymorphs.set([...this.polymorphs(), polymorph]);
                this.applyFieldMappings(polymorph, modalRef.instance.fieldMappings);
            });
        });
    }

    /**
     * opens the dialog of an entry to display it without changes
     * @param polymorph
     */
    public viewRelated(polymorph: RelationshipPolymorph): void {
        this.modal.openModal('DictionaryManagerRelationshipContainerOneToManyPolymorphAddRelated', true, this.injector).subscribe(modalRef => {
            modalRef.instance.relationshipscope = this.relationship().scope;
            modalRef.instance.viewPolymorph(polymorph);
            modalRef.instance.fieldMappings = this.fieldMappingsOf(polymorph);
        });
    }

    /**
     * opens the dialog of an entry to edit it with its field mappings and replaces the entry in the list with the saved one
     * @param polymorph
     */
    public editRelated(polymorph: RelationshipPolymorph): void {
        this.modal.openModal('DictionaryManagerRelationshipContainerOneToManyPolymorphAddRelated', true, this.injector).subscribe(modalRef => {
            modalRef.instance.relationshipscope = this.relationship().scope;
            modalRef.instance.editPolymorph(polymorph);
            modalRef.instance.fieldMappings = this.fieldMappingsOf(polymorph);
            modalRef.instance.newrelated.subscribe((savedPolymorph: RelationshipPolymorph) => {
                this.polymorphs.set(this.polymorphs().map(p => p.id == savedPolymorph.id ? savedPolymorph : p));
                if (savedPolymorph.lhs_sysdictionarydefinition_id != polymorph.lhs_sysdictionarydefinition_id) this.removeFieldMappings(polymorph);
                this.applyFieldMappings(savedPolymorph, modalRef.instance.fieldMappings);
            });
        });
    }

    /**
     * removes an entry from the list
     * @param polymorph
     */
    public deleteRelated(polymorph: RelationshipPolymorph): void {
        this.polymorphs.set(this.polymorphs().filter(p => p.id != polymorph.id));
        this.removeFieldMappings(polymorph);
    }

    /**
     * the mapped join table columns with the field name they take on the records of the module of an entry
     * @param polymorph
     */
    private fieldMappingsOf(polymorph: RelationshipPolymorph): JoinFieldMappingI[] {
        const fields = this.relationshipFields().filter(field => field.deleted != 1 && field.sysdictionarydefinition_id == polymorph.lhs_sysdictionarydefinition_id);
        return this.mappedJoinItems().map(item => ({...item, fieldName: fields.find(field => field.sysdictionaryitem_id == item.itemId)?.map_to_fieldname ?? ''}));
    }

    /**
     * sets the field names of the join table columns on the module of an entry, an empty name removes the mapping
     * @param polymorph
     * @param mappings
     */
    private applyFieldMappings(polymorph: RelationshipPolymorph, mappings: JoinFieldMappingI[]): void {
        let fields = this.relationshipFields();
        for (const mapping of mappings) {
            const definitionId = polymorph.lhs_sysdictionarydefinition_id;
            if (mapping.fieldName) {
                const target = {itemId: mapping.itemId, definitionId, package: polymorph.package, version: polymorph.version};
                fields = this.dictionarymanager.setRelationshipFieldName(fields, this.relationship(), target, mapping.fieldName);
            } else {
                fields = this.dictionarymanager.removeRelationshipFields(fields, field => field.sysdictionaryitem_id == mapping.itemId && field.sysdictionarydefinition_id == definitionId);
            }
        }
        this.relationshipFields.set(fields);
    }

    /**
     * removes the field mappings of the module of an entry
     * @param polymorph
     */
    private removeFieldMappings(polymorph: RelationshipPolymorph): void {
        this.relationshipFields.set(this.dictionarymanager.removeRelationshipFields(this.relationshipFields(), field => field.sysdictionarydefinition_id == polymorph.lhs_sysdictionarydefinition_id));
    }
}
