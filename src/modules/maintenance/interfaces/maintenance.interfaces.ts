/**
 * @module ModuleMaintenance
 */

/**
 * a maintenance task as the schedule route returns it, with the fields the caller reads
 */
export interface MaintenanceTaskI {
    /**
     * the id of the task
     */
    id: string;
    /**
     * its name, taken from the plan
     */
    name: string;
    /**
     * its status
     */
    status: string;
    /**
     * its due date and time, UTC
     */
    date_planned: string;
}

/**
 * a maintenance plan assigned to an asset or equipment, as the schedule modal offers it
 */
export interface MaintenancePlanOptionI {
    /**
     * the id of the plan
     */
    id: string;
    /**
     * its name
     */
    name: string;
}

/**
 * an assignment of a maintenance plan to an asset or equipment, as the related records route returns it
 */
export interface MaintenancePlanAssignmentRecordI {
    /**
     * the id of the plan
     */
    id: string;
    /**
     * the name of the plan
     */
    name: string;
    /**
     * the status of the assignment of the plan to the asset or equipment, only active assignments are offered
     */
    planassignment_status: string;
}

/**
 * a step of a maintenance task with its result, as the related records route returns it
 */
export interface MaintenanceTaskStepRecordI {
    /**
     * the id of the step
     */
    id: string;
    /**
     * what is to be done
     */
    name: string;
    /**
     * its position in the task
     */
    sequence: number;
    /**
     * how the step is done in detail
     */
    instructions: string;
    /**
     * the kind of result the step records: check, measurement, confirmation, text, attachment or counter_reading
     */
    step_type: string;
    /**
     * whether the step has to be answered before the task can be completed
     */
    is_required: boolean | number | string;
    /**
     * whether the step may be marked as not applicable
     */
    allow_not_applicable: boolean | number | string;
    /**
     * the unit of a measurement or counter reading
     */
    unit: string;
    /**
     * the lower limit of a measurement
     */
    min_value: number | string | null;
    /**
     * the upper limit of a measurement
     */
    max_value: number | string | null;
    /**
     * the result of a check or confirmation: ok, not_ok or na
     */
    result_check: string;
    /**
     * the value of a measurement or counter reading
     */
    result_value: number | string | null;
    /**
     * the result of a text step
     */
    result_text: string;
    /**
     * whether the result is not OK or out of range, set by the backend
     */
    is_finding: boolean | number | string;
    /**
     * the comment of the performer
     */
    comment: string;
    /**
     * the plan the step comes from, empty for a step added during the execution
     */
    maintenanceplan_id?: string;
    /**
     * the name of the plan the step comes from
     */
    maintenanceplan_name?: string;
}

/**
 * the completion check of a maintenance task as the completion check route returns it
 */
export interface MaintenanceCompletionCheckI {
    /**
     * the result proposed from the step results
     */
    proposedResult: string;
    /**
     * the labels of the completion rules not met, empty when the task can be completed
     */
    violations: string[];
    /**
     * the hours the task was in progress so far
     */
    workedHours: number;
    /**
     * the hours the task was paused so far
     */
    pausedHours: number;
    /**
     * the number of steps
     */
    steps: number;
    /**
     * the number of answered steps, not applicable included
     */
    answeredSteps: number;
    /**
     * the number of steps that are findings
     */
    findings: number;
}

/**
 * a lifecycle action of a maintenance task offered as a button
 */
export interface MaintenanceTaskActionI {
    /**
     * the action as the action route takes it
     */
    action: string;
    /**
     * the label of the button
     */
    label: string;
    /**
     * whether the action asks for a reason first
     */
    needsReason: boolean;
    /**
     * whether the action asks for a new due date first
     */
    needsDate: boolean;
    /**
     * the statuses of the task the action is offered in
     */
    statuses: string[];
}

/**
 * what the action modal of a maintenance task answers
 */
export interface MaintenanceTaskActionInputI {
    /**
     * the reason given
     */
    reason: string;
    /**
     * the new due date, UTC in database format, empty when the action takes none
     */
    date_planned: string;
}

/**
 * a step result that is a finding, for the findings summary
 */
export interface MaintenanceFindingI {
    /**
     * the id of the step
     */
    id: string;
    /**
     * the name of the step
     */
    name: string;
    /**
     * the comment of the performer on the finding
     */
    comment: string;
}

/**
 * the actionconfig of the lifecycle action button of a maintenance task
 */
export interface MaintenanceTaskActionButtonConfigI {
    /**
     * the lifecycle action the button runs, e.g. start or defer
     */
    action: string;
}

