/**
 * @module SpiceCharts
 */

/**
 * the chart types SystemSpiceChartOneDimensional renders a single series of values as, 'BarList' writing every value as a row with its label and value above a bar measured against the largest value
 */
export type SpiceChartTypeOneDimensional = 'Bar' | 'Column' | 'Line' | 'Pie' | 'Doughnut' | 'Pie180' | 'Doughnut180' | 'BarList';

/**
 * the chart types a user can pick for a SystemSpiceChartOneDimensional, 'Spline' being a line drawn with smoothed segments
 */
export type SpiceChartTypeSelectable = SpiceChartTypeOneDimensional | 'Spline';

/**
 * the side of a spice chart its legend is rendered on
 */
export type SpiceChartLegendPosition = 'top' | 'bottom' | 'left' | 'right';

/**
 * the classes and the width laying out a spice chart and its legend for the position of the legend
 */
export interface SpiceChartLegendLayoutI {
    /**
     * the classes stacking the chart and its legend, the legend coming first for a position on the top or the left
     */
    containerClass: string;
    /**
     * the classes laying out the legend, as a column beside the chart or as a wrapping row above or below it
     */
    legendClass: string;
    /**
     * centers the legend entries, starting them at the top instead once they overflow so the scrolled legend shows all of them
     */
    justifyContent: string;
    /**
     * the classes spacing one entry of the legend from the next
     */
    entryClass: string;
    /**
     * the share of the width the legend takes in percent, fixed beside the chart so the chart keeps its size
     */
    width: number;
}

/**
 * the chart types a SystemChartMultipleValues renders its values as: 'Doughnut' draws one ring per value nested into each other, 'Doughnut270' and 'Doughnut180' the same rings over 270 or 180 degrees open at the bottom, 'Bar' horizontal and 'Column' vertical bars, side by side or stacked into one
 */
export type SpiceChartTypeMultipleValues = 'Doughnut' | 'Doughnut270' | 'Doughnut180' | 'Bar' | 'Column';

/**
 * the chart types a SystemChartMultiDimensional renders its series as: 'Spline' and 'AreaSpline' with smoothed segments, the area types filling the space below the lines, 'Doughnut' one ring per category nested into each other, 'Doughnut180' the same rings over a half circle open at the bottom
 */
export type SpiceChartTypeMultiDimensional = 'Bar' | 'Column' | 'Line' | 'Spline' | 'Area' | 'AreaSpline' | 'SteppedArea' | 'Doughnut' | 'Doughnut180';

/**
 * the type a single series of a SystemChartMultiDimensional is drawn as, 'Column' being a bar in the orientation of the chart
 */
export type SpiceChartSeriesPlotType = 'Column' | 'Line' | 'Spline' | 'Area' | 'AreaSpline' | 'SteppedArea';

/**
 * the value axis a series of a SystemChartMultiDimensional is scaled on, the secondary one is drawn on the right
 */
export type SpiceChartAxis = 'primary' | 'secondary';

/**
 * a series of a SystemChartMultiDimensional as the caller defines it, optionally drawn as a type of its own and on the secondary axis
 */
export interface SpiceChartColumnI {
    /**
     * the id of the series
     */
    id: string;
    /**
     * the label of the series, the data rows of the categories carry it to assign their value to the series
     */
    label: string;
    /**
     * the type the series is drawn as instead of the chart type, ignored for bars and doughnuts
     */
    plotType?: SpiceChartSeriesPlotType;
    /**
     * the axis the series is scaled on, ignored for bars and doughnuts
     */
    axis?: SpiceChartAxis;
    /**
     * the decimals the values of the series are written with, the ones of the chart when not set
     */
    precision?: number;
    /**
     * the currency the values of the series are in, the one of the chart when not set
     */
    currencyId?: string;
}

/**
 * a bar of a SystemChartMultiDimensional in the coordinate system of the svg
 */
export interface SpiceChartRectangleI {
    /**
     * the left edge
     */
    x: number;
    /**
     * the top edge
     */
    y: number;
    /**
     * the width
     */
    width: number;
    /**
     * the height
     */
    height: number;
    /**
     * the index of the series the bar belongs to
     */
    series: number;
    /**
     * the index of the category the bar belongs to
     */
    category: number;
    /**
     * the color of the bar
     */
    color: string;
}

