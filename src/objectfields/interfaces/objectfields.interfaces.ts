/**
 * @module ObjectFields
 */

/**
 * the part of a user record a linked user field needs to display it as its parent object
 */
export interface UserLinkDataI {
    id: string;
    full_name?: string;
    user_name?: string;
    parent_type?: string;
    parent_id?: string;
    parent_name?: string;
}

/**
 * the record a linked user field displays: the user's parent object, or the user when it has none
 */
export interface UserLinkDisplayI {
    module: string;
    id: string;
    name: string;
}

/**
 * the data of a record a linked user field displays through a fieldset
 */
export interface UserLinkRecordDataI {
    id: string;
    [field: string]: unknown;
}

/**
 * a unit an iso duration field offers, by its ISO 8601 designator
 */
export interface IsoDurationUnitI {
    designator: 'D' | 'W' | 'M' | 'Y';
    singularLabel: string;
    pluralLabel: string;
}

/**
 * a value of the domain validation of a field with its label and color, for the enum badge and the enum bar
 */
export interface FieldEnumOptionI {
    value: string;
    label: string;
    color: string | null;
}

/**
 * a handler class a landing page can use, as listed by the backend
 */
export interface LandingPageHandlerOptionI {
    handlerclass: string;
    name: string;
}

/**
 * an AI entry agent a field of the domain aiagent_id can hold, e.g. the import agent of a knowledge book
 */
export interface AIAgentOptionI {
    /**
     * the prompt id of the agent, the value the record stores
     */
    id: string;
    /**
     * the prompt name of the agent
     */
    name: string;
    /**
     * the translated name of the agent
     */
    label: string;
    /**
     * what the agent does
     */
    description: string | null;
}

/**
 * one entry of a worklog field, the field stores its entries newest first
 */
export interface WorklogEntryI {
    /**
     * when the entry was written, in milliseconds
     */
    timestamp: number;
    /**
     * the login name of the user who wrote the entry
     */
    user_name: string;
    /**
     * the id of the user who wrote the entry
     */
    user_id: string;
    /**
     * the module of the user's parent object, e.g. Employees, when the user had one
     */
    parent_type?: string;
    /**
     * the id of the user's parent object
     */
    parent_id?: string;
    /**
     * the name shown as the author: the name of the user's parent object, otherwise the user's full name
     */
    author_name?: string;
    /**
     * the text of the entry
     */
    text: string;
}

/**
 * the record of a worklog author, e.g. the employee, for a model provider
 */
export interface WorklogAuthorModelI {
    /**
     * the module of the author's record
     */
    module: string;
    /**
     * the data of the author's record
     */
    data: Record<string, unknown>;
}

/**
 * a worklog entry the way the worklog field displays it
 */
export interface WorklogEntryDisplayI {
    /**
     * identifies the entry within the field
     */
    key: string;
    /**
     * the name shown as the author
     */
    authorName: string;
    /**
     * the module of the author's parent object, empty for an author without one
     */
    parentType: string;
    /**
     * the id of the author's parent object
     */
    parentId: string;
    /**
     * the author's record once it is loaded, shown with its full name as a link, null before or without one
     */
    authorModel: WorklogAuthorModelI | null;
    /**
     * the initials shown in the avatar
     */
    initials: string;
    /**
     * when the entry was written, in milliseconds
     */
    timestamp: number;
    /**
     * the lines of the text to show, cut when the entry is truncated
     */
    lines: string[];
    /**
     * whether the text is longer than shown
     */
    isTruncated: boolean;
    /**
     * whether the user expanded the entry
     */
    isExpanded: boolean;
    /**
     * whether the entry came in after the record was loaded
     */
    isNew: boolean;
}