/**
 * what the completion modal hands back to complete a maintenance task
 */
export interface MaintenanceTaskCompletionInputI {
    /**
     * the result applied on completion
     */
    result: string;
    /**
     * the closing remark, empty for none
     */
    closing_remark: string;
    /**
     * the signature as png data url, empty when no sign-off was asked for
     */
    signature: string;
}

/**
 * a result offered in the completion modal
 */
export interface MaintenanceResultOptionI {
    /**
     * the stored value of the result
     */
    value: string;
    /**
     * the translated label
     */
    label: string;
    /**
     * whether the result is better than the proposed one and therefore not selectable
     */
    isDisabled: boolean;
}

/**
 * the steps of one plan of a combined maintenance task
 */
export interface MaintenanceStepGroupI {
    /**
     * the id of the plan, empty for the steps added during the execution
     */
    planId: string;
    /**
     * the name of the plan
     */
    planName: string;
    /**
     * the steps of the plan in their sequence
     */
    steps: MaintenanceTaskStepRecordI[];
    /**
     * how many of them have a result
     */
    answeredCount: number;
}

/**
 * an assignment of a further plan a combined maintenance task covers
 */
export interface MaintenanceCombinedAssignmentI {
    /**
     * the id of the assignment
     */
    id: string;
    /**
     * the plan of the assignment
     */
    maintenanceplan_id: string;
    /**
     * the name of the plan
     */
    maintenanceplan_name: string;
    /**
     * the next due date of the plan on the asset or equipment
     */
    next_date: string;
}

/**
 * a plan a maintenance task covers, as listed in its plans panel
 */
export interface MaintenanceTaskPlanI {
    /**
     * the id of the plan
     */
    planId: string;
    /**
     * the name of the plan
     */
    planName: string;
    /**
     * whether it is the plan the task was created for, not one combined into it
     */
    isLeading: boolean;
    /**
     * how many steps of the task come from the plan
     */
    stepCount: number;
    /**
     * the plan assignment, to split a combined plan off
     */
    assignmentId: string;
}

/**
 * the task created for a plan split off a combined maintenance task
 */
export interface MaintenanceSplitTaskI {
    /**
     * the id of the new task
     */
    id: string;
    /**
     * the name of the new task
     */
    name: string;
}

/**
 * a choice of the plan filter of the execution view
 */
export interface MaintenancePlanFilterOptionI {
    /**
     * the id of the plan, empty for all steps
     */
    value: string;
    /**
     * the plan name or all, with the answered and total steps
     */
    label: string;
}

/**
 * a reference file of a maintenance plan or plan step: a released document or an attached file
 */
export interface MaintenanceReferenceFileI {
    /**
     * the id of the document or the attachment
     */
    id: string;
    /**
     * the name of the document, empty for an attachment
     */
    name?: string;
    /**
     * the name of the file
     */
    filename: string;
    /**
     * the mime type of the file
     */
    mimeType: string;
}

/**
 * the reference files of a maintenance plan or plan step
 */
export interface MaintenanceReferenceFilesI {
    /**
     * the module of the record the files belong to, MaintenancePlans or MaintenancePlanSteps
     */
    module: string;
    /**
     * the id of the record the files belong to
     */
    parentId: string;
    /**
     * the linked documents with a released file
     */
    documents: MaintenanceReferenceFileI[];
    /**
     * the attached files
     */
    attachments: MaintenanceReferenceFileI[];
}

/**
 * the reference files of a maintenance task: of its plans and, by task step, of their plan steps
 */
export interface MaintenanceTaskReferenceFilesI {
    /**
     * the reference files of the plans of the task
     */
    plans: MaintenanceReferenceFilesI[];
    /**
     * the reference files by the id of the task step
     */
    steps: Record<string, MaintenanceReferenceFilesI>;
}

/**
 * a reference file as listed in the execution, with the record it belongs to
 */
export interface MaintenanceReferenceFileEntryI {
    /**
     * the document or the attachment
     */
    file: MaintenanceReferenceFileI;
    /**
     * true for a document, opened in its latest released revision
     */
    isDocument: boolean;
    /**
     * the module of the record an attachment belongs to
     */
    module: string;
    /**
     * the id of the record an attachment belongs to
     */
    parentId: string;
}

/**
 * a finding of a completed task that no completed follow-up task closed
 */