/**
 * a series of a SystemChartMultiDimensional drawn as line, with its points and the area below it
 */
export interface SpiceChartLineI {
    /**
     * the path of the line
     */
    line: string;
    /**
     * the path of the area below the line, empty for a plain line
     */
    area: string;
    /**
     * the color of the line
     */
    color: string;
    /**
     * the index of the series the line belongs to
     */
    series: number;
    /**
     * the points of the line, one per category
     */
    points: {x: number, y: number, category: number}[];
}

/**
 * the bars or the line of one series of a SystemChartMultiDimensional, drawn as a layer of its own
 */
export interface SpiceChartLayerI {
    /**
     * the index of the series
     */
    series: number;
    /**
     * the bars of the series, empty for a series drawn as line
     */
    rectangles: SpiceChartRectangleI[];
    /**
     * the line of the series, undefined for a series drawn as bars
     */
    line?: SpiceChartLineI;
    /**
     * the wedges of the series in a polar chart, empty for a series drawn as line or in a chart that is not polar
     */
    wedges: SpiceChartWedgeI[];
}

/**
 * a bar of a polar SystemChartMultiDimensional, drawn as a wedge reaching out from the center
 */
export interface SpiceChartWedgeI {
    /**
     * the path of the wedge
     */
    path: string;
    /**
     * the index of the series the wedge belongs to
     */
    series: number;
    /**
     * the index of the category the wedge belongs to
     */
    category: number;
    /**
     * the color of the wedge
     */
    color: string;
    /**
     * the point outside the wedge its value is written at and its tooltip points at
     */
    outside: {x: number, y: number};
    /**
     * the middle of the wedge, where the value of a stacked wedge is written
     */
    inside: {x: number, y: number};
    /**
     * the thickness of the wedge from its inner to its outer edge
     */
    thickness: number;
}

/**
 * the direction the stages of a SystemChartFunnel follow each other: from top to bottom or from left to right
 */
/**
 * the total of a doughnut written into its hole, shortened to thousands, millions and billions, with an optional caption below it
 */
export interface SpiceChartCenterTotalI {
    /**
     * the horizontal center of the texts
     */
    x: number;
    /**
     * the vertical middle of the total
     */
    valueY: number;
    /**
     * the total as text
     */
    text: string;
    /**
     * the font size the total is written in, smaller for a small hole or a long total
     */
    fontSize: number;
    /**
     * the caption written below the total, empty for none
     */
    caption: string;
    /**
     * the vertical middle of the caption
     */
    captionY: number;
}

/**
 * a row of a bar list chart: the label and the value written above a track with the bar of the value
 */
export interface SpiceChartBarListRowI {
    /**
     * the index of the value
     */
    index: number;
    /**
     * the vertical middle of the label and the value
     */
    textY: number;
    /**
     * the full label of the value
     */
    label: string;
    /**
     * the label shortened to the space left of the value
     */
    labelText: string;
    /**
     * the value as text
     */
    valueText: string;
    /**
     * the right edge the value is written at
     */
    valueX: number;
    /**
     * the full width track the bar lies on
     */
    track: {x: number, y: number, width: number, height: number};
    /**
     * the bar of the value, as long as the value in relation to the largest value
     */
    bar: {x: number, y: number, width: number, height: number};
    /**
     * the color of the bar
     */
    color: string;
}

/**
 * a label written outside a pie or doughnut slice, connected to the slice by a line
 */
export interface SpiceChartSliceLabelI {
    /**
     * the index of the slice
     */
    index: number;
    /**
     * where the label is written
     */
    x: number;
    /**
     * where the label is written
     */
    y: number;
    /**
     * the name and the share of the slice, shortened to the space beside the circle
     */
    text: string;
    /**
     * the full name and share, shown as tooltip
     */
    label: string;
    /**
     * start on the right of the circle, end on the left
     */
    anchor: 'start' | 'end';
    /**
     * the path of the line from the edge of the slice to the label
     */
    connector: string;
    /**
     * the color of the slice the line is drawn in
     */
    color: string;
}

