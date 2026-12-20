/**
 * @module SystemComponents
 */
import {Component, computed, effect, inject, input, output, signal, untracked} from '@angular/core';
import {language} from '../../services/language.service';
import {SizeChangeI, SpiceChartColumnI, SpiceChartLegendLayoutI, SpiceChartLegendPosition, SpiceChartPointI} from '../interfaces/systemcomponents.interfaces';
import {SystemAnimationService} from '../services/systemanimation.service';
import {SystemChartColorsService} from '../services/systemchartcolors.service';
import {SystemSpiceChartGeometryService} from '../services/systemspicechartgeometry.service';
import {SystemSpiceChartFormatService} from '../services/systemspicechartformat.service';
import {SPICE_CHART_POINTS, SpiceChartPointsLayout} from '../../include/spicecharts/spicechartpoints';

/**
 * renders points on two value axes as a scatter chart, or as bubbles whose area follows their size, grouped into series by color
 */
@Component({
    selector: 'system-chart-points',
    templateUrl: '../templates/systemchartpoints.html',
    providers: [SystemAnimationService],
    host: {
        style: 'display:block;height:100%'
    },
    standalone: false
})
export class SystemChartPoints {

    /**
     * the series the points are grouped into, a point refers to its series by position
     */
    public cols = input<SpiceChartColumnI[]>([]);
    /**
     * the points, with a size when they are drawn as bubbles
     */
    public points = input<SpiceChartPointI[]>([]);
    /**
     * the titles of the horizontal and the vertical axis
     */
    public axisTitles = input<{x: string, y: string}>({x: '', y: ''});
    /**
     * the colors of the series by their position, replacing the colors configured for the charts
     */
    public colors = input<string[]>();
    /**
     * the decimals the size of a bubble is written with in the tooltip, the default decimals of the user when undefined
     */
    public precision = input<number>();
    /**
     * the currency the size of a bubble is in
     */
    public currencyId = input<string>();
    /**
     * set to false to render the chart without the legend of the series, a single series never has one
     */
    public showLegend = input<boolean>(true);
    /**
     * the side the legend is rendered on
     */
    public legendPosition = input<SpiceChartLegendPosition>('bottom');
    /**
     * an optional padding around the chart
     */
    public padding = input<'none' | 'xx-small' | 'x-small' | 'small' | 'medium'>('small');
    /**
     * the milliseconds the points take to grow, zero renders them without animation
     */
    public animationDuration = input<number>(800);
    /**
     * true while the values are loaded: the axes are drawn without points
     */
    public loading = input<boolean>(false);

    /**
     * emits the index of the point the user clicked on
     */
    public pointClick$ = output<number>();

    /**
     * the size of the box the chart is drawn in
     */
    public size = signal<{width: number, height: number}>({width: 0, height: 0});

    /**
     * the index of the point the pointer is currently on
     */
    public hovered = signal<number>(undefined);

    /**
     * the series the pointer is currently on in the legend
     */
    public hoveredLegend = signal<number>(undefined);

    /**
     * the indexes of the series the user hid by clicking their legend entry
     */
    public hiddenSeries = signal<number[]>([]);

    /**
     * the measures the chart is drawn with
     */
    public readonly constants = SPICE_CHART_POINTS;

    /**
     * the language service resolving the labels of the series
     */
    private language = inject(language);

    /**
     * the service serving the colors configured for the charts
     */
    private chartColors = inject(SystemChartColorsService);

    /**
     * the animation growing the points
     */
    private animation = inject(SystemAnimationService);

    /**
     * the legend layout the spice charts share
     */
    private geometry = inject(SystemSpiceChartGeometryService);

    /**
     * formats the values the way spice displays numbers
     */
    private format = inject(SystemSpiceChartFormatService);

    constructor() {
        // the points grow again whenever they change
        effect(() => {
            this.points();
            this.hiddenSeries();
            untracked(() => this.animation.start(this.animationDuration()));
        });

        // other series are shown again in full
        effect(() => {
            this.cols();
            untracked(() => this.hiddenSeries.set([]));
        });
    }

