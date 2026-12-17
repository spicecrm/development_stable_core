/**
 * @module AdminComponentsModule
 */
import {
  Component, ComponentRef, inject,
  Input,
  ChangeDetectionStrategy
} from '@angular/core';
import {language} from '../../services/language.service';
import {helper} from '../../services/helper.service';
import {administrationconfigurator} from '../services/administrationconfigurator.service';
import {AdministrationConfiguratorFieldAttributeT, AdministrationConfiguratorFieldI} from '../interfaces/admincomponents.interfaces';

declare var moment: any;

@Component({
    selector: 'administration-configurator-item-modal',
    templateUrl: '../../admincomponents/templates/administrationconfiguratoritemmodal.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationConfiguratorItemModal {

    @Input() public fields: any[] = [];
    @Input() public entry: any = {};

    /**
     * the reference of the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the configurator holding the entries
     */
    public administrationconfigurator = inject(administrationconfigurator);

    /**
     * translates the labels
     */
    public language = inject(language);

    /**
     * asks for the delete confirmation
     */
    public helper = inject(helper);

    public setEditMode() {
        this.administrationconfigurator.setEditMode(this.entry.id);
    }

    public isEditMode(field = null) {
        if (!field) {
            return this.administrationconfigurator.isEditMode(this.entry.id);
        } else {
            return !field.readonly && !this.hasFieldAttribute(field, 'readonly') && this.administrationconfigurator.isEditMode(this.entry.id);
        }
    }

    public setViewMode() {
        this.administrationconfigurator.cancelEditMode(this.entry.id);
    }

    get canSave() {
        return this.administrationconfigurator.canSave(this.entry.id) && this.areRequiredFieldsFilled();
    }

    private areRequiredFieldsFilled(): boolean {
        return this.fields.every(field => {
            if (this.isFieldRequired(field)) {
                const value = this.entry.data[field.name];
                return value !== undefined && value !== null && value !== '';
            }
            return true;
        });
    }

    public save() {
        this.administrationconfigurator.saveEntry(this.entry.id).subscribe({
            next: () => {
                this.self.destroy();
            }
        });
    }

    public delete() {
        this.helper.confirm(this.language.getLabel('MSG_DELETE_RECORD'), this.language.getLabel('MSG_DELETE_RECORD', 'long'))
            .subscribe(answer => {
                if (answer) {
                    this.administrationconfigurator.deleteEntry(this.entry.id);
                }
            });
    }

    public copy(id) {
        this.administrationconfigurator.copy(id);
    }

    public getJSON(value) {
        try {
            let object = JSON.parse(value);
            return JSON.stringify(object, null, 2);
        } catch (e) {
            return value;
        }
    }

    public getForeignName(fieldname){
        if(!this.entry.data[fieldname]) return this.entry.data[fieldname];
        let options = this.getForeignKeys(fieldname);
        let option = options.find(o => o.value == this.entry.data[fieldname]);
        return option ? option.display : this.entry.data[fieldname];
    }

    public getForeignKeys(fieldname){
        return this.administrationconfigurator.foreignkeys[fieldname].sort((a, b) => a.display.localeCompare(b.display));
    }

    /**
     * formats a date object so it is proper from a moment
     * @param dateObject
     */
    public setFormattedDate(fieldname, dateObject){
        if(!dateObject || (dateObject && !dateObject.isValid())) {
            this.entry.data[fieldname] = '';
        }
        this.setFieldValue(fieldname, dateObject.format('YYYY-MM-DD'));
    }

    /**
     * sets the value of a field and runs the edit rules reading it
     * @param fieldName
     * @param value
     */
    public setFieldValue(fieldName: string, value: unknown): void {
        this.administrationconfigurator.setFieldValue(this.entry, fieldName, value);
    }

    /**
     * whether the edit rules holding for the entry set an attribute of a field
     * @param field
     * @param attribute
     */
    public hasFieldAttribute(field: AdministrationConfiguratorFieldI, attribute: AdministrationConfiguratorFieldAttributeT): boolean {
        return this.administrationconfigurator.hasFieldAttribute(this.entry.id, field.name, attribute);
    }

    public close(){
        this.administrationconfigurator.cancelEditMode(this.entry.id);
        this.self.destroy();
    }

    /**
     * whether a field must have a value, by its config or by an edit rule
     * @param field
     */
    public isFieldRequired(field: AdministrationConfiguratorFieldI): boolean {
        return field.required === true || this.hasFieldAttribute(field, 'required');
    }

}