/**
 * a label of the category axis
 */
export interface SpiceChartCategoryLabelI {
    /**
     * the center of its category along the category axis
     */
    position: number;
    /**
     * the full label, shown as tooltip
     */
    label: string;
    /**
     * the label shortened with an ellipsis to the space of its category
     */
    text: string;
}

/**
 * how a chart is drawn as a waterfall: not at all, growing from the bottom up to the total, or falling from the total at the top down
 */
export type SpiceChartWaterfall = 'none' | 'growing' | 'falling';

export type SpiceChartFunnelOrientation = 'vertical' | 'horizontal';

/**
 * the percentage written under the total of a funnel stage: none, its share of the total of all stages, or its share of the first stage
 */
export type SpiceChartFunnelShare = 'none' | 'total' | 'first';

/**
 * a stage of a SystemChartFunnel as it is rendered, with its total and its share of the first stage
 */
export interface SpiceChartFunnelStageI {
    /**
     * the label of the stage
     */
    label: string;
    /**
     * the total of the shown series in the stage, formatted
     */
    total: string;
    /**
     * the share the total has of the total of the first stage, empty for the first stage
     */
    share: string;
    /**
     * the position of the stage along the flow of the funnel, where its label and divider are drawn
     */
    position: number;
}

/**
 * the band one series takes in one stage of a SystemChartFunnel, flowing into its band in the next stage
 */
export interface SpiceChartFunnelSegmentI {
    /**
     * the path of the band
     */
    path: string;
    /**
     * the index of the series
     */
    series: number;
    /**
     * the index of the stage
     */
    stage: number;
    /**
     * the color of the series
     */
    color: string;
    /**
     * the middle of the band in the stage, where its value is written and its tooltip points at
     */
    center: {x: number, y: number};
}

/**
 * how a SystemChartMultiDimensional places the values of the series in a category: side by side, stacked onto each other, or stacked as their share of the category in percent
 */
export type SpiceChartStacking = 'none' | 'stacked' | 'percent';

/**
 * the scale of the value axis of a spice chart
 */
export interface SpiceChartScaleI {
    /**
     * the value the axis starts at
     */
    min: number;
    /**
     * the value the axis ends at
     */
    max: number;
    /**
     * the distance of two ticks
     */
    step: number;
}

/**
 * a value written into a spice chart next to or inside the shape it belongs to
 */
export interface SpiceChartValueLabelI {
    /**
     * the horizontal position of the anchor
     */
    x: number;
    /**
     * the vertical position of the middle of the text
     */
    y: number;
    /**
     * the value as text
     */
    text: string;
    /**
     * the side of the text the anchor is on
     */
    anchor: 'start' | 'middle' | 'end';
    /**
     * the color of the text, readable on the shape it lies on or on the chart background
     */
    color: string;
}

/**
 * one series of a SystemChartMultiDimensional chart as it is rendered
 */
export interface SpiceChartSeriesI {
    /**
     * the translated label of the series
     */
    label: string;
    /**
     * the css color the series is rendered in
     */
    color: string;
    /**
     * the value of the series in every category, zero where a category has none
     */
    values: number[];
}

/**
 * a value of a SystemChartMultiDimensional chart the user clicked on
 */
export interface SpiceChartSelectedValueI {
    /**
     * the index of the category, the data column, the value belongs to
     */
    category: number;
    /**
     * the index of the series the value belongs to
     */
    series: number;
}

/**
 * whether and how many values of a SystemSpiceChartOneDimensional chart the user can select by clicking them
 */
export type SpiceChartSelectMode = 'none' | 'single' | 'multiple';

/**
 * one value of a SystemSpiceChartOneDimensional chart as it is rendered
 */
export interface SpiceChartItemI {
    /**
     * the translated label of the value
     */
    label: string;
    /**
     * the value itself
     */
    value: number;
    /**
     * the css color the value is rendered in
     */
    color: string;
}

/**
 * how the numbers of a spice chart are written, in the frontend from the preferences of the user, on the server from the request
 */
