/**
 * @module SystemComponents
 */
import {Component, computed, effect, inject, input, output, signal, untracked} from '@angular/core';
import {SizeChangeI, SpiceChartSankeyLinkI} from '../interfaces/systemcomponents.interfaces';
import {SystemAnimationService} from '../services/systemanimation.service';
import {SystemChartColorsService} from '../services/systemchartcolors.service';
import {SystemSpiceChartFormatService} from '../services/systemspicechartformat.service';
import {SPICE_CHART_SANKEY, SpiceChartSankeyLayout} from '../../include/spicecharts/spicechartsankey';

/**
 * renders flows between nodes as a sankey chart: the nodes in columns, the flows as bands as wide as their value
 */
@Component({
    selector: 'system-chart-sankey',
    templateUrl: '../templates/systemchartsankey.html',
    providers: [SystemAnimationService],
    host: {
        style: 'display:block;height:100%'
    },
    standalone: false
})
export class SystemChartSankey {

    /**
     * the flows from a source node to a target node
     */
    public links = input<SpiceChartSankeyLinkI[]>([]);
    /**
     * the colors of the nodes by their position, replacing the colors configured for the charts
     */
    public colors = input<string[]>();
    /**
     * the decimals the values are written with, the default decimals of the user when undefined
     */
    public precision = input<number>();
    /**
     * the currency the values are in
     */
    public currencyId = input<string>();
    /**
     * set to true to write the total of every node next to its label
     */
    public showValues = input<boolean>(false);
    /**
     * set to true to write the values shortened to thousands, millions and billions, tooltips keep the full value
     */
    public shortValues = input<boolean>(false);
    /**
     * an optional padding around the chart
     */
    public padding = input<'none' | 'xx-small' | 'x-small' | 'small' | 'medium'>('small');
    /**
     * the milliseconds the flows take to grow, zero renders them without animation
     */
    public animationDuration = input<number>(1000);
    /**
     * true while the values are loaded: nothing is drawn
     */
    public loading = input<boolean>(false);

    /**
     * emits the index of the flow the user clicked on
     */
    public linkClick$ = output<number>();

    /**
     * the size of the box the chart is drawn in
     */
    public size = signal<{width: number, height: number}>({width: 0, height: 0});

    /**
     * the index of the flow the pointer is currently on
     */
    public hovered = signal<number>(undefined);

    /**
     * the measures the chart is drawn with
     */
    public readonly constants = SPICE_CHART_SANKEY;

    /**
     * the service serving the colors configured for the charts
     */
    private chartColors = inject(SystemChartColorsService);

    /**
     * the animation growing the flows
     */
    private animation = inject(SystemAnimationService);

    /**
     * formats the values the way spice displays numbers
     */
    private format = inject(SystemSpiceChartFormatService);

    constructor() {
        // the flows grow again whenever they change
        effect(() => {
            this.links();
            untracked(() => this.animation.start(this.animationDuration()));
        });
    }

    /**
     * the colors the nodes are rendered in
     */
    public palette = computed<string[]>(() => this.colors()?.length > 0 ? this.colors() : this.chartColors.colors());

    /**
     * the geometry of the chart laid out from the flows, the size and the progress of the animation
     */
    public layout = computed<SpiceChartSankeyLayout>(() => {
        // a changed number format of the user lays the chart out anew
        this.format.version();

        return new SpiceChartSankeyLayout({
            links: this.loading() ? [] : this.links(),
            palette: this.palette(),
            precision: this.precision(),
            currencyId: this.currencyId(),
            showValues: this.showValues(),
            shortValues: this.shortValues(),
            size: this.size(),
            progress: this.animation.progress(),
            formatter: this.format
        });
    });

    /**
     * true when there is a flow to draw or the chart is loading
     */
    public hasData = computed<boolean>(() => this.loading() || this.links().some(link => Number(link.value) > 0));

    /**
     * the padding class for the container
     */
    public paddingClass = computed<string>(() => `slds-p-around_${this.padding()}`);

    /**
     * the tooltip of the flow the pointer is currently on: its source, its target and its value
     */
    public tooltip = computed<{x: number, y: number, width: number, text: string}>(() => {
        const flow = this.layout().flows.find(entry => entry.index == this.hovered());
        if (!flow || this.loading()) return undefined;

        const link = this.links()[flow.index];
        const text = `${link.source} → ${link.target}: ${this.format.formatValue(Number(link.value), this.precision(), this.currencyId())}`;
        const width = text.length * this.constants.CHAR_WIDTH + 12;

        return {text, width, x: Math.min(Math.max(flow.center.x - width / 2, 0), Math.max(this.size().width - width, 0)), y: Math.max(flow.center.y - this.constants.TOOLTIP_HEIGHT - 6, 0)};
    });

    /**
     * takes the size of the box the chart is drawn in
     * @param event
     */
    public onSizeChange(event: SizeChangeI): void {
        this.size.set({width: event.rect.width, height: event.rect.height});
    }

    /**
     * emits the flow the user clicked on
     * @param index
     */
    public onLinkClick(index: number): void {
        if (this.loading()) return;
        this.linkClick$.emit(index);
    }
}
