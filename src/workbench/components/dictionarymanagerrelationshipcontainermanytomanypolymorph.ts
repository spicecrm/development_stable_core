/**
 * @module WorkbenchModule
 */
import {Component, computed, inject, input, linkedSignal, model} from '@angular/core';
import {modal} from '../../services/modal.service';
import {dictionarymanager} from '../services/dictionarymanager.service';
import {
    DictionaryDefinition,
    DictionaryItem,
    JoinFieldMappingI,
    Relationship,
    RelationshipField,
    RelationshipPolymorph
} from "../interfaces/dictionarymanager.interfaces";

/**
 * edits a many to many polymorph relationship: the left side, the join table with its key and module columns and the modules that can be linked
 */
@Component({
    selector: 'dictionary-manager-relationship-container-manytomanypolymorph',
    templateUrl: '../templates/dictionarymanagerrelationshipcontainermanytomanypolymorph.html',
    standalone: false
})
export class DictionaryManagerRelationshipContainerManyToManyPolymorph {
    /**
     * the relationship being edited
     */
    public relationship = input.required<Relationship>();

    /**
     * disables all inputs
     */
    public readonly = input<boolean>(false);

    /**
     * the polymorph entries, one per module that can be linked
     */
    public relationshipPolymorphs = model<RelationshipPolymorph[]>([]);

    /**
     * the mappings of join table columns onto fields of the records of each side
     */
    public relationshipFields = model<RelationshipField[]>([]);

    /**
     * the dictionary manager service
     */
    public dictionarymanager = inject(dictionarymanager);

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the id of the join table definition
     */
    public joinDefinitionId = linkedSignal<string>(() => this.relationship().join_sysdictionarydefinition_id);

    /**
     * the items of the left side definition
     */
    public lhsItems = computed<DictionaryItem[]>(() => this.dictionarymanager.getDictionaryDefinitionItems(this.relationship().lhs_sysdictionarydefinition_id));

    /**
     * the items of the join table
     */
    public joinItems = computed<DictionaryItem[]>(() => this.joinDefinitionId() ? this.dictionarymanager.getDictionaryDefinitionItems(this.joinDefinitionId()) : []);

    /**
     * the relationship and metadata definitions that can serve as join table, sorted by name
     */
    public joinDefinitions = computed<DictionaryDefinition[]>(() => this.dictionarymanager.dictionarydefinitions
        .filter(d => d.sysdictionary_type == 'relationship' || d.sysdictionary_type == 'metadata')
        .sort((a, b) => a.name.localeCompare(b.name)));

    /**
     * builds the relationship name of a new polymorph entry from the relationship name and the table of the module
     */
    public buildPolymorphName = (polymorph: RelationshipPolymorph): string => {
        const tablename = this.dictionarymanager.dictionarydefinitions.find(d => d.id == polymorph.lhs_sysdictionarydefinition_id)?.tablename;
        return `${this.relationship().relationship_name}_${tablename}`;
    };

    /**
     * sets the join table and clears its key and module columns when it changes
     * @param definitionId
     */
    public setJoinDefinition(definitionId: string): void {
        if (definitionId == this.joinDefinitionId()) return;

        const relationship = this.relationship();
        relationship.join_sysdictionarydefinition_id = definitionId;
        relationship.join_lhs_sysdictionaryitem_id = null;
        relationship.join_rhs_sysdictionaryitem_id = null;
        relationship.relationship_role_column = null;
        this.joinDefinitionId.set(definitionId);
    }

    /**
     * the mapped join table columns with the field name they take on the records of the left side
     */
    public mappingRows = computed<JoinFieldMappingI[]>(() => {
        const leftDefinitionId = this.relationship().lhs_sysdictionarydefinition_id;
        const fields = this.relationshipFields().filter(field => field.deleted != 1);
        return [...new Set(fields.map(field => field.sysdictionaryitem_id))].map(itemId => ({
            itemId,
            itemName: this.joinItems().find(item => item.id == itemId)?.name ?? itemId,
            fieldName: fields.find(field => field.sysdictionaryitem_id == itemId && field.sysdictionarydefinition_id == leftDefinitionId)?.map_to_fieldname ?? ''
        }));
    });

    /**
     * asks for a join table column that is not mapped yet and adds it with an empty field name on the left side
     */
    public addFieldMapping(): void {
        const relationship = this.relationship();
        const reserved = [relationship.join_lhs_sysdictionaryitem_id, relationship.join_rhs_sysdictionaryitem_id, relationship.relationship_role_column];
        const mapped = this.mappingRows().map(row => row.itemId);
        const options = this.joinItems()
            .filter(item => !['id', 'deleted'].includes(item.name) && !reserved.includes(item.id) && !mapped.includes(item.id))
            .map(item => ({value: item.id, display: item.name}));

        this.modal.prompt('input', 'LBL_MAKE_SELECTION', 'LBL_DICTIONARYITEM', 'default', undefined, options).subscribe((itemId: string) => {
            if (itemId) this.setFieldName(itemId, '');
        });
    }

    /**
     * sets the field name a join table column takes on the records of the left side
     * @param itemId
     * @param fieldName
     */
    public setFieldName(itemId: string, fieldName: string): void {
        const relationship = this.relationship();
        const target = {itemId, definitionId: relationship.lhs_sysdictionarydefinition_id, package: relationship.package, version: relationship.version};
        this.relationshipFields.set(this.dictionarymanager.setRelationshipFieldName(this.relationshipFields(), relationship, target, fieldName));
    }

    /**
     * removes the mapping of a join table column on the left side and on every polymorph module
     * @param itemId
     */
    public deleteFieldMapping(itemId: string): void {
        this.relationshipFields.set(this.dictionarymanager.removeRelationshipFields(this.relationshipFields(), field => field.sysdictionaryitem_id == itemId));
    }
}
