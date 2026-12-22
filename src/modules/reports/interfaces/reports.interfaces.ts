/**
 * @module ModuleReports
 */
import {ComponentRef} from '@angular/core';
import {SpiceChartAxis, SpiceChartFunnelShare, SpiceChartPointI, SpiceChartSankeyLinkI, SpiceChartLegendPosition, SpiceChartSeriesPlotType, SpiceChartStacking, SpiceChartTypeMultiDimensional, SpiceChartTypeOneDimensional, SpiceChartWaterfall} from "../../../systemcomponents/interfaces/systemcomponents.interfaces";

/**
 * an item of the visualization of a report as the layout route returns it before the data is loaded
 */
export interface ReporterVisualizationLayoutItemI {
    /**
     * the visualization plugin the item is rendered with
     */
    plugin: string;
    /**
     * the position and size of the item within the visualization as css percentages
     */
    layout: {[style: string]: string};
    /**
     * the id of the item in the visualization params of the report
     */
    uid: string;
    /**
     * the settings of a chart rendered as placeholder while loading, without values; null for a plugin that renders no placeholder
     */
    data: unknown;
}

/**
 * what the visualization host sets on the component of a visualization item
 */
export interface ReporterVisualizationInstanceI {
    /**
     * the item with its position, size and data
     */
    vizdata: unknown;
    /**
     * true when the visualization is rendered in a dashlet
     */
    displayEmbedded: boolean;
    /**
     * true while the component renders a placeholder for the data that is loading, set only on components that render one
     */
    loading?: boolean;
}

/**
 * a component rendered for an item of the visualization, with the plugin and id it was rendered for
 */
export interface ReporterVisualizationComponentI {
    /**
     * the visualization plugin the component renders
     */
    plugin: string;
    /**
     * the id of the item in the visualization params of the report
     */
    uid: string;
    /**
     * the rendered component
     */
    ref: ComponentRef<ReporterVisualizationInstanceI>;
    /**
     * true while the component is a placeholder that never showed the data of the report
     */
    isPlaceholder: boolean;
}

/**
 * a list field of a report as the report record holds it
 */
export interface ReporterListFieldI {
    /**
     * the id of the field in the report
     */
    fieldid: string;
    /**
     * the name the column is labeled with
     */
    name: string;
    /**
     * 'yes' for a column shown, 'no' for one hidden by default, 'hidden' for one never shown
     */
    display: string;
    /**
     * the position of the column
     */
    sequence: number | string;
    /**
     * the width of the column
     */
    width: number | string;
    /**
     * the sort setting of the column
     */
    sort?: string;
    /**
     * the position of the column in the configured sort, lower sorts first; empty sorts after the numbered ones
     */
    sortpriority?: number | string;
    /**
     * the path of the field from the root module, e.g. root:Opportunities::field:sales_stage; empty for fixed values
     */
    path?: string;
    /**
     * 'yes' when the query groups by the column
     */
    groupby?: string;
    /**
     * a fixed value shown instead of the value of the field
     */
    fixedvalue?: string;
    /**
     * the id of a kreportgroupings record the values are mapped to
     */
    grouping?: string;
    /**
     * relates the value to the total, e.g. POFSUM for the share of the sum
     */
    valuetype?: string;
    /**
     * an SQL expression, base64 and url encoded, that replaces the field in the query
     */
    customsqlfunction?: string;
    /**
     * the parameter of the prebuilt custom function, the JSON path for jsonvalue
     */
    customfunctionparameter?: string;
    /**
     * the id of the JSON schema the JSON path is read from, gives the value the type of the schema property
     */
    customfunctionschemaid?: string;
    /**
     * the variable the value is stored in for the formulas
     */
    assigntovalue?: string;
    /**
     * the position of the formula of the column among the formulas
     */
    formulasequence?: string;
    /**
     * a PHP formula, base64 encoded, calculated on the results
     */
    formulavalue?: string;
    /**
     * the name of the prebuilt custom function of syskreportcustomfunctions the column uses, e.g. month; empty for none
     */
    customfunction?: string;
    /**
     * 'yes' to add a row for every period without data when the column is grouped by a date period
     */
    fillemptyperiods?: string;
    /**
     * the range the empty periods are filled for: empty from the first to the last result, else the reference of the where condition whose range is filled
     */
    fillrange?: string;
}

/**
 * a prebuilt custom function a column of a report can use
 */
