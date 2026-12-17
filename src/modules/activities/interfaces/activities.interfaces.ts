/**
 * @module ModuleActivities
 */

/**
 * the AI summary of the activity history of a record
 */
export interface ActivitiesAISummaryI {
    /**
     * the summary text
     */
    summary: string;
    /**
     * the number of activities the summary was written from
     */
    itemcount: number;
    /**
     * the number of activities the record has in total
     */
    totalcount: number;
}

/**
 * the due bucket of an assistant item in the time zone of the user
 */
export type ActivityAssistantDueT = 'overdue' | 'today' | 'tomorrow' | 'later' | 'none';

/**
 * the role of the user in an assistant item
 */
export type ActivityAssistantRoleT = 'owner' | 'participant';

/**
 * an open activity of the user in the Activity Assistant
 */
export interface ActivityAssistantItemI {
    /**
     * the id of the record
     */
    id: string;
    /**
     * the module of the record
     */
    module: string;
    /**
     * the start in UTC ISO format, null when the record has none
     */
    date_start: string | null;
    /**
     * the end or due date in UTC ISO format, null when the record has none
     */
    date_end: string | null;
    /**
     * the due bucket the item is listed in
     */
    due: ActivityAssistantDueT;
    /**
     * the role of the user
     */
    role: ActivityAssistantRoleT;
    /**
     * the participants of the activity
     */
    participants: ActivityAssistantParticipantI[];
    /**
     * the modules of the records the activity belongs to, each once
     */
    parentmodules: string[];
    /**
     * the record as returned by the module endpoints
     */
    data: Record<string, unknown>;
}

/**
 * a participant of an assistant item
 */
export interface ActivityAssistantParticipantI {
    /**
     * the id of the user of the participating employee
     */
    user_id: string;
    /**
     * the name of the user
     */
    name: string;
}

/**
 * a value of an aggregate of the aggregates panel
 */
export interface ActivityAssistantAggregateBucketI {
    /**
     * the value, e.g. a module or a due bucket
     */
    key: string;
    /**
     * the number of items with the value
     */
    doc_count: number;
    /**
     * the value as shown in the panel
     */
    displayName: string;
    /**
     * the value encoded as the panel sends it back when it is selected
     */
    aggdata: string;
}

/**
 * an aggregate of the aggregates panel with its values
 */
export interface ActivityAssistantAggregateI {
    /**
     * the values with their counts
     */
    buckets: ActivityAssistantAggregateBucketI[];
}

/**
 * the response of the assistant items endpoint
 */
export interface ActivityAssistantResponseI {
    /**
     * the number of items matching the selection
     */
    total: number;
    /**
     * the items matching the selection
     */
    items: ActivityAssistantItemI[];
    /**
     * the aggregates of the panel per facet, each counted with the selection of the other facets
     */
    aggregations: Record<ActivityAssistantFacetT, ActivityAssistantAggregateI>;
}

/**
 * the values selected in the filter panel, the values of one facet combined with or, the facets with and
 */
export interface ActivityAssistantSelectionI {
    /**
     * the selected modules
     */
    modules: string[];
    /**
     * the selected due buckets
     */
    due: ActivityAssistantDueT[];
    /**
     * the selected modules of the parent records, or none for items without parent
     */
    parents: string[];
    /**
     * the selected roles
     */
    roles: ActivityAssistantRoleT[];
}

/**
 * a facet of the filter panel
 */
export type ActivityAssistantFacetT = keyof ActivityAssistantSelectionI;

/**
 * a group of the assistant list
 */
export interface ActivityAssistantGroupI {
    /**
     * the due bucket of the group
     */
    due: ActivityAssistantDueT;
    /**
     * the label of the group
     */
    label: string;
    /**
     * the items of the group
     */
    items: ActivityAssistantItemI[];
}

/**
 * the load of one day of the week, durations in seconds
 */
export interface ActivityAssistantDayI {
    /**
     * the day as Y-m-d
     */
    date: string;
    /**
     * the seconds booked by activities
     */
    booked: number;
    /**
     * the number of activities booked
     */
    appointments: number;
    /**
     * the working seconds of the service calendar
     */
    scheduled: number;
    /**
     * the working seconds lost to an absence
     */
    absent: number;
    /**
     * the working seconds available
     */
    capacity: number;
    /**
     * the type of the absence, null when the user is present
     */
    absence: string | null;
}

/**
 * the load of a week from Monday to Friday, durations in seconds
 */
export interface ActivityAssistantWeekI {
    /**
     * the ISO week number
     */
    week: number;
    /**
     * the days Monday to Friday
     */
    days: ActivityAssistantDayI[];
    /**
     * the seconds booked in the week
     */
    booked: number;
    /**
     * the working seconds available in the week
     */
    capacity: number;
    /**
     * the working seconds of the service calendar in the week
     */
    scheduled: number;
    /**
     * the working seconds lost to absences in the week
     */
    absent: number;
}

/**
 * a day of the weekly load prepared for display
 */
export interface ActivityAssistantDayViewI {
    /**
     * the day as Y-m-d
     */
    date: string;
    /**
     * the short weekday and date, e.g. Mo 30.11.
     */
    label: string;
    /**
     * the hours booked
     */
    booked: number;
    /**
     * the hours available
     */
    capacity: number;
    /**
     * the share of the capacity booked in percent, at most 100 for the bar
     */
    percent: number;
    /**
     * the number of activities booked
     */
    appointments: number;
    /**
     * the label of the activities, singular for one activity
     */
    activityLabel: string;
    /**
     * the label of the activities booked on a day of absence, singular for one activity
     */
    absenceActivityLabel: string;
    /**
     * whether more than 75 % of the capacity is booked
     */
    isHigh: boolean;
    /**
     * whether more than the capacity is booked
     */
    isOverbooked: boolean;
    /**
     * whether the day is today
     */
    isToday: boolean;
    /**
     * the working schedule and the absence of the day, shown as tooltip
     */
    tooltip: string;
    /**
     * the display value of the absence type, null when the user is present
     */
    absence: string | null;
}

/**
 * the component config of the detail panel of the Activity Assistant for a module: either a component rendering the complete panel, or the header fieldset, the actionset and the componentset of a record panel
 */
export interface ActivityAssistantDetailConfigI {
    component?: string;
    headerfieldset?: string;
    actionset?: string;
    componentset?: string;
}