export interface MaintenanceParentFindingI {
    /**
     * the id of the task the finding was recorded in
     */
    taskId: string;
    /**
     * the name of the step with the finding
     */
    name: string;
    /**
     * the comment of the step, null without one
     */
    comment: string | null;
}

/**
 * the last completed task of an asset or equipment
 */
export interface MaintenanceParentLastTaskI {
    /**
     * the id of the task
     */
    id: string;
    /**
     * the name of the task
     */
    name: string;
    /**
     * the result of the task, null without one
     */
    result: string | null;
    /**
     * the names of the plans the task covered
     */
    plans: string[];
}

/**
 * the maintenance state of an asset or equipment
 */
export interface MaintenanceParentStateI {
    /**
     * the maintenance state: ok, due, overdue or out_of_service; null when not calculated yet
     */
    maintenanceState: string | null;
    /**
     * the day of the last maintenance, Y-m-d
     */
    lastMaintenanceDate: string | null;
    /**
     * the day of the next maintenance, Y-m-d
     */
    nextMaintenanceDate: string | null;
    /**
     * the last completed task, null without one
     */
    lastTask: MaintenanceParentLastTaskI | null;
    /**
     * the names of the plans due on the next maintenance date
     */
    nextPlans: string[];
    /**
     * the number of open findings
     */
    openFindings: number;
    /**
     * the latest open finding, null without one
     */
    latestFinding: MaintenanceParentFindingI | null;
}

/**
 * a child record of an asset or equipment with its maintenance state
 */
export interface MaintenanceParentChildI {
    /**
     * the id of the child record
     */
    id: string;
    /**
     * the module of the child record
     */
    module: string;
    /**
     * the name of the child record
     */
    name: string;
    /**
     * the maintenance state of the child record, null when not calculated
     */
    maintenanceState: string | null;
}

/**
 * the maintenance overview of an asset or equipment
 */
export interface MaintenanceParentOverviewI {
    /**
     * the maintenance state
     */
    state: MaintenanceParentStateI;
    /**
     * the child records with their maintenance state
     */
    children: MaintenanceParentChildI[];
}

/**
 * an output template of maintenance tasks as the backend lists it for a module
 */
export interface MaintenanceOutputTemplateI {
    /**
     * the id of the template
     */
    id: string;
    /**
     * the name of the template
     */
    name: string;
}

/**
 * the configuration of the execution view of a task
 */
export interface MaintenanceTaskExecutionConfigI {
    /**
     * shows the title and the other actions of the task also outside full screen, where the view has no record header
     */
    showheader?: boolean;
}

/**
 * a conflict of a scheduled task on the planner board: an overlapping task sharing an employee, an absence of one of its employees, or a slot outside the working time of one of them
 */
export interface MaintenancePlannerConflictI {
    /**
     * task, absence or workingtime
     */
    type: 'task' | 'absence' | 'workingtime';
    /**
     * the id of the other task, the absence or the employee
     */
    id: string;
    /**
     * the name of the other task, the type of the absence or the name of the employee
     */
    name: string;
}

/**
 * an employee working on a task as participant
 */
export interface MaintenancePlannerParticipantI {
    /**
     * the id of the employee
     */
    id: string;
    /**
     * the name of the employee
     */
    name: string;
}

/**
 * a maintenance task as the planner board shows it
 */
export interface MaintenancePlannerTaskI {
    /**
     * the id of the task
     */
    id: string;
    /**
     * the name of the task
     */
    name: string;
    /**
     * the number of the task
     */
    task_number: string;
    /**
     * the status of the task
     */
    status: string;
    /**
     * the priority of the task
     */
    priority: string | null;
    /**
     * internal or external
     */
    execution_type: string | null;
    /**
     * the maintenance type of the task
     */
    maintenance_type: string | null;
    /**
     * the module of the asset or equipment
     */
    parent_type: string;
    /**
     * the id of the asset or equipment
     */
    parent_id: string;
    /**
     * the name of the asset or equipment
     */
    parent_name: string | null;
    /**
     * the due date, UTC
     */
    date_planned: string | null;
    /**
     * the start of the slot, UTC
     */
    date_scheduled_start: string | null;
    /**
     * the end of the slot, UTC
     */
    date_scheduled_end: string | null;
    /**
     * the appointment with the provider of an external task, UTC
     */
    provider_appointment: string | null;
    /**
     * the reference of the provider for an external task
     */
    external_reference: string | null;
    /**
     * the planned duration in hours
     */
    planned_duration: number;
    /**
     * the module of the responsible resource
     */
    resource_type: string | null;
    /**
     * the id of the responsible resource
     */
    resource_id: string | null;
    /**
     * the name of the responsible resource
     */
    resource_name: string | null;
    /**
     * the participating employees
     */
    participants: MaintenancePlannerParticipantI[];
    /**
     * the conflicts of the slot
     */
    conflicts: MaintenancePlannerConflictI[];
}

