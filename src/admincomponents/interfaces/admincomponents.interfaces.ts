import {ImageSurface} from '../../systemcomponents/interfaces/systemcomponents.interfaces';

/**
 * two factory authentication config object
 */
export interface AdminConfig2FAI {
    twoFactorAuthMethod: 'sms' | 'one_time_password' | 'email' | 'user_defined';
    trustDeviceDays: string;
    smsMailboxId: string;
    emailMailboxId: string;
    smsTemplateId: string;
    emailTemplateId: string;
    requireOn: 'always' | 'device_change' | '';
}

/**
 * key facts about the database server the backend is connected to
 */
export interface SystemStatsDatabaseDetailsI {
    engine: string;
    version: string;
    name: string;
    host: string;
    charset: string;
}

/**
 * the health of one storage layer as reported by its health check
 */
export interface SystemStatsHealthI {
    status: 'green' | 'yellow' | 'red';
    errors: string[];
    warnings: string[];
}

/**
 * key facts about the search engine cluster the backend is connected to
 */
export interface SystemStatsSearchEngineDetailsI {
    name: string;
    node: string;
    type: string;
    version: string;
    server: string;
    prefix: string;
    health: SystemStatsHealthI;
}

/**
 * key facts about the data stream the uploaded files are handled by
 */
export interface SystemStatsStreamDetailsI {
    name: string;
    class: string;
    path: string;
    health: SystemStatsHealthI;
}

/**
 * record count and size of one database table
 */
export interface SystemStatsTableI {
    name: string;
    records: number;
    size: number;
}

/**
 * document count and store size of one search engine index
 */
export interface SystemStatsElasticEntryI {
    docs: {count: number};
    store: {size_in_bytes: number};
}

/**
 * the search engine index statistics, aggregated over all indices and per index
 */
export interface SystemStatsElasticI {
    _prefix: string;
    _all: {[type in 'total'|'primaries']: SystemStatsElasticEntryI};
    indices: {[index: string]: {[type in 'total'|'primaries']: SystemStatsElasticEntryI}};
}

/**
 * the storage statistics of the system as returned by configuration/systemstats
 */
export interface SystemStatsI {
    database: SystemStatsTableI[];
    elastic: SystemStatsElasticI;
    uploadfiles: {count: number, size: number};
    databasedetails: SystemStatsDatabaseDetailsI;
    searchenginedetails: SystemStatsSearchEngineDetailsI;
    streamdetails: SystemStatsStreamDetailsI;
}

/**
 * the columns the system stats details table can be sorted by
 */
export type SystemStatsSortColumnI = 'name' | 'records' | 'size' | 'indexedrecords' | 'indexsize';

/**
 * which of the fts indexes are deleted, as confirmed in the delete indexes modal
 */
export interface FTSDeleteIndexesI {
    deletemoduleindexes: boolean;
    deleteattachmentsindex: boolean;
}

/**
 * the system-wide secrets vault break glass recovery key's authenticator metadata
 */
export interface BreakGlassMetadataI {
    name: string;
    icon_light: string;
    icon_dark: string;
}


/**
 * an admin component of the admin navigation, rendered in the content area of the administration
 */
export interface AdministrationNavigationComponentI {
    /** the id of the admin component, missing for the home screen */
    id?: string;
    /** the component action of the admin component, used in the route admin/:componentAction */
    adminaction?: string;
    /** the name of the angular component rendered */
    component: string;
    /** the decoded component config passed on to the rendered component */
    componentconfig: {[key: string]: unknown};
    /** the label key of the admin component */
    admin_label?: string;
    /** the markdown documentation of the admin component */
    readme?: string;
}

/**
 * one image of the corporate identity, as the CI manager renders it
 */
export interface CiImageVariantI {
    /** the key the image is stored under in the system assets */
    assetKey: string;
    /** the label of the variant, set only where a row holds more than one */
    label?: string;
    /** the surface the variant is shown on, so preview and cropper render on it, left out where a row holds only one variant */
    surface?: ImageSurface;
}

/**
 * a row of the image section of the CI manager, holding a light variant and, where an installation can set one, a dark variant beside it
 */
export interface CiImageRowI {
    /** the label key of the image */
    label: string;
    /** the variants rendered next to each other */
    variants: CiImageVariantI[];
}

/**
 * an entry of the schema list of the json schema manager
 */
export interface AdministrationJsonSchemaOptionI {
    /** the id of the schema */
    id: string;
    /** the name shown in the list */
    display: string;
}

/**
 * a json schema as the json schema manager lists and edits it, from the global or the custom json schemas table
 */
export interface AdministrationJsonSchemaI {
    /** the id of the schema */
    id: string;
    /** the name the schema is listed under */
    label: string;
    /** the schema itself as json string */
    schema_definition: string;
    /** the table the schema is stored in */
    table: 'sysjsonschemas' | 'syscustomjsonschemas';
    /** the package the schema is shipped with */
    package?: string;
    /** the version the schema is shipped with */
    version?: string;
    /** whether the schema is not saved yet */
    isNew?: boolean;
}

