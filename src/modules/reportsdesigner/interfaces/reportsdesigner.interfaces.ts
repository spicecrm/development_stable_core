/**
 * @module ModuleReportsDesigner
 */

/**
 * a type a data series of a chart can be rendered as, offered in the "render as" select of the data series
 */
export interface ReportsDesignerRendererOptionI {
    /**
     * the value stored as renderer of the data series
     */
    value: string;
    /**
     * the label key of the option
     */
    label: string;
}

/**
 * an option of a select in the chart type panel of the report designer
 */
export interface ReportsDesignerChartOptionI {
    /**
     * the value the option stores
     */
    value: string;
    /**
     * the translated name of the option
     */
    name: string;
    /**
     * the dimension settings the option is offered for, chart types only
     */
    dimensions?: string[];
}

/**
 * the settings of a spice chart as the report designer stores them in the visualization parameters
 */
export interface ReportsDesignerSpiceChartsParamsI {
    /**
     * the id of the chart
     */
    uid: string;
    /**
     * the title rendered above the chart
     */
    title: string;
    /**
     * the dimensions and series setting, a spice chart has one dimension and one series
     */
    dims: string;
    /**
     * the type the chart is rendered as
     */
    type: string;
    /**
     * the id of the color scheme
     */
    colors: string;
    /**
     * the data series, a spice chart renders the first one
     */
    dataseries: {[property: string]: string}[];
    /**
     * the legend, 'none' or the side it is rendered on
     */
    legend: string;
    /**
     * the percentage a funnel writes under its stages: 'none', 'total' for the share of all stages or 'first' for the share of the first stage
     */
    funnelshare?: string;
    /**
     * how columns, bars, lines and splines are drawn as a waterfall: 'none', 'growing' from the bottom or 'falling' from the top
     */
    waterfall?: string;
    /**
     * the options set as 'on' or 'off'
     */
    options: {[option: string]: string};
    /**
     * the selection context the report is run with
     */
    context: string;
    /**
     * the report fields the dimensions are made of
     */
    dimensions: {dimension1: string | null, dimension2: string | null, dimension3: string | null};
}

/**
 * the chart types and options the installed parts of the reporter offer, as the chart types route returns them
 */
export interface ReportsDesignerChartTypesI {
    /**
     * the dimension settings each chart type is offered for, by chart type
     */
    types: {[type: string]: string[]};
    /**
     * the chart options the installed parts add: waterfall, combo
     */
    options: string[];
}