/**
 * a working time slot of a day, H:i
 */
export interface MaintenancePlannerWorkingTimeI {
    /**
     * the start of the slot
     */
    start: string;
    /**
     * the end of the slot
     */
    end: string;
}

/**
 * the working time of an employee on one day as its service calendar states it
 */
export interface MaintenancePlannerAvailabilityI {
    /**
     * the working hours of the day
     */
    hours: number;
    /**
     * the working time slots of the day
     */
    times: MaintenancePlannerWorkingTimeI[];
    /**
     * why the day has no working time: holiday or non-working, null on a working day
     */
    reason: 'holiday' | 'non-working' | null;
}

/**
 * a resource of the planner board: an employee or a provider account
 */
export interface MaintenancePlannerLaneI {
    /**
     * the module of the resource
     */
    module: string;
    /**
     * the id of the resource
     */
    id: string;
    /**
     * the name of the resource
     */
    name: string;
    /**
     * the working time by day of an employee with a service calendar, null otherwise
     */
    availability: Record<string, MaintenancePlannerAvailabilityI> | null;
}

/**
 * an absence of an employee on the planner board
 */
export interface MaintenancePlannerAbsenceI {
    /**
     * the id of the absence
     */
    id: string;
    /**
     * the id of the absent employee
     */
    employeeId: string;
    /**
     * the type of the absence
     */
    type: string;
    /**
     * the first day, Y-m-d
     */
    date_start: string;
    /**
     * the last day, Y-m-d
     */
    date_end: string;
}

/**
 * the planner board of a period as the backend answers it
 */
export interface MaintenancePlannerBoardI {
    /**
     * the unscheduled tasks by due date
     */
    backlog: MaintenancePlannerTaskI[];
    /**
     * the scheduled tasks of the period
     */
    tasks: MaintenancePlannerTaskI[];
    /**
     * the resources and participating employees
     */
    lanes: MaintenancePlannerLaneI[];
    /**
     * the absences of the employees
     */
    absences: MaintenancePlannerAbsenceI[];
    /**
     * the values the board can be filtered by
     */
    filterOptions: MaintenancePlannerFilterOptionsI;
}

/**
 * a record the planner board can be filtered by
 */
export interface MaintenancePlannerFilterRecordI {
    /**
     * the id of the record
     */
    id: string;
    /**
     * the name of the record
     */
    name: string;
    /**
     * the company code of a location, taken from its assets
     */
    companyCodeId?: string | null;
}

/**
 * the values the planner board can be filtered by, taken from the open tasks
 */
export interface MaintenancePlannerFilterOptionsI {
    /**
     * the parent modules of the open tasks
     */
    parentTypes: string[];
    /**
     * the company codes of the assets with open tasks
     */
    companyCodes: MaintenancePlannerFilterRecordI[];
    /**
     * the locations of the assets with open tasks
     */
    locations: MaintenancePlannerFilterRecordI[];
}

/**
 * which tasks the planner board shows, each empty for all
 */
export interface MaintenancePlannerFilterI {
    /**
     * the module of the parents
     */
    parenttype: string;
    /**
     * the company code of the assets
     */
    companycode: string;
    /**
     * the location of the assets
     */
    location: string;
}

/**
 * a day column of the planner board
 */
export interface MaintenancePlannerDayI {
    /**
     * the day, Y-m-d in the time zone of the user
     */
    key: string;
    /**
     * the day of the month as the header shows it
     */
    label: string;
    /**
     * the weekday and date as its title
     */
    title: string;
    /**
     * whether it is today
     */
    isToday: boolean;
    /**
     * whether it is a saturday or sunday
     */
    isWeekend: boolean;
}

/**
 * a calendar week spanning day columns in the header of the planner board
 */
export interface MaintenancePlannerWeekI {
    /**
     * the year and number of the week
     */
    name: string;
    /**
     * the number of day columns of the week
     */
    span: number;
}

/**
 * a cell of a resource row of the planner board: one lane on one day, the drop target of a task
 */