export interface ReporterCustomFunctionI {
    /**
     * the key of the function, e.g. month
     */
    name: string;
    /**
     * the label of the function
     */
    label: string;
    /**
     * the field types the function is offered for, empty for all
     */
    fieldtypes: string[];
    /**
     * whether the function groups a date by a period, so the empty periods can be filled
     */
    isperiod: boolean;
    /**
     * whether the function takes a parameter, the JSON path of a JSON field
     */
    hasparameter: boolean;
}

/**
 * one sort the user set on a column of a report list
 */
export interface ReporterSortItemI {
    /**
     * the id of the sorted column
     */
    fieldid: string;
    /**
     * the sort direction
     */
    direction: 'asc' | 'desc';
}

/**
 * how a column of a report list is sorted, for its header
 */
export interface ReporterSortInfoI {
    /**
     * the sort direction
     */
    direction: 'asc' | 'desc';
    /**
     * the position of the column in the sort, starting at 1
     */
    position: number;
    /**
     * the number of sorted columns
     */
    count: number;
}

/**
 * a user-editable where condition of a report with the value the user set, as a run of the report receives it
 */
export interface ReporterWhereConditionI {
    /**
     * the id of the where condition field in the report
     */
    fieldid: string;
    /**
     * the where operator, e.g. equals
     */
    operator: string;
    /**
     * the value as the user entered it
     */
    value: unknown;
    /**
     * the value in database format, e.g. an enum key
     */
    valuekey: unknown;
    /**
     * the upper value of a range as the user entered it
     */
    valueto: unknown;
    /**
     * the upper value of a range in database format
     */
    valuetokey: unknown;
}

/**
 * a runtime filter added to the conditions of a report run, e.g. from a click on a row or a chart value
 */
export interface ReporterRuntimeFilterI {
    /**
     * the path of the list field, e.g. root:Accounts::field:industry, which identifies it in every report
     */
    path?: string;
    /**
     * the id of the list field inside one report, used when no path is given
     */
    fieldid?: string;
    /**
     * the operator: equals, notequal, oneof, oneofnot, greater, greaterequal, less, lessequal, between, starts, contains, isempty, isnotempty or isnull
     */
    operator: string;
    /**
     * the raw database value, a list for oneof and oneofnot
     */
    value?: string | number | string[];
    /**
     * the upper raw value of a range
     */
    valueto?: string | number;
    /**
     * skip the filter when the report does not list the field, e.g. a filter a dashboard passes to all its dashlets
     */
    optional?: boolean;
}

/**
 * the body of a run of the presentation or the visualization of a report
 */
export interface ReporterRunBodyI {
    /**
     * the user-editable where conditions as json
     */
    whereConditions: string;
    /**
     * the runtime filters
     */
    filters: ReporterRuntimeFilterI[];
    /**
     * whether every record and chart value is returned with its interaction key
     */
    interactionkeys: boolean;
    /**
     * the offset of the first row
     */
    start?: number;
    /**
     * the number of rows
     */
    limit?: number;
    /**
     * the sort as json list of property and direction
     */
    sort?: string;
    /**
     * the id of the record the report runs for
     */
    parentbeanId?: string;
    /**
     * the module of the record the report runs for
     */
    parentbeanModule?: string;
}

/**
 * a dimension of a report a click can filter by, as a run returns it with the interaction keys
 */
export interface ReporterInteractionDimensionI {
    /**
     * the id of the list field in the report
     */
    fieldid: string;
    /**
     * the path of the field, the key of its value in an interaction key
     */
    path: string;
    /**
     * the name of the column
     */
    name: string;
}

/**
 * the interaction key of a record or chart value: the raw value of every dimension by its field path
 */
export interface ReporterInteractionKeyI {
    /**
     * the raw value of the dimension with this path, null when it is empty
     */
    [path: string]: string | number | null;
}

/**
 * a click on a row, a cell or a chart value of a report that the report can be filtered or drilled down by
 */
export interface ReporterInteractionI {
    /**
     * the raw values of all dimensions of the clicked row or chart value by field path, what a drilldown maps to its target
     */
    key: ReporterInteractionKeyI;
    /**
     * the field paths the click is on, what a filter from the click filters by
     */
    paths: string[];
    /**
     * the shown value of each clicked dimension by field path
     */
    labels: {[path: string]: string};
    /**
     * the dimensions of the presentation or the chart the click comes from
     */
    dimensions: ReporterInteractionDimensionI[];
    /**
     * true for a right click on a row, which opens the drilldowns of the report instead of filtering it
     */
    drilldown?: boolean;
}

/**
 * one value of the main dimension of a spice chart as the report delivers it
 */
