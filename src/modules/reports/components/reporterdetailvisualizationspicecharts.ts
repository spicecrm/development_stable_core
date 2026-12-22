/**
 * @module ModuleReports
 */
import {Component, computed, inject, signal} from '@angular/core';
import {model} from '../../../services/model.service';
import {SpiceChartColumnI, SpiceChartFunnelOrientation, SpiceChartSelectedValueI, SpiceChartTypeMultiDimensional, SpiceChartTypeOneDimensional} from '../../../systemcomponents/interfaces/systemcomponents.interfaces';
import {ReporterInteractionKeyI, ReporterSpiceChartDataI, ReporterSpiceChartSeriesI, ReporterSpiceChartVizDataI} from '../interfaces/reports.interfaces';
import {reporterconfig} from '../services/reporterconfig';

/**
 * renders the values of a report as spice system chart: a single series as one dimensional chart, several series or a polar chart as multi dimensional chart, a funnel as funnel chart
 */
@Component({
    selector: 'reporter-detail-visualization-spicecharts',
    templateUrl: '../templates/reporterdetailvisualizationspicecharts.html',
    standalone: false
})
export class ReporterDetailVisualizationSpiceCharts {

    /**
     * set to true when the chart is rendered in a dashlet, set by the visualization host
     */
    public displayEmbedded: boolean = false;

    /**
     * the report the visualization belongs to
     */
    public model = inject(model);

    /**
     * the report run settings, which take the clicks on the values of the chart
     */
    private reporterconfig = inject(reporterconfig);

    /**
     * the position and size of the chart within the visualization layout
     */
    public layout = signal<{[style: string]: string}>({});

    /**
     * the data of the chart as the report delivers it
     */
    public chart = signal<ReporterSpiceChartDataI>(undefined);

    /**
     * true while the values of the report load, the chart is drawn with placeholder values meanwhile
     */
    public isLoading = signal<boolean>(false);

    /**
     * the chart component the data is rendered with
     */
    public renderer = computed<'funnel' | 'multi' | 'single' | 'points' | 'sankey'>(() => {
        const chart = this.chart();
        if (chart?.renderer) return chart.renderer;
        if (chart?.type == 'Funnel' || chart?.type == 'FunnelHorizontal') return 'funnel';

        return chart?.dimensional == 2 || chart?.polar ? 'multi' : 'single';
    });

    /**
     * true when the report delivers no value for the chart
     */
    public hasNoData = computed<boolean>(() => {
        if (this.isLoading()) return false;

        switch (this.renderer()) {
            case 'points':
                return !(this.chart().points?.length > 0);
            case 'sankey':
                return !(this.chart().links?.length > 0);
            default:
                return !(this.seriesData().categories.length > 0 && this.seriesData().series.length > 0);
        }
    });

    /**
     * the series the points of a scatter or bubble chart are grouped into, as the chart expects them
     */
    public pointCols = computed<SpiceChartColumnI[]>(() => (this.chart()?.pointSeries ?? []).map((series, index) => ({id: String(index), label: series.label})));

    /**
     * the categories and series of the chart, a single series turned into one series over its values for the funnel and the polar chart
     */
    public seriesData = computed<{categories: string[], series: ReporterSpiceChartSeriesI[]}>(() => {
        const chart = this.chart();
        if (chart?.dimensional == 2) return {categories: chart.categories ?? [], series: chart.series ?? []};

        const items = chart?.items ?? [];

        return {
            categories: items.map(item => item.label),
            series: items.length > 0 ? [{label: chart.title ?? '', values: items.map(item => item.value), color: null}] : []
        };
    });

    /**
     * the type of a single series chart
     */
    public oneDimensionalType = computed<SpiceChartTypeOneDimensional>(() => this.chart()?.type as SpiceChartTypeOneDimensional);

    /**
     * the type of a chart with several series or a polar chart
     */
    public multiDimensionalType = computed<SpiceChartTypeMultiDimensional>(() => this.chart()?.type as SpiceChartTypeMultiDimensional);

    /**
     * the direction the stages of a funnel follow each other
     */
    public funnelOrientation = computed<SpiceChartFunnelOrientation>(() => this.chart()?.type == 'FunnelHorizontal' ? 'horizontal' : 'vertical');

