/**
 * @module ModuleMaintenance
 */
import {CommonModule} from '@angular/common';
import {FormsModule} from '@angular/forms';
import {NgModule} from '@angular/core';
import {DragDropModule} from '@angular/cdk/drag-drop';

import {SystemComponents} from '../../systemcomponents/systemcomponents';
import {DirectivesModule} from '../../directives/directives';

import {MaintenanceScheduleTaskModal} from './components/maintenancescheduletaskmodal';
import {MaintenanceScheduleTaskButton} from './actions/maintenancescheduletaskbutton';
import {MaintenanceTaskActionButton} from './actions/maintenancetaskactionbutton';
import {MaintenanceRecordCorrectiveButton} from './actions/maintenancerecordcorrectivebutton';
import {MaintenanceProtocolPreviewButton} from './actions/maintenanceprotocolpreviewbutton';
import {MaintenanceTaskActionModal} from './components/maintenancetaskactionmodal';
import {MaintenanceTaskCompletionModal} from './components/maintenancetaskcompletionmodal';
import {MaintenanceTaskExecution} from './components/maintenancetaskexecution';
import {MaintenanceTaskExecutionStep} from './components/maintenancetaskexecutionstep';
import {MaintenanceTaskPlansPanel} from './components/maintenancetaskplanspanel';
import {MaintenanceReferenceFiles} from './components/maintenancereferencefiles';
import {MaintenanceParentStatus} from './components/maintenanceparentstatus';
import {MaintenancePlannerBoard} from './components/maintenanceplannerboard';
import {MaintenancePlannerTaskDetails} from './components/maintenanceplannertaskdetails';
import {MaintenanceTaskStepsPanel} from './components/maintenancetaskstepspanel';
import {ObjectFields} from '../../objectfields/objectfields';
import {ObjectComponents} from '../../objectcomponents/objectcomponents';

@NgModule({
    imports: [
        CommonModule,
        FormsModule,
        SystemComponents,
        DirectivesModule,
        ObjectFields,
        ObjectComponents,
        DragDropModule
    ],
    declarations: [
        MaintenanceScheduleTaskModal,
        MaintenanceScheduleTaskButton,
        MaintenanceTaskActionButton,
        MaintenanceRecordCorrectiveButton,
        MaintenanceProtocolPreviewButton,
        MaintenanceTaskActionModal,
        MaintenanceTaskCompletionModal,
        MaintenanceTaskExecution,
        MaintenanceTaskExecutionStep,
        MaintenanceTaskPlansPanel,
        MaintenanceTaskStepsPanel,
        MaintenanceReferenceFiles,
        MaintenanceParentStatus,
        MaintenancePlannerBoard,
        MaintenancePlannerTaskDetails
    ]
})
export class ModuleMaintenance {}