export interface SpiceChartNumberFormatI {
    /**
     * the separator between the integer and the decimals
     */
    decimalSeparator: string;
    /**
     * the separator between the groups of thousands
     */
    groupSeparator: string;
    /**
     * the decimals a value is written with when its chart or series sets none
     */
    defaultPrecision: number;
    /**
     * the short labels written behind shortened thousands, millions and billions
     */
    postfixes: {K: string, M: string, B: string};
    /**
     * returns the symbol of a currency, empty when it is not known
     */
    currencySymbol: (currencyId: string) => string;
}

/**
 * writes the values and axis ticks of a spice chart
 */
export interface SpiceChartFormatterI {
    /**
     * a value with its currency symbol and unit, in the given decimals
     */
    formatValue(value: number, precision?: number, currencyId?: string, unit?: string): string;
    /**
     * a value shortened to thousands, millions or billions with its currency symbol and unit, in the given decimals when it is too small to shorten
     */
    formatShortValue(value: number, precision?: number, currencyId?: string, unit?: string): string;
    /**
     * the label of a tick of a value axis with the given step
     */
    tickLabel(value: number, step: number): string;
}

/**
 * what a multi dimensional spice chart is laid out from
 */
export interface SpiceChartMultiDimensionalInputI {
    /**
     * the type the chart is drawn as
     */
    chartType: SpiceChartTypeMultiDimensional;
    /**
     * the series as the caller defines them, with their plot type, axis and format
     */
    cols: SpiceChartColumnI[];
    /**
     * the labels of the categories
     */
    categories: string[];
    /**
     * the series with their translated label, their color and their value in every category
     */
    series: SpiceChartSeriesI[];
    /**
     * how the values of the series are placed in a category
     */
    stacking: SpiceChartStacking;
    /**
     * true to scale the value axis logarithmically
     */
    logarithmic: boolean;
    /**
     * draws the values as a waterfall, every value starting at the end of the one before: growing from the bottom up to the total, falling from the total at the top down, or not at all
     */
    waterfall?: SpiceChartWaterfall;
    /**
     * true to draw the categories around a circle
     */
    polar: boolean;
    /**
     * the unit written behind every value
     */
    unit: string;
    /**
     * the decimals of the values, the default ones when undefined
     */
    precision?: number;
    /**
     * the currency of the values
     */
    currencyId?: string;
    /**
     * true to write the values into the chart
     */
    showValues: boolean;
    /**
     * true to leave the values out of the chart while still keeping the space they take, so the chart does not move once they are written
     */
    hidesValues?: boolean;
    /**
     * true to write the values drawn into the chart shortened to thousands, millions and billions, tooltips keep the full value
     */
    shortValues?: boolean;
    /**
     * the size of the box the chart is drawn in
     */
    size: {width: number, height: number};
    /**
     * the indexes of the series left out of the chart
     */
    hiddenSeries: number[];
    /**
     * the progress of the animation growing the values, one for the final chart
     */
    progress: number;
    /**
     * the values of every series by category the animation moves from instead of growing out of the zero line
     */
    previousValues?: number[][];
    /**
     * the share of the space every category takes on the category axis or in the rings, one for each when not set; a category with zero takes no space
     */
    categoryWeights?: number[];
    /**
     * true to keep the value axes of the final values while the values move towards them from previous values that stay within that scale
     */
    keepsScale?: boolean;
    /**
     * true to move the value axes from the scale of the previous values to the one of the final values along with the values, so values growing or shrinking as a whole keep their size on screen
     */
    interpolatesScale?: boolean;
    /**
     * writes the values and ticks
     */
    formatter: SpiceChartFormatterI;
}

/**
 * what a one dimensional spice chart is laid out from
 */