    /**
     * true when the legend of a multi dimensional chart or a funnel is shown, never for a single series turned into one
     */
    public showSeriesLegend = computed<boolean>(() => this.chart()?.dimensional == 2 && (this.chart().showLegend ?? true));

    /**
     * the colors of a single series chart, a pie, doughnut or bar list takes the whole scheme, the other types one color for the series unless the values have colors of their own
     */
    public oneDimensionalColors = computed<string[]>(() => {
        const chart = this.chart();
        if (!chart?.colors?.length) return undefined;

        return ['Pie', 'Doughnut', 'Pie180', 'Doughnut180', 'BarList'].includes(chart.type) ? chart.colors : chart.colors.slice(0, 1);
    });

    /**
     * the colors of the series by position, the scheme filling those without one of their own; the stages of a single series funnel take the colors of the values
     */
    public multiDimensionalColors = computed<string[]>(() => {
        const chart = this.chart();
        const single = chart?.dimensional != 2;
        const colors = single ? (this.renderer() == 'funnel' ? (chart?.items ?? []).map(item => item.color) : [null]) : chart?.series?.map(series => series.color);
        if (!chart?.colors?.length && !colors?.some(color => !!color)) return undefined;

        return (colors ?? []).map((color, index) => color ?? chart.colors[index % chart.colors.length]);
    });

    /**
     * the series as the charts expect them, with the type they are rendered as, their axis and their format
     */
    public cols = computed<SpiceChartColumnI[]>(() => this.seriesData().series.map((series, index) => ({
        id: String(index),
        label: series.label,
        plotType: series.plotType ?? undefined,
        axis: series.axis,
        precision: series.precision ?? undefined,
        currencyId: series.currencyId ?? undefined
    })));

    /**
     * the visualization data, set by the visualization host
     * @param vizdata
     */
    public set vizdata(vizdata: ReporterSpiceChartVizDataI) {
        this.layout.set(vizdata?.layout ?? {});
        this.chart.set(vizdata?.data);
    }

    /**
     * set by the visualization host while the values of the report load, the chart shows placeholder values meanwhile and grows to the values once they arrived
     * @param loading
     */
    public set loading(loading: boolean) {
        this.isLoading.set(loading);
    }

    /**
     * true while the values of the report load
     */
    public get loading(): boolean {
        return this.isLoading();
    }

    /**
     * passes a click on a value of a one dimensional chart on to the report as interaction
     * @param index the index of the clicked value
     */
    public onItemClick(index: number): void {
        const item = this.chart()?.items?.[index];
        if (!item?.key) return;

        this.emitInteraction(item.key, Object.fromEntries(Object.keys(item.key).map(path => [path, item.label])));
    }

    /**
     * passes a click on a value of a multi dimensional chart or a funnel on to the report as interaction: the keys of its category and its series
     * @param value the category and the series of the clicked value
     */
    public onSeriesValueClick(value: SpiceChartSelectedValueI): void {
        const chart = this.chart();
        if (chart?.dimensional != 2) {
            this.onItemClick(value.category);
            return;
        }

        const categoryKey = chart.categoryKeys?.[value.category] ?? {};
        const series = chart.series?.[value.series];
        const seriesKey = series?.key ?? {};
        const labels: {[path: string]: string} = {
            ...Object.fromEntries(Object.keys(categoryKey).map(path => [path, chart.categories?.[value.category] ?? ''])),
            ...Object.fromEntries(Object.keys(seriesKey).map(path => [path, series?.label ?? '']))
        };

        this.emitInteraction({...categoryKey, ...seriesKey}, labels);
    }

    /**
     * emits a click on the chart to the report, as long as the runs return interaction keys and the value has one
     * @param key the raw values of the clicked dimensions by field path
     * @param labels the shown values of the clicked dimensions by field path
     */
    private emitInteraction(key: ReporterInteractionKeyI, labels: {[path: string]: string}): void {
        if (!this.reporterconfig.interactionKeys() || Object.keys(key).length == 0) return;

        this.reporterconfig.interaction$.next({key, paths: Object.keys(key), labels, dimensions: this.chart().interaction?.dimensions ?? []});
    }
}
