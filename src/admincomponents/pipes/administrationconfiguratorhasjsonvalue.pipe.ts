/**
 * @module AdminComponentsModule
 */
import {Pipe, PipeTransform} from '@angular/core';

/**
 * whether a json field holds a config, an empty object or list counts as none
 */
@Pipe({
    name: 'administrationConfiguratorHasJsonValue',
    standalone: false
})
export class AdministrationConfiguratorHasJsonValuePipe implements PipeTransform {

    /**
     * whether the json string is neither empty nor an empty object or list
     * @param json
     */
    public transform(json: string): boolean {
        return !!json && !['{}', '[]'].includes(json.replace(/\s/g, ''));
    }
}
