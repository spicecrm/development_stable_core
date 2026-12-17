/**
 * @module AdminComponentsModule
 */
import {inject, Pipe, PipeTransform} from '@angular/core';
import {administrationconfigurator} from '../services/administrationconfigurator.service';
import {AdministrationConfiguratorFieldI} from '../interfaces/admincomponents.interfaces';
import {ObjectJsonSchemaDefinitionI} from '../../services/interfaces.service';

/**
 * the json schema a json field of an entry is edited with, undefined when there is none
 */
@Pipe({
    name: 'administrationConfiguratorJsonSchema',
    standalone: false
})
export class AdministrationConfiguratorJsonSchemaPipe implements PipeTransform {

    /**
     * the configurator holding the json schemas
     */
    private administrationconfigurator = inject(administrationconfigurator);

    /**
     * the schema with the id the column named in the jsonschemafield of the field holds, or the fixed jsonschema of the field
     * @param field
     * @param schemaFieldValue the value of the column named in the jsonschemafield of the field
     */
    public transform(field: AdministrationConfiguratorFieldI, schemaFieldValue: unknown): ObjectJsonSchemaDefinitionI | undefined {
        return this.administrationconfigurator.getEntryJsonSchema(field, schemaFieldValue);
    }
}
