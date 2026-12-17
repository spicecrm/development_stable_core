/**
 * @module ModuleManagementObjectives
 */
import {NgModule} from '@angular/core';
import {BrowserModule} from '@angular/platform-browser';
import {FormsModule} from '@angular/forms';
import {DragDropModule} from '@angular/cdk/drag-drop';

import {SystemComponents} from '../../systemcomponents/systemcomponents';
import {ObjectComponents} from '../../objectcomponents/objectcomponents';
import {ObjectFields} from '../../objectfields/objectfields';
import {DirectivesModule} from '../../directives/directives';

import {ManagementObjectivePlanPanel} from './components/managementobjectiveplanpanel';
import {ManagementObjectivePlanSetPanel} from './components/managementobjectiveplansetpanel';
import {ManagementObjectivePlanResultsPanel} from './components/managementobjectiveplanresultspanel';
import {ManagementObjectivePlanSetItem} from './components/managementobjectiveplansetitem';
import {ManagementObjectiveParentLookupModal} from './components/managementobjectiveparentlookupmodal';
import {ManagementObjectivePlanCompleteModal} from './components/managementobjectiveplancompletemodal';
import {ManagementObjectivePlanReviewItem} from './components/managementobjectiveplanreviewitem';
import {ManagementObjectivePlanCreateModal} from './components/managementobjectiveplancreatemodal';
import {ManagementObjectivePerspectiveHeader} from './components/managementobjectiveperspectiveheader';
import {ManagementObjectiveCompanyScorecard} from './components/managementobjectivecompanyscorecard';
import {ManagementObjectiveStencil} from './components/managementobjectivestencil';
import {ManagementObjectivePlanCreateButton} from './actions/managementobjectiveplancreatebutton';
import {ManagementObjectivePlanCompleteButton} from './actions/managementobjectiveplancompletebutton';

/**
 * objective plans of company codes and employees: the panel to set, agree and review the objectives of a plan, the dialogs to rate them and complete the review, and the actions to rate, start and complete the review and create the next plan
 */
@NgModule({
    imports: [
        BrowserModule,
        FormsModule,
        DragDropModule,
        SystemComponents,
        ObjectComponents,
        ObjectFields,
        DirectivesModule,
    ],
    declarations: [
        ManagementObjectivePlanPanel,
        ManagementObjectivePlanSetPanel,
        ManagementObjectivePlanResultsPanel,
        ManagementObjectivePlanSetItem,
        ManagementObjectiveParentLookupModal,
        ManagementObjectivePlanCompleteModal,
        ManagementObjectivePlanReviewItem,
        ManagementObjectivePlanCreateModal,
        ManagementObjectivePlanCreateButton,
        ManagementObjectivePlanCompleteButton,
        ManagementObjectivePerspectiveHeader,
        ManagementObjectiveCompanyScorecard,
        ManagementObjectiveStencil,
    ],
})
export class ModuleManagementObjectives {
}