    /**
     * the colors the series are rendered in
     */
    public palette = computed<string[]>(() => this.colors()?.length > 0 ? this.colors() : this.chartColors.colors());

    /**
     * the geometry of the chart laid out from the points, the size and the progress of the animation
     */
    public layout = computed<SpiceChartPointsLayout>(() => {
        // a changed number format of the user lays the chart out anew
        this.format.version();

        return new SpiceChartPointsLayout({
            cols: this.cols(),
            points: this.loading() ? [] : this.points(),
            axisTitles: this.axisTitles(),
            palette: this.palette(),
            size: this.size(),
            hiddenSeries: this.hiddenSeries(),
            progress: this.animation.progress(),
            formatter: this.format
        });
    });

    /**
     * true when there are points to draw or the chart is loading
     */
    public hasData = computed<boolean>(() => this.loading() || this.points().length > 0);

    /**
     * the entries of the legend, one per series, with whether the user hid the series
     */
    public legendItems = computed<{label: string, color: string, hidden: boolean}[]>(() => this.cols().map((col, index) => ({
        label: this.language.getLabel(col.label),
        color: this.layout().seriesColor(index),
        hidden: this.hiddenSeries().includes(index)
    })));

    /**
     * true when the legend is rendered, never for a single series
     */
    public hasLegend = computed<boolean>(() => this.showLegend() && this.cols().length > 1);

    /**
     * the padding class for the container
     */
    public paddingClass = computed<string>(() => `slds-p-around_${this.padding()}`);

    /**
     * the classes and the width laying out the chart and its legend for the position of the legend
     */
    public legendLayout = computed<SpiceChartLegendLayoutI>(() => this.geometry.legendLayout(this.legendPosition(), this.constants.LEGEND_WIDTH));

    /**
     * the tooltip of the point the pointer is currently on: its series, both values and the size of a bubble
     */
    public tooltip = computed<{x: number, y: number, width: number, text: string}>(() => {
        const shape = this.layout().shapes.find(entry => entry.index == this.hovered());
        if (!shape || this.loading()) return undefined;

        const point = this.points()[shape.index];
        const series = this.cols().length > 1 ? `${this.language.getLabel(this.cols()[point.series]?.label ?? '')}: ` : '';
        const size = point.size != undefined ? ` · ${this.format.formatValue(point.size, this.precision(), this.currencyId())}` : '';
        const text = `${series}${this.format.formatValue(point.x)} / ${this.format.formatValue(point.y)}${size}`;
        const width = text.length * this.constants.CHAR_WIDTH + 12;

        return {text, width, x: Math.min(Math.max(shape.x - width / 2, 0), Math.max(this.size().width - width, 0)), y: Math.max(shape.y - shape.radius - this.constants.TOOLTIP_HEIGHT - 6, 0)};
    });

    /**
     * takes the size of the box the chart is drawn in
     * @param event
     */
    public onSizeChange(event: SizeChangeI): void {
        this.size.set({width: event.rect.width, height: event.rect.height});
    }

    /**
     * the opacity a point is rendered with, the points not under the pointer or not of the hovered legend entry are dimmed
     * @param index
     * @param series
     */
    public pointOpacity(index: number, series: number): number {
        const base = this.layout().isBubble ? this.constants.BUBBLE_OPACITY : 1;
        const hovered = this.hovered();
        if (hovered != undefined) return hovered == index ? 1 : this.constants.HOVER_OPACITY;

        const hoveredLegend = this.hoveredLegend();

        return hoveredLegend == undefined || hoveredLegend == series ? base : this.constants.HOVER_OPACITY;
    }

    /**
     * hides a series or shows it again, as a click on its legend entry does
     * @param series
     */
    public toggleSeries(series: number): void {
        if (this.loading()) return;
        this.hiddenSeries.update(hidden => hidden.includes(series) ? hidden.filter(index => index != series) : [...hidden, series]);
        this.hoveredLegend.set(undefined);
    }

    /**
     * emits the point the user clicked on
     * @param index
     */
    public onPointClick(index: number): void {
        if (this.loading()) return;
        this.pointClick$.emit(index);
    }
}