export interface ReporterSpiceChartItemI {
    /**
     * the label of the dimension value
     */
    label: string;
    /**
     * the value of the data series
     */
    value: number;
    /**
     * the color of the dimension value, null when it has none of its own
     */
    color: string | null;
    /**
     * the raw values of the dimensions of the value by field path, when the run asked for interaction keys
     */
    key?: ReporterInteractionKeyI;
}

/**
 * a series of a spice chart with several series as the report delivers it
 */
export interface ReporterSpiceChartSeriesI {
    /**
     * the label of the series, a data series or a value of the second dimension
     */
    label: string;
    /**
     * the value of the series in every category
     */
    values: number[];
    /**
     * the color of the series, null when it has none of its own
     */
    color: string | null;
    /**
     * the type the series is rendered as instead of the chart type, null to follow the chart type
     */
    plotType?: SpiceChartSeriesPlotType | null;
    /**
     * the value axis the series is scaled on
     */
    axis?: SpiceChartAxis;
    /**
     * the decimals the values of the series are written with, the ones of the chart when null
     */
    precision?: number | null;
    /**
     * the currency the values of the series are in, the one of the chart when null
     */
    currencyId?: string | null;
    /**
     * the raw value of the dimension the series stands for by field path, when the run asked for interaction keys
     */
    key?: ReporterInteractionKeyI;
}

/**
 * the data a report delivers for a spice chart
 */
export interface ReporterSpiceChartDataI {
    /**
     * the title rendered above the chart, empty for none
     */
    title: string;
    /**
     * 1 for a single series rendered from items, 2 for several series rendered from categories and series
     */
    dimensional: 1 | 2;
    /**
     * the type the chart is rendered as
     */
    type: SpiceChartTypeOneDimensional | SpiceChartTypeMultiDimensional | 'Funnel' | 'FunnelHorizontal' | 'Scatter' | 'Bubble' | 'Sankey';
    /**
     * the renderer of a chart type drawn from data of its own: points for a scatter or bubble chart, sankey for flows; not set for the charts drawn from items or series
     */
    renderer?: 'points' | 'sankey';
    /**
     * the points of a scatter or bubble chart
     */
    points?: SpiceChartPointI[];
    /**
     * the series the points of a scatter or bubble chart are grouped into
     */
    pointSeries?: {label: string}[];
    /**
     * the titles of the horizontal and the vertical axis of a scatter or bubble chart
     */
    axisTitles?: {x: string, y: string};
    /**
     * the flows of a sankey chart
     */
    links?: SpiceChartSankeyLinkI[];
    /**
     * the raw value of the category dimension of each category by field path, when the run asked for interaction keys
     */
    categoryKeys?: ReporterInteractionKeyI[];
    /**
     * the dimensions a click on a value of the chart can filter by, when the run asked for interaction keys
     */
    interaction?: {dimensions: ReporterInteractionDimensionI[]};
    /**
     * true to draw the categories around a circle and the values as its radius
     */
    polar: boolean;
    /**
     * true to draw the line of a single series with smoothed segments
     */
    smooth: boolean;
    /**
     * how the values of several series are placed in a category
     */
    stacking: SpiceChartStacking;
    /**
     * true to scale the value axis of several series logarithmically
     */
    logarithmic: boolean;
    /**
     * how columns, bars, lines and splines are drawn as a waterfall: not at all, growing from the bottom or falling from the top
     */
    waterfall: SpiceChartWaterfall;
    /**
     * true to write the values into the chart
     */
    showValues: boolean;
    /**
     * true to write the values drawn into the chart shortened to thousands, millions and billions
     */
    shortValues: boolean;
    /**
     * true to write the total of the values into the hole of a doughnut of a single series
     */
    showTotal?: boolean;
    /**
     * the percentage a funnel writes under the total of every stage
     */
    funnelShare: SpiceChartFunnelShare;
    /**
     * true or false to show or hide the legend, null for the default of the chart type
     */
    showLegend: boolean | null;
    /**
     * the side the legend is rendered on
     */
    legendPosition: SpiceChartLegendPosition;
    /**
     * the decimals the values are rendered with, the default decimals of the user when null
     */
    precision: number | null;
    /**
     * the currency the values are in, null for plain numbers
     */
    currencyId: string | null;
    /**
     * the colors of the chosen scheme, empty for the colors of the CI Manager
     */
    colors: string[];
    /**
     * the number of categories the chart will show when it is known before the report runs, e.g. with empty values shown; drawn as placeholders while loading
     */
    categoryCount?: number | null;
    /**
     * the number of series the chart will show when it is known before the report runs, drawn as placeholders while loading
     */
    seriesCount?: number | null;
    /**
     * the values of the main dimension of a single series chart
     */
    items?: ReporterSpiceChartItemI[];
    /**
     * the values of the main dimension of a chart with several series
     */
    categories?: string[];
    /**
     * the series of a chart with several series
     */
    series?: ReporterSpiceChartSeriesI[];
}

