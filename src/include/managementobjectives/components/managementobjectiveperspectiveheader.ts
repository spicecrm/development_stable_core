/**
 * @module ModuleManagementObjectives
 */
import {Component, input} from '@angular/core';
import {ManagementObjectivePerspectiveI} from '../interfaces/managementobjectives.interfaces';

/**
 * the heading of a perspective of the balanced scorecard: icon, name and projected actions on the right
 */
@Component({
    selector: 'management-objective-perspective-header',
    templateUrl: '../templates/managementobjectiveperspectiveheader.html',
    standalone: false
})
export class ManagementObjectivePerspectiveHeader {

    /**
     * the perspective
     */
    public perspective = input.required<ManagementObjectivePerspectiveI>();
}
