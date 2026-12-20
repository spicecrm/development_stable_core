/**
 * @module SpiceCharts
 */
import {SpiceChartAxisTickI, SpiceChartPointShapeI, SpiceChartPointsInputI, SpiceChartScaleI} from './interfaces/spicecharts.interfaces';
import {SpiceChartGeometry} from './spicechartgeometry';

/**
 * the measures scatter and bubble charts are drawn with
 */
export const SPICE_CHART_POINTS = {
    /**
     * the space around the plot
     */
    MARGIN: 8,
    /**
     * the space right of the plot that half of the last label of the horizontal axis takes
     */
    MARGIN_RIGHT: 24,
    /**
     * the space the labels of the vertical axis take on its left
     */
    MARGIN_LEFT: 56,
    /**
     * the space the labels and the title of the horizontal axis take below it
     */
    MARGIN_BOTTOM: 40,
    /**
     * the font size of the labels
     */
    FONT_SIZE: 11,
    /**
     * the number of ticks an axis aims for
     */
    TICK_COUNT: 5,
    /**
     * the radius of a scatter point
     */
    POINT_RADIUS: 4,
    /**
     * the radius of the smallest bubble
     */
    MIN_BUBBLE_RADIUS: 4,
    /**
     * the share of the shorter side of the plot the radius of the largest bubble takes
     */
    MAX_BUBBLE_SHARE: 0.08,
    /**
     * the opacity of a bubble, so the ones behind it stay visible
     */
    BUBBLE_OPACITY: 0.7,
    /**
     * the opacity of the points that are not hovered
     */
    HOVER_OPACITY: 0.3,
    /**
     * the opacity of the legend entry of a hidden series
     */
    HIDDEN_OPACITY: 0.4,
    /**
     * the height of the tooltip
     */
    TOOLTIP_HEIGHT: 20,
    /**
     * the width one character of the tooltip takes
     */
    CHAR_WIDTH: 6,
    /**
     * the share of the width a legend rendered on the side takes
     */
    LEGEND_WIDTH: 30
} as const;

/**
 * the geometry of a scatter or bubble chart: two value axes and a point or bubble per value pair; the frontend component and the server renderer draw from it
 */
export class SpiceChartPointsLayout {

    /**
     * the scale and color geometry the spice charts share
     */
    private geometry = new SpiceChartGeometry();

    /**
     * the values computed so far, every one is computed once per layout
     */
    private cache = new Map<string, unknown>();

    /**
     * @param input what the chart is laid out from
     */
    constructor(private input: SpiceChartPointsInputI) {
    }

    /**
     * true when the points have a size and are drawn as bubbles
     */
    public get isBubble(): boolean {
        return this.memo('isBubble', () => this.input.points.some(point => point.size != undefined));
    }

    /**
     * the viewbox of the svg, mapping one unit of the coordinate system to one pixel
     */
    public get viewBox(): string {
        return this.memo('viewBox', () => `0 0 ${this.input.size.width} ${this.input.size.height}`);
    }

    /**
     * the area the points are placed in, the axis labels and titles take the space on its left and below it
     */
    public get plot(): {left: number, top: number, width: number, height: number} {
        return this.memo('plot', () => {
            const c = SPICE_CHART_POINTS;
            const left = c.MARGIN + c.MARGIN_LEFT;
            const top = c.MARGIN;

            return {
                left,
                top,
                width: Math.max(this.input.size.width - left - c.MARGIN - c.MARGIN_RIGHT, 0),
                height: Math.max(this.input.size.height - top - c.MARGIN - c.MARGIN_BOTTOM, 0)
            };
        });
    }

    /**
     * the scale of the horizontal axis over the shown points
     */
    public get xScale(): SpiceChartScaleI {
        return this.memo('xScale', () => this.axisScale(this.shownPoints.map(point => point.x)));
    }

    /**
     * the scale of the vertical axis over the shown points
     */
    public get yScale(): SpiceChartScaleI {
        return this.memo('yScale', () => this.axisScale(this.shownPoints.map(point => point.y)));
    }

    /**
     * the ticks of the horizontal axis, positioned from its left end
     */
    public get xTicks(): SpiceChartAxisTickI[] {
        return this.memo('xTicks', () => this.ticks(this.xScale, this.plot.width));
    }

    /**
     * the ticks of the vertical axis, positioned from its bottom end
     */
    public get yTicks(): SpiceChartAxisTickI[] {
        return this.memo('yTicks', () => this.ticks(this.yScale, this.plot.height));
    }