/**
 * a spice chart of a report as the visualization host hands it over
 */
export interface ReporterSpiceChartVizDataI {
    /**
     * the position and size of the chart within the visualization layout
     */
    layout: {[style: string]: string};
    /**
     * the data of the chart
     */
    data: ReporterSpiceChartDataI;
}

/**
 * a report category as the load task reportcategories delivers it
 */
export interface ReporterCategoryI {
    /**
     * the id of the category, stored in category_id of a report
     */
    id: string;
    /**
     * the name of the category
     */
    name: string;
}

/**
 * the report type of a value read at a JSON path, from the property of its JSON schema
 */
export interface ReporterJsonValueTypeI {
    /**
     * the report field type: int, float, bool, date, datetime, enum or text
     */
    type: string;
    /**
     * the name of the domain validation of an enum
     */
    options?: string;
}

/**
 * a value a JSON schema defines, with the JSON path to read it
 */
export interface ReporterJsonSchemaPathI extends ReporterJsonValueTypeI {
    /**
     * the JSON path, e.g. address.city or items[0].name
     */
    path: string;
    /**
     * the title of the property, a label key or text, empty when the schema gives none
     */
    title: string;
}

/**
 * what decides the type a where condition filters by: its field type, an override and the JSON value its prebuilt function reads
 */
export interface ReporterConditionTypeSourceI {
    /**
     * the type of the field of the condition
     */
    type?: string;
    /**
     * a type that replaces the field type
     */
    overrideType?: string;
    /**
     * the prebuilt custom function of the condition, e.g. jsonvalue
     */
    customfunction?: string;
    /**
     * the id of the JSON schema the JSON path is read from
     */
    customfunctionschemaid?: string;
    /**
     * the JSON path the function reads
     */
    customfunctionparameter?: string;
}

/**
 * the presentation settings of a report
 */
export interface ReporterPresentationParamsI {
    /**
     * the presentation plugin, e.g. standard
     */
    plugin: string;
    /**
     * the settings of the plugin
     */
    pluginData?: {[setting: string]: unknown};
    /**
     * true when a click on a row, cell or chart value filters the report, off by default
     */
    interactionfilters?: boolean;
}

/**
 * the integration settings of a report, as far as the report view reads them
 */
export interface ReporterIntegrationParamsI {
    /**
     * the integration plugins switched on, 1 for on
     */
    activePlugins?: {[plugin: string]: number | string};
    /**
     * the drilldown links to other reports
     */
    kpdrilldown?: unknown[];
}

/**
 * what the user enters to save the current filters as a new saved filter
 */
export interface ReporterSavedFilterSaveI {
    /**
     * the name of the saved filter
     */
    name: string;
    /**
     * true when every user of the report sees the filter, set by an administrator only
     */
    is_global: boolean;
}

/**
 * a saved filter of a report as the saved filters route returns it
 */
export interface ReporterSavedFilterI {
    /**
     * the id of the saved filter
     */
    savedfilter_id: string;
    /**
     * the name of the saved filter
     */
    name: string;
    /**
     * the saved user filters as a JSON string
     */
    selectedfilters: string;
    /**
     * 1 when every user of the report sees the filter
     */
    is_global: number | string;
    /**
     * the id of the user the filter belongs to
     */
    assigned_user_id?: string;
    /**
     * the user name of the user the filter belongs to
     */
    assigned_user_name?: string;
    /**
     * the module of the owner's parent record, e.g. Employees
     */
    assigned_user_parent_type?: string;
    /**
     * the id of the owner's parent record
     */
    assigned_user_parent_id?: string;
    /**
     * the name of the owner's parent record
     */
    assigned_user_parent_name?: string;
}

/**
 * a report in the drilldown trail of a report view: the report the user started with or one a drilldown link opened in its place
 */
export interface ReporterDrilldownStepI {
    /**
     * the report
     */
    reportId: string;
    /**
     * the name the trail shows for the report
     */
    name: string;
    /**
     * the clicked fields and values the report was opened with, e.g. Sales Stage: Proposal; empty for the report the user started with
     */
    filterLabel: string;
    /**
     * the values of the conditions the report was opened with
     */
    whereConditions: ReporterWhereConditionI[];
}