/**
 * the entries of the dialog creating a json schema
 */
export interface AdministrationJsonSchemaNewI {
    /** the name the schema is listed under */
    label: string;
    /** the table the schema is stored in */
    table: AdministrationJsonSchemaI['table'];
    /** the package the schema is shipped with */
    package: string;
    /** the version the schema is shipped with */
    version: string;
}

/**
 * an option of an enum field of the administration configurator
 */
export interface AdministrationConfiguratorFieldOptionI {
    /** the stored value */
    value: string;
    /** the label key shown for the value */
    label: string;
}

/**
 * the input types a field of the administration configurator can be edited with
 */
export type AdministrationConfiguratorFieldTypeT = 'string' | 'json' | 'css' | 'text' | 'label' | 'date' | 'module' | 'fieldname' | 'fieldset' | 'filter' | 'componentset' | 'companycode' | 'bool' | 'boolean' | 'foreign' | 'role' | 'dictionary' | 'version' | 'package' | 'country' | 'number' | 'enum' | 'color' | 'jsonschema' | 'jsonschemaid';

/**
 * the table a foreign field of the administration configurator takes its values from
 */
export interface AdministrationConfiguratorForeignI {
    /** the table holding the values */
    dictionary: string;
    /** the column stored as value */
    value: string;
    /** the column shown for a value */
    display: string;
}

/**
 * a field of the administration configurator as its component config defines it
 */
export interface AdministrationConfiguratorFieldI {
    /** the column of the table */
    name: string;
    /** the input the field is edited with */
    type?: AdministrationConfiguratorFieldTypeT | string;
    /** whether the field is not shown */
    hidden?: boolean;
    /** whether the field is only shown in the detail modal, not in the list */
    detailonly?: boolean;
    /** whether the field can't be edited */
    readonly?: boolean;
    /** whether the field must have a value to save */
    required?: boolean;
    /** for a fieldname field: the field holding the module the field names belong to */
    modulefield?: string;
    /** for a foreign field: the table it takes its values from */
    foreign?: AdministrationConfiguratorForeignI;
    /** for a json field: the id of the json schema it is edited with */
    jsonschema?: string;
    /** for a json field: the field holding the id of the json schema it is edited with */
    jsonschemafield?: string;
    /** for an enum field: the values it may take, a json string until the configurator parsed it */
    options?: AdministrationConfiguratorFieldOptionI[] | string;
}

/**
 * the component config of the administration configurator
 */
export interface AdministrationConfiguratorConfigI {
    /** the table the configurator edits */
    dictionary?: string;
    /** the fields of the table it shows */
    fields?: AdministrationConfiguratorFieldI[];
    /** the load tasks reloaded after a save */
    reloadTaskItems?: string[];
    /** the rules run while an entry is edited */
    editrules?: AdministrationConfiguratorEditRuleI[];
}

/**
 * a column of a database table as the dictionary columns route reports it
 */
export interface AdministrationConfiguratorColumnI {
    /** the column name */
    name: string;
    /** the database type of the column */
    type?: string;
}

/**
 * a reload task as the config component lists it
 */
export interface AdministrationConfiguratorReloadTaskRowI {
    /** the name of the load task item */
    task: string;
    /** whether the name is no load task item */
    isUnknown: boolean;
    /** the names the row may select */
    options: string[];
}

/**
 * the operators a condition of an edit rule compares with
 */
export type AdministrationConfiguratorConditionOperatorT = 'equals' | 'notequals' | 'oneof' | 'notoneof' | 'starts' | 'contains' | 'ncontains' | 'empty' | 'notempty';

/**
 * a condition of an edit rule comparing the value of a field
 */
export interface AdministrationConfiguratorConditionI {
    /** the field compared */
    field: string;
    /** how it is compared */
    operator: AdministrationConfiguratorConditionOperatorT;
    /** the value compared with, a list for oneof and notoneof, none for empty and notempty */
    value?: unknown;
}

/**
 * a group of conditions of an edit rule, all or any of which must hold
 */
export interface AdministrationConfiguratorConditionGroupI {
    /** whether all (and) or any (or) of the conditions must hold */
    logicaloperator: 'and' | 'or';
    /** the conditions and nested groups */
    conditions: (AdministrationConfiguratorConditionI | AdministrationConfiguratorConditionGroupI)[];
}

/**
 * the field attributes an edit rule can set
 */
export type AdministrationConfiguratorFieldAttributeT = 'required' | 'readonly' | 'hidden';

/**
 * an action of an edit rule writing a value into a field
 */
export interface AdministrationConfiguratorSetValueActionI {
    /** the action type */
    type: 'setValue';
    /** the field written */
    field: string;
    /** the value written */
    value: unknown;
}

/**
 * an action of an edit rule setting an attribute of a field
 */