export interface SpiceChartOneDimensionalInputI {
    /**
     * the type the chart is drawn as
     */
    chartType: SpiceChartTypeOneDimensional;
    /**
     * the values with their translated label and color
     */
    items: SpiceChartItemI[];
    /**
     * the values as drawn, zero for the hidden ones
     */
    shownValues: number[];
    /**
     * the indexes of the values left out of the chart
     */
    hiddenIndexes: number[];
    /**
     * the values the running animation grows out of, by label, empty for a chart growing out of the zero line
     */
    previousValues: {[label: string]: number};
    /**
     * the unit written behind every value
     */
    unit: string;
    /**
     * the decimals of the values, the default ones when undefined
     */
    precision?: number;
    /**
     * the currency of the values
     */
    currencyId?: string;
    /**
     * true to write the values into the chart
     */
    showValues: boolean;
    /**
     * true to leave the values out of the chart while still keeping the space they take, so the chart does not move once they are written
     */
    hidesValues?: boolean;
    /**
     * the share of the circle a pie or doughnut moving from previous values is drawn over when the animation starts, it closes up to the full circle on the way; the full circle when not set
     */
    startSweep?: number;
    /**
     * true to write the values drawn into the chart shortened to thousands, millions and billions, tooltips keep the full value
     */
    shortValues?: boolean;
    /**
     * true to draw the line with smoothed segments
     */
    smooth: boolean;
    /**
     * true to write the name and share of every slice of a pie or doughnut outside the circle, connected by a line, as a chart without legend does
     */
    outsideLabels?: boolean;
    /**
     * true to write the total of the shown values into the hole of a doughnut, shortened to thousands, millions and billions
     */
    showTotal?: boolean;
    /**
     * the caption written below the total in the hole of a doughnut, already translated
     */
    totalLabel?: string;
    /**
     * draws the values as a waterfall, every value starting at the end of the one before: growing from the bottom up to the total, falling from the total at the top down, or not at all
     */
    waterfall?: SpiceChartWaterfall;
    /**
     * the size of the box the chart is drawn in
     */
    size: {width: number, height: number};
    /**
     * the progress of the animation growing the values, one for the final chart
     */
    progress: number;
    /**
     * writes the values and ticks
     */
    formatter: SpiceChartFormatterI;
}

/**
 * what a spice funnel is laid out from
 */
export interface SpiceChartFunnelInputI {
    /**
     * the series stacked into the stages
     */
    cols: SpiceChartColumnI[];
    /**
     * the labels of the stages
     */
    stageLabels: string[];
    /**
     * the values by series and stage
     */
    values: number[][];
    /**
     * the direction the stages follow each other
     */
    orientation: SpiceChartFunnelOrientation;
    /**
     * the percentage written under the total of every stage, the share of the first stage when undefined
     */
    share?: SpiceChartFunnelShare;
    /**
     * the colors of the series, of the stages for a single series
     */
    palette: string[];
    /**
     * the decimals of the values, the default ones when undefined
     */
    precision?: number;
    /**
     * the currency of the values
     */
    currencyId?: string;
    /**
     * true to write the values into the bands
     */
    showValues: boolean;
    /**
     * true to leave the values out of the chart while still keeping the space they take, so the chart does not move once they are written
     */
    hidesValues?: boolean;
    /**
     * true to write the values drawn into the chart shortened to thousands, millions and billions, tooltips keep the full value
     */
    shortValues?: boolean;
    /**
     * the size of the box the funnel is drawn in
     */
    size: {width: number, height: number};
    /**
     * the indexes of the series left out of the funnel
     */
    hiddenSeries: number[];
    /**
     * the progress of the animation opening the funnel up, one for the final funnel
     */
    progress: number;
    /**
     * writes the values
     */
    formatter: SpiceChartFormatterI;
}

/**
 * a series of a chart rendered on the server
 */
export interface SpiceChartSpecSeriesI {
    /**
     * the label of the series, already translated
     */
    label: string;
    /**
     * the value of the series in every category
     */
    values: number[];
    /**
     * the color of the series, the palette color by its position when not set
     */
    color?: string;
    /**
     * the type the series is drawn as in a multi dimensional chart
     */
    plotType?: SpiceChartSeriesPlotType;
    /**
     * the axis the series is scaled on in a multi dimensional chart
     */
    axis?: SpiceChartAxis;
    /**
     * the decimals of the values of the series
     */
    precision?: number;
    /**
     * the currency of the values of the series
     */
    currencyId?: string;
}