export interface MaintenancePlannerCellI {
    /**
     * the lane of the cell
     */
    lane: MaintenancePlannerLaneI;
    /**
     * the day of the cell
     */
    day: MaintenancePlannerDayI;
    /**
     * the hours scheduled for the lane on the day
     */
    hours: number;
    /**
     * the working hours of the employee on the day, null when unknown
     */
    capacity: number | null;
    /**
     * the height of the load bar in percent of the cell
     */
    load: number;
    /**
     * whether more hours are scheduled than the employee works on the day
     */
    isOverloaded: boolean;
    /**
     * the type of the absence of the employee on the day as displayed, empty when present
     */
    absence: string;
    /**
     * whether the employee does not work on the day by its calendar: a holiday or a day without working time
     */
    isOff: boolean;
    /**
     * the working time of the day as its title, or why there is none
     */
    title: string;
    /**
     * the free working hours of the employee on the day, null when unknown
     */
    freeHours: number | null;
}

/**
 * a task row below a resource row of the planner board, its bar on the day of its slot
 */
export interface MaintenancePlannerTaskRowI {
    /**
     * the task
     */
    task: MaintenancePlannerTaskI;
    /**
     * the day of the slot or appointment, empty when it is not in the period
     */
    dayKey: string;
    /**
     * the time of the slot or appointment
     */
    time: string;
    /**
     * the hours of the slot
     */
    hours: number;
    /**
     * whether the employee of the lane only participates in the task
     */
    isSupport: boolean;
    /**
     * whether the bar can be dragged to another day or lane
     */
    isMovable: boolean;
}

/**
 * a resource row of the planner board with its cells, its task rows, its hours and its load
 */
export interface MaintenancePlannerRowI {
    /**
     * the lane of the row
     */
    lane: MaintenancePlannerLaneI;
    /**
     * the cells by day
     */
    cells: MaintenancePlannerCellI[];
    /**
     * the tasks of the lane in the period
     */
    tasks: MaintenancePlannerTaskRowI[];
    /**
     * the hours scheduled for the lane in the period
     */
    hours: number;
    /**
     * the working hours of the employee in the period, null when unknown
     */
    capacity: number | null;
    /**
     * the scheduled hours in percent of the working hours, null when unknown
     */
    intensity: number | null;
}

/**
 * what the drawer of the planner board offers for the selected task
 */
export interface MaintenancePlannerTaskDisplayI {
    /**
     * whether the task has a slot
     */
    isScheduled: boolean;
    /**
     * whether the task can be moved on the board
     */
    isMovable: boolean;
}

/**
 * the slot a task is scheduled into from the planner board, UTC dates in database format
 */
export interface MaintenancePlannerSlotI {
    /**
     * the start of the slot
     */
    date_scheduled_start: string;
    /**
     * the end of the slot, the start plus the planned duration when left out
     */
    date_scheduled_end?: string;
    /**
     * the module of the resource
     */
    resource_type: string;
    /**
     * the id of the resource
     */
    resource_id: string;
    /**
     * the start of the period of the board
     */
    period_start: string;
    /**
     * the end of the period of the board
     */
    period_end: string;
}

/**
 * a card of an unscheduled task in the tray of the planner board
 */
export interface MaintenancePlannerBacklogCardI {
    /**
     * the task
     */
    task: MaintenancePlannerTaskI;
    /**
     * the planned duration in hours
     */
    hours: number;
    /**
     * the due date as displayed, empty when there is none
     */
    due: string;
    /**
     * whether the due date has passed
     */
    isOverdue: boolean;
}

/**
 * the sort order of the unscheduled tasks in the tray of the planner board
 */
export type MaintenancePlannerBacklogSortT = 'due' | 'priority';

/**
 * a free slot of an employee suggested for a task by the planner
 */
export interface MaintenancePlannerSuggestionI {
    /**
     * the id of the employee
     */
    employeeId: string;
    /**
     * the name of the employee
     */
    employeeName: string;
    /**
     * the start of the slot, UTC
     */
    start: string;
    /**
     * the end of the slot, UTC
     */
    end: string;
}

/**
 * a suggested slot as the drawer of the planner board shows it
 */
export interface MaintenancePlannerSuggestionDisplayI {
    /**
     * the suggestion
     */
    suggestion: MaintenancePlannerSuggestionI;
    /**
     * the day and time of the slot in the time zone of the user
     */
    slot: string;
}

/**
 * a file attached to a maintenance task as the attachment list returns it
 */
export interface MaintenanceTaskAttachmentI {
    /**
     * the id of the attachment
     */
    id: string;
    /**
     * the mime type of the file
     */
    file_mime_type: string;
}