export interface AdministrationConfiguratorSetAttributeActionI {
    /** the action type */
    type: 'setAttribute';
    /** the field whose attribute is set */
    field: string;
    /** the attribute set */
    attribute: AdministrationConfiguratorFieldAttributeT;
    /** the value of the attribute */
    value: boolean;
}

/**
 * an action of an edit rule
 */
export type AdministrationConfiguratorEditRuleActionI = AdministrationConfiguratorSetValueActionI | AdministrationConfiguratorSetAttributeActionI;

/**
 * an edit rule of the administration configurator: its actions run while its condition holds for the edited entry
 */
export interface AdministrationConfiguratorEditRuleI {
    /** identifies the rule */
    id: string;
    /** the name shown in the rules editor */
    name: string;
    /** the condition that must hold */
    condition: AdministrationConfiguratorConditionGroupI;
    /** the actions run while the condition holds */
    actions: AdministrationConfiguratorEditRuleActionI[];
}

/**
 * the attributes edit rules set on the fields of an entry, keyed by field name
 */
export type AdministrationConfiguratorFieldAttributesT = {[field: string]: Partial<Record<AdministrationConfiguratorFieldAttributeT, boolean>>};

/**
 * an input a field value is edited with
 */
export interface AdministrationConfiguratorValueInputI {
    /** the kind of input */
    kind: 'select' | 'checkbox' | 'number' | 'text';
    /** for a select: the values offered */
    options?: {value: string; display: string}[];
}

/**
 * the answer of an fts index action
 */
export interface FtsActionResultI {
    /** success or error */
    status?: string;
    /** a message to show, e.g. the output of the bulk indexing */
    message?: string;
    /** the header of the message */
    type?: string;
}

/**
 * a field path in the field list of FTS Setup and Activity Setup
 */
export interface AdministrationFieldPathI {
    /** the id of the path entry */
    id: string;
    /** the fts field path, e.g. root:Calls::link:Calls:contacts::field:id */
    path: string;
    /** the field the path ends in */
    fieldname: string;
    /** the display name of the path */
    name: string;
    /** the role of an employee path in the Activity Setup */
    role?: AdministrationActivityRoleT;
    /** the id of the field in FTS Setup */
    fieldid?: string;
    /** the name of the field in the fts index in FTS Setup */
    indexfieldname?: string;
}

/**
 * the role of an employee path in the activity configuration
 */
export type AdministrationActivityRoleT = 'owner' | 'participant';

/**
 * the layer an activity configuration is stored in: g = global, c = custom
 */
export type AdministrationActivityScopeT = 'g' | 'c';

/**
 * the activity configuration of a module as read from and saved to configuration/activities
 */
export interface AdministrationActivityConfigI {
    /** the id of the configuration row, empty for a configuration not saved yet */
    id?: string;
    /** the module the configuration is for */
    module: string;
    /** the layer the configuration is stored in */
    scope: AdministrationActivityScopeT;
    /** the field holding the end or due date */
    date_end: string;
    /** the field holding the start date, empty if the module has none */
    date_start: string;
    /** module filter of the open activities in the Activity Stream */
    activities_filter_id: string;
    /** module filter of the history in the Activity Stream */
    history_filter_id: string;
    /** module filter of the records shown in the Assistant */
    assistant_filter_id: string;
    /** module filter of the records shown in the Calendar */
    calendar_filter_id: string;
    /** the package of the configuration */
    package?: string;
    /** the version of the configuration */
    version?: string;
    /** the paths resolving to the records the activity belongs to */
    parents: AdministrationFieldPathI[];
    /** the paths resolving to the users working on the activity */
    employees: AdministrationFieldPathI[];
}

/**
 * a session listed in the session viewer
 */
export interface SessionViewerSessionI {
    /** the md5 hash of the session id */
    id: string;
    /** the id of the logged in user */
    userId?: string;
    /** the name of the logged in user */
    userName?: string;
    /** the hash of the session an agent session was started from, only set for agent sessions */
    agentSessionOf?: string;
    /** true for an agent session listed below the session it was started from */
    isGrouped?: boolean;
    /** the name of the user impersonating the user of the session, only set for impersonated sessions */
    impersonatingUserName?: string;
    /** true when an MCP client used the session */
    isMCP?: boolean;
    /** the size of the session content in bytes */
    size: number;
    /** true for the session of the current user */
    isCurrent: boolean;
    /** the last use of the session */
    lastActivity?: string;
    /** when the session expires */
    expiration?: string;
}

/**
 * a tab of the login management screen
 */
export interface LoginManagementTabI {
    id: 'password' | 'twofactor' | 'restrictions' | 'whitelist' | 'blacklist' | 'blockedusers';
    label: string;
}

/**
 * an email or text message template that can be selected for sending a password, a username, the token of the password reset or a login code
 */
export interface CredentialTemplateI {
    id: string;
    name: string;
    type: string;
    is_inactive?: boolean | string | number;
}