/**
 * a chart to be rendered as svg without a frontend, as the backend sends it to the renderer
 */
export interface SpiceChartSpecI {
    /**
     * the chart component drawn: a single series, several series and polar charts, a funnel, a scatter or bubble chart, or a sankey chart
     */
    renderer: 'onedimensional' | 'multidimensional' | 'funnel' | 'points' | 'sankey';
    /**
     * the type the chart is drawn as, a type of the one or the multi dimensional chart, ignored for a funnel
     */
    chartType?: string;
    /**
     * the width of the svg in pixels
     */
    width: number;
    /**
     * the height of the svg in pixels
     */
    height: number;
    /**
     * the title written above the chart
     */
    title?: string;
    /**
     * the labels of the categories, the values of a single series or the stages of a funnel
     */
    categories: string[];
    /**
     * the series, a one dimensional chart draws the first one
     */
    series: SpiceChartSpecSeriesI[];
    /**
     * the colors of the categories of a single series, a value without one takes the palette color by its position
     */
    categoryColors?: (string | null)[];
    /**
     * the palette the series or values without a color of their own take their color from
     */
    colors?: string[];
    /**
     * how the values of several series are placed in a category
     */
    stacking?: SpiceChartStacking;
    /**
     * true to scale the value axis logarithmically
     */
    logarithmic?: boolean;
    /**
     * true to draw the categories around a circle
     */
    polar?: boolean;
    /**
     * true to draw the line of a single series with smoothed segments
     */
    smooth?: boolean;
    /**
     * draws a column, bar, line or spline chart as a waterfall, every value starting at the end of the one before: growing from the bottom up to the total, falling from the total at the top down, or not at all
     */
    waterfall?: SpiceChartWaterfall;
    /**
     * true to write the values into the chart
     */
    showValues?: boolean;
    /**
     * true to write the values drawn into the chart shortened to thousands, millions and billions
     */
    shortValues?: boolean;
    /**
     * true to write the total of the values into the hole of a doughnut, shortened to thousands, millions and billions
     */
    showTotal?: boolean;
    /**
     * the caption written below the total in the hole of a doughnut
     */
    totalLabel?: string;
    /**
     * false to render the chart without a legend, undefined for the default of the chart type
     */
    showLegend?: boolean;
    /**
     * the side the legend is rendered on
     */
    legendPosition?: SpiceChartLegendPosition;
    /**
     * the direction the stages of a funnel follow each other
     */
    orientation?: SpiceChartFunnelOrientation;
    /**
     * the percentage a funnel writes under the total of every stage, the share of the first stage when not set
     */
    funnelShare?: SpiceChartFunnelShare;
    /**
     * the points of a scatter or bubble chart, the series give their groups
     */
    points?: SpiceChartPointI[];
    /**
     * the titles of the horizontal and the vertical axis of a scatter or bubble chart
     */
    axisTitles?: {x: string, y: string};
    /**
     * the flows of a sankey chart
     */
    links?: SpiceChartSankeyLinkI[];
    /**
     * the decimals of the values, the default decimals of the number format when not set
     */
    precision?: number;
    /**
     * the currency of the values
     */
    currencyId?: string;
    /**
     * the unit written behind every value
     */
    unit?: string;
    /**
     * the font the texts are written in
     */
    fontFamily?: string;
    /**
     * how the numbers are written
     */
    numberFormat: {
        decimalSeparator: string;
        groupSeparator: string;
        defaultPrecision: number;
        postfixes: {K: string, M: string, B: string};
        currencySymbols?: {[currencyId: string]: string};
    };
}

/**
 * a point of a SystemChartPoints chart: its position on both value axes, its size for a bubble and the series it belongs to
 */
export interface SpiceChartPointI {
    /**
     * the value on the horizontal axis
     */
    x: number;
    /**
     * the value on the vertical axis
     */
    y: number;
    /**
     * the value the area of a bubble follows, not set for a scatter point
     */
    size?: number;
    /**
     * the index of the series the point belongs to, the series give the color and the legend entry
     */
    series: number;
}