    /**
     * the titles of both axes with their position: the horizontal one centered below the plot, the vertical one centered on its left, written upwards
     */
    public get axisTitles(): {x: {x: number, y: number, text: string}, y: {x: number, y: number, text: string}} {
        return this.memo('axisTitles', () => {
            const plot = this.plot;

            return {
                x: {x: plot.left + plot.width / 2, y: plot.top + plot.height + SPICE_CHART_POINTS.MARGIN_BOTTOM - 4, text: this.input.axisTitles.x ?? ''},
                y: {x: SPICE_CHART_POINTS.MARGIN + SPICE_CHART_POINTS.FONT_SIZE, y: plot.top + plot.height / 2, text: this.input.axisTitles.y ?? ''}
            };
        });
    }

    /**
     * the points of the shown series as drawn, the larger bubbles first so the smaller ones stay on top of them
     */
    public get shapes(): SpiceChartPointShapeI[] {
        return this.memo('shapes', () => {
            const plot = this.plot;
            const x = this.xScale;
            const y = this.yScale;
            const progress = this.input.progress;

            return this.input.points
                .map((point, index) => ({point, index}))
                .filter(entry => this.isShown(entry.point.series))
                .map(entry => ({
                    index: entry.index,
                    series: entry.point.series,
                    x: plot.left + this.share(entry.point.x, x) * plot.width,
                    y: plot.top + plot.height - this.share(entry.point.y, y) * plot.height,
                    radius: this.radius(entry.point.size) * progress,
                    color: this.seriesColor(entry.point.series)
                }))
                .sort((first, second) => second.radius - first.radius);
        });
    }

    /**
     * the color of a series
     * @param series
     */
    public seriesColor(series: number): string {
        const palette = this.input.palette;

        return palette[series % palette.length];
    }

    /**
     * the points of the series that are not hidden
     */
    private get shownPoints(): {x: number, y: number}[] {
        return this.memo('shownPoints', () => this.input.points.filter(point => this.isShown(point.series)));
    }

    /**
     * whether a series is shown
     * @param series
     */
    private isShown(series: number): boolean {
        return !this.input.hiddenSeries.includes(series);
    }

    /**
     * the scale of an axis over the given values, starting at zero unless a value is below it
     * @param values
     */
    private axisScale(values: number[]): SpiceChartScaleI {
        const lowest = Math.min(0, ...values);
        const highest = Math.max(0, ...values);

        return this.geometry.niceScale(lowest, highest, SPICE_CHART_POINTS.TICK_COUNT);
    }

    /**
     * the ticks of a scale spread over the given length
     * @param scale
     * @param length
     */
    private ticks(scale: SpiceChartScaleI, length: number): SpiceChartAxisTickI[] {
        const ticks: SpiceChartAxisTickI[] = [];
        for (let value = scale.min; value <= scale.max + scale.step * 1e-9; value += scale.step) {
            ticks.push({position: this.share(value, scale) * length, label: this.input.formatter.tickLabel(value, scale.step)});
        }

        return ticks;
    }

    /**
     * where a value lies between the ends of a scale, from zero to one
     * @param value
     * @param scale
     */
    private share(value: number, scale: SpiceChartScaleI): number {
        const span = scale.max - scale.min;

        return span > 0 ? (value - scale.min) / span : 0;
    }

    /**
     * the radius of a point: a fixed one for a scatter point, for a bubble one whose area follows its size relative to the largest bubble
     * @param size
     */
    private radius(size?: number): number {
        const c = SPICE_CHART_POINTS;
        if (!this.isBubble) return c.POINT_RADIUS;

        const largest = this.memo('largestSize', () => Math.max(0, ...this.input.points.map(point => Math.abs(point.size ?? 0))));
        const maxRadius = Math.max(Math.min(this.plot.width, this.plot.height) * c.MAX_BUBBLE_SHARE, c.MIN_BUBBLE_RADIUS);
        if (largest <= 0) return c.MIN_BUBBLE_RADIUS;

        return Math.max(Math.sqrt(Math.abs(size ?? 0) / largest) * maxRadius, c.MIN_BUBBLE_RADIUS);
    }

    /**
     * returns the value computed for the given key, computing it on first use
     * @param key
     * @param compute
     */
    private memo<T>(key: string, compute: () => T): T {
        if (!this.cache.has(key)) this.cache.set(key, compute());

        return this.cache.get(key) as T;
    }
}
