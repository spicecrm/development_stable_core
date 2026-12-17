/**
 * @module ModuleManagementObjectives
 */

/**
 * the status of an objective plan
 */
export type ManagementObjectivePlanStatusT = 'draft' | 'agreed' | 'reviewed';

/**
 * the role the current user has on an objective plan
 */
export type ManagementObjectivePlanRoleT = 'manager' | 'employee' | 'planner' | 'hr' | 'none';

/**
 * the type of an objective
 */
export type ManagementObjectiveTypeT = 'quantity' | 'binary' | 'qualitative';

/**
 * an objective plan as the module routes return it
 */
export interface ManagementObjectivePlanI {
    id: string;
    name: string;
    parent_type: string;
    parent_id: string;
    parent_name?: string;
    date_start: string;
    date_end: string;
    plan_status: ManagementObjectivePlanStatusT;
    manager_id?: string;
    manager_name?: string;
    assigned_user_id?: string;
    total_achievement?: number | string;
    final_comment?: string;
    description?: string;
    date_agreed_manager?: string;
    date_closed?: string;
    copied_from_id?: string;
}

/**
 * an objective as the module routes return it
 */
export interface ManagementObjectiveI {
    id: string;
    name: string;
    description?: string;
    managementobjectiveplan_id: string;
    plan_parent_type?: string;
    parent_id?: string;
    parent_name?: string;
    category?: string;
    objective_type: ManagementObjectiveTypeT;
    target_direction?: string;
    target_value?: number | string;
    target_unit?: string;
    target_description?: string;
    weight?: number | string;
    actual_source?: string;
    actual_value?: number | string;
    actual_fulfilled?: string;
    actual_description?: string;
    achievement_calculated?: number | string;
    rating?: string;
    rating_overridden?: number | string | boolean;
    review_comment?: string;
    sequence?: number | string;
    date_entered?: string;
}

/**
 * an objective in a dialog, with its state of editing
 */
export interface ManagementObjectiveRowI extends ManagementObjectiveI {
    /**
     * true while the objective is not saved yet
     */
    isNew?: boolean;
    /**
     * the objective it contributes to, when that is a quantity: direction and unit are taken over from it
     */
    parentObjective?: ManagementObjectiveCandidateI;
    /**
     * true while the agreed description and the review comment are shown below the objective in the review
     */
    isExpanded?: boolean;
}

/**
 * a perspective of the balanced scorecard of a company code
 */
export interface ManagementObjectivePerspectiveI {
    value: string;
    label: string;
    icon: string | null;
}

/**
 * the objectives of a company code in one perspective of the balanced scorecard
 */
export interface ManagementObjectivePerspectiveGroupI<T extends ManagementObjectiveI = ManagementObjectiveRowI> {
    perspective: ManagementObjectivePerspectiveI;
    rows: T[];
}

/**
 * a company objective an objective can contribute to
 */
export interface ManagementObjectiveCandidateI {
    id: string;
    name: string;
    category?: string;
    objective_type: ManagementObjectiveTypeT;
    target_direction?: string;
    target_unit?: string;
    planId: string;
    planName: string;
}

/**
 * the company objectives an objective can contribute to, by plan and perspective
 */
export interface ManagementObjectiveCandidateGroupI {
    planName: string;
    categoryLabel: string;
    candidates: ManagementObjectiveCandidateI[];
}

/**
 * a level of the rating scale
 */
export interface ManagementObjectiveRatingLevelI {
    /**
     * the stored value of the level, e.g. '110'
     */
    value: string;
    /**
     * the value as number, the result of the level in %
     */
    percent: number;
    /**
     * the translated name of the level
     */
    label: string;
    /**
     * the position of the level on the scale, from 1
     */
    position: number;
    /**
     * the name and the result of the level, as tooltip
     */
    title: string;
}

/**
 * the result of calculating an objective
 */
export interface ManagementObjectiveCalculationI {
    achievement: number | null;
    rating: string | null;
}

/**
 * the value a date input emits: the formatted date when it is picked, a moment when it is typed
 */
export type ManagementObjectiveDateInputT = string | {format: (format: string) => string} | null;

/**
 * a transition of a status network as the status network button hands it to its status component
 */
export interface ManagementObjectiveStatusNetworkItemI {
    id: string;
    domain: string;
    status_from: string;
    status_to: string;
    action_label: string;
}
