/**
 * @module ModuleManagementObjectives
 */
import {Component} from '@angular/core';

/**
 * placeholder tiles shown while objectives load, shaped like the objective tiles
 */
@Component({
    selector: 'management-objective-stencil',
    templateUrl: '../templates/managementobjectivestencil.html',
    standalone: false
})
export class ManagementObjectiveStencil {

    /**
     * the placeholder tiles to render
     */
    public stencils: number[] = [0, 1, 2];
}