/**
 * what a scatter or bubble chart is laid out from
 */
export interface SpiceChartPointsInputI {
    /**
     * the series the points are grouped into
     */
    cols: SpiceChartColumnI[];
    /**
     * the points
     */
    points: SpiceChartPointI[];
    /**
     * the titles of the horizontal and the vertical axis
     */
    axisTitles: {x: string, y: string};
    /**
     * the colors of the series by their position
     */
    palette: string[];
    /**
     * the size of the box the chart is drawn in
     */
    size: {width: number, height: number};
    /**
     * the indexes of the series left out of the chart
     */
    hiddenSeries: number[];
    /**
     * the progress of the animation growing the points, one for the final chart
     */
    progress: number;
    /**
     * writes the ticks
     */
    formatter: SpiceChartFormatterI;
}

/**
 * a point of a scatter or bubble chart as it is drawn
 */
export interface SpiceChartPointShapeI {
    /**
     * the index of the point in the points of the chart
     */
    index: number;
    /**
     * the index of the series the point belongs to
     */
    series: number;
    /**
     * the horizontal position of the center
     */
    x: number;
    /**
     * the vertical position of the center
     */
    y: number;
    /**
     * the radius
     */
    radius: number;
    /**
     * the fill color
     */
    color: string;
}

/**
 * a tick of a value axis with its position from the start of the axis and its label
 */
export interface SpiceChartAxisTickI {
    /**
     * the distance from the start of the axis
     */
    position: number;
    /**
     * the written value
     */
    label: string;
}

/**
 * a flow of a SystemChartSankey from a source node to a target node
 */
export interface SpiceChartSankeyLinkI {
    /**
     * the label of the node the flow starts at
     */
    source: string;
    /**
     * the label of the node the flow ends at
     */
    target: string;
    /**
     * the size of the flow, values below zero count as zero
     */
    value: number;
}

/**
 * what a sankey chart is laid out from
 */
export interface SpiceChartSankeyInputI {
    /**
     * the flows
     */
    links: SpiceChartSankeyLinkI[];
    /**
     * the colors of the nodes by their position
     */
    palette: string[];
    /**
     * the decimals of the values, the default ones when undefined
     */
    precision?: number;
    /**
     * the currency of the values
     */
    currencyId?: string;
    /**
     * true to write the value of every node next to its label
     */
    showValues: boolean;
    /**
     * true to write the values shortened to thousands, millions and billions
     */
    shortValues?: boolean;
    /**
     * the size of the box the chart is drawn in
     */
    size: {width: number, height: number};
    /**
     * the progress of the animation growing the flows, one for the final chart
     */
    progress: number;
    /**
     * writes the values
     */
    formatter: SpiceChartFormatterI;
}

/**
 * a node of a sankey chart as it is drawn: a bar in its column, as high as the larger of its incoming and outgoing flows
 */
export interface SpiceChartSankeyNodeI {
    /**
     * the label of the node
     */
    label: string;
    /**
     * the column of the node, zero for the nodes no flow ends at
     */
    column: number;
    /**
     * the total of the node, the larger of its incoming and its outgoing flows
     */
    value: number;
    /**
     * the left edge of the bar
     */
    x: number;
    /**
     * the top edge of the bar
     */
    y: number;
    /**
     * the width of the bar
     */
    width: number;
    /**
     * the height of the bar
     */
    height: number;
    /**
     * the fill color
     */
    color: string;
    /**
     * the label with the value when the chart shows values, written next to the bar
     */
    text: string;
    /**
     * the horizontal position of the text
     */
    textX: number;
    /**
     * the side of its position the text is anchored on
     */
    textAnchor: 'start' | 'end';
}

/**
 * a flow of a sankey chart as it is drawn: a band from the right edge of its source to the left edge of its target
 */
export interface SpiceChartSankeyFlowI {
    /**
     * the index of the flow in the links of the chart
     */
    index: number;
    /**
     * the path of the band
     */
    path: string;
    /**
     * the fill color, the color of the source node
     */
    color: string;
    /**
     * the middle of the band, where its tooltip points to
     */
    center: {x: number, y: number};
}
