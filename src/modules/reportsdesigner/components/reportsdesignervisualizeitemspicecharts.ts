/**
 * @module ModuleReportsDesigner
 */
import {Component, computed, DestroyRef, inject, OnInit, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {backend} from '../../../services/backend.service';
import {ReportsDesignerService} from '../services/reportsdesigner.service';
import {ReportsDesignerChartOptionI, ReportsDesignerChartTypesI, ReportsDesignerRendererOptionI, ReportsDesignerSpiceChartsParamsI} from '../interfaces/reportsdesigner.interfaces';

/**
 * configures a spice chart of a report: its type, colors, dimension, data series and options, offering the chart types and options the installed parts of the reporter draw
 */
@Component({
    selector: 'reports-designer-visualize-item-spicecharts',
    templateUrl: '../templates/reportsdesignervisualizeitemspicecharts.html',
    standalone: false
})
export class ReportsDesignerVisualizeItemSpiceCharts implements OnInit {

    /**
     * the language service
     */
    private language = inject(language);

    /**
     * the report being designed
     */
    private model = inject(model);

    /**
     * the report designer service holding the active layout item
     */
    private reportsDesignerService = inject(ReportsDesignerService);

    /**
     * the backend the chart types are loaded from
     */
    private backend = inject(backend);

    /**
     * ends the loading of the chart types when the component is destroyed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the chart types and options the installed parts of the reporter offer, none until they are loaded
     */
    private chartTypes = signal<ReportsDesignerChartTypesI>({types: {}, options: []});

    /**
     * the dimension settings a spice chart knows: one dimension with one series, several values without a dimension, one dimension with several values, two dimensions with one series, two dimensions without a series, three dimensions with one series
     */
    private allDimensionsOptions: ReportsDesignerChartOptionI[] = [
        {value: '111', name: `1 ${this.language.getLabel('LBL_DIMENSIONAL')} (${this.language.getLabel('LBL_SERIES')})`},
        {value: '10N', name: `1 ${this.language.getLabel('LBL_DIMENSIONAL')} (${this.language.getLabel('LBL_VALUES')})`},
        {value: '221', name: `2 ${this.language.getLabel('LBL_DIMENSIONAL')} (${this.language.getLabel('LBL_SERIES')})`},
        {value: '21N', name: `2 ${this.language.getLabel('LBL_DIMENSIONAL')} (${this.language.getLabel('LBL_VALUES')})`},
        {value: '220', name: `2 ${this.language.getLabel('LBL_DIMENSIONAL')} (${this.language.getLabel('LBL_NO_VALUES')})`},
        {value: '331', name: `3 ${this.language.getLabel('LBL_DIMENSIONAL')} (${this.language.getLabel('LBL_SERIES')})`}
    ];

    /**
     * the names of the chart types a spice chart can be rendered as; the stacking of several series is part of the type, a doughnut with several series draws one ring per category
     */
    private typeNames: ReportsDesignerChartOptionI[] = [
        {value: 'Column', name: this.language.getLabel('LBL_COLUMN_CHART')},
        {value: 'ColumnStacked', name: this.language.getLabel('LBL_COLUMNS_STACKED')},
        {value: 'ColumnPercent', name: `${this.language.getLabel('LBL_COLUMNS_STACKED')} 100%`},
        {value: 'Bar', name: this.language.getLabel('LBL_BAR_CHART')},
        {value: 'BarStacked', name: this.language.getLabel('LBL_BAR_STACKED')},
        {value: 'BarPercent', name: `${this.language.getLabel('LBL_BAR_STACKED')} 100%`},
        {value: 'BarList', name: this.language.getLabel('LBL_BAR_LIST')},
        {value: 'Line', name: this.language.getLabel('LBL_LINE_CHART')},
        {value: 'Spline', name: this.language.getLabel('LBL_SPLINE_CHART')},
        {value: 'Area', name: this.language.getLabel('LBL_AREA_CHART')},
        {value: 'AreaStacked', name: this.language.getLabel('LBL_AREA_STACKED')},
        {value: 'AreaPercent', name: `${this.language.getLabel('LBL_AREA_STACKED')} 100%`},
        {value: 'AreaSpline', name: this.language.getLabel('LBL_AREA_SPLINE_CHART')},
        {value: 'AreaSplineStacked', name: this.language.getLabel('LBL_AREA_SPLINE_STACKED')},
        {value: 'AreaSplinePercent', name: `${this.language.getLabel('LBL_AREA_SPLINE_STACKED')} 100%`},
        {value: 'Pie', name: this.language.getLabel('LBL_PIE_CHART')},
        {value: 'Pie180', name: `${this.language.getLabel('LBL_PIE_CHART')} 180°`},
        {value: 'Doughnut', name: this.language.getLabel('LBL_DONUT_CHART')},
        {value: 'Doughnut180', name: `${this.language.getLabel('LBL_DONUT_CHART')} 180°`},
        {value: 'Funnel', name: `${this.language.getLabel('LBL_FUNNEL_CHART')} (${this.language.getLabel('LBL_VERTICAL')})`},
        {value: 'FunnelHorizontal', name: `${this.language.getLabel('LBL_FUNNEL_CHART')} (${this.language.getLabel('LBL_HORIZONTAL')})`},
        {value: 'ColumnPolar', name: this.language.getLabel('LBL_COLUMN_POLAR')},
        {value: 'ColumnStackedPolar', name: this.language.getLabel('LBL_COLUMNS_STACKED_POLAR')},
        {value: 'ColumnPercentPolar', name: `${this.language.getLabel('LBL_COLUMNS_STACKED_POLAR')} 100%`},
        {value: 'LinePolar', name: this.language.getLabel('LBL_LINE_POLAR')},
        {value: 'SplinePolar', name: this.language.getLabel('LBL_SPLINE_POLAR')},
        {value: 'AreaPolar', name: this.language.getLabel('LBL_AREA_POLAR')},
        {value: 'AreaStackedPolar', name: this.language.getLabel('LBL_AREA_STACKED_POLAR')},
        {value: 'AreaPercentPolar', name: `${this.language.getLabel('LBL_AREA_STACKED_POLAR')} 100%`},
        {value: 'AreaSplinePolar', name: this.language.getLabel('LBL_AREA_SPLINE_POLAR')},
        {value: 'AreaSplineStackedPolar', name: this.language.getLabel('LBL_AREA_SPLINE_STACKED_POLAR')},
        {value: 'AreaSplinePercentPolar', name: `${this.language.getLabel('LBL_AREA_SPLINE_STACKED_POLAR')} 100%`},
        {value: 'Scatter', name: this.language.getLabel('LBL_SCATTER_CHART')},
        {value: 'Bubble', name: this.language.getLabel('LBL_BUBBLE_CHART')},
        {value: 'Sankey', name: this.language.getLabel('LBL_SANKEY_CHART')}
    ];

    /**
     * the chart types the installed parts draw in the order of their names, each with the dimension settings it is offered for; a type without a known name is listed last by its value
     */
    public typeOptions = computed<ReportsDesignerChartOptionI[]>(() => {
        const position = (type: string): number => {
            const index = this.typeNames.findIndex(typeName => typeName.value == type);
            return index < 0 ? this.typeNames.length : index;
        };

        return Object.entries(this.chartTypes().types)
            .map(([type, dimensions]) => ({value: type, name: this.typeNames.find(typeName => typeName.value == type)?.name ?? type, dimensions}))
            .sort((first, second) => position(first.value) - position(second.value));
    });

    /**
     * the dimension settings at least one of the installed chart types is offered for
     */
    public dimensionsOptions = computed<ReportsDesignerChartOptionI[]>(() => {
        const offered = new Set(Object.values(this.chartTypes().types).flat());
        return this.allDimensionsOptions.filter(option => offered.has(option.value));
    });

    /**
     * the SpiceCharts plot types a data series can be rendered as next to the chart type
     */
    private allRendererOptions: ReportsDesignerRendererOptionI[] = [
        {value: 'Column', label: 'LBL_BAR_CHART'},
        {value: 'Line', label: 'LBL_LINE_CHART'},
        {value: 'Spline', label: 'LBL_SPLINE_CHART'},
        {value: 'Area', label: 'LBL_AREA_CHART'},
        {value: 'AreaSpline', label: 'LBL_AREA_SPLINE_CHART'}
    ];

    /**
     * the types a data series can be rendered as next to the chart type, none when no installed part offers combining types
     */
    public rendererOptions = computed<ReportsDesignerRendererOptionI[]>(() => this.chartTypes().options.includes('combo') ? this.allRendererOptions : []);

    /**
     * the legend options, none or the side the legend is rendered on
     */
    public legendOptions: ReportsDesignerChartOptionI[] = [
        {value: 'none', name: this.language.getLabel('LBL_NONE')},
        {value: 'top', name: this.language.getLabel('LBL_TOP')},
        {value: 'bottom', name: this.language.getLabel('LBL_BOTTOM')},
        {value: 'left', name: this.language.getLabel('LBL_LEFT')},
        {value: 'right', name: this.language.getLabel('LBL_RIGHT')}
    ];

    /**
     * the percentages a funnel can write under its stages: none, the share of the total of all stages or of the first stage
     */
    public funnelShareOptions: ReportsDesignerChartOptionI[] = [
        {value: 'none', name: this.language.getLabel('LBL_DO_NOT_SHOW')},
        {value: 'total', name: this.language.getLabel('LBL_SHARE_OF_TOTAL')},
        {value: 'first', name: this.language.getLabel('LBL_SHARE_OF_FIRST_STAGE')}
    ];

    /**
     * how the chart can be drawn as a waterfall: not at all, growing from the bottom or falling from the top
     */
    public waterfallOptions: ReportsDesignerChartOptionI[] = [
        {value: 'none', name: this.language.getLabel('LBL_OFF')},
        {value: 'growing', name: this.language.getLabel('LBL_WATERFALL_GROWING')},
        {value: 'falling', name: this.language.getLabel('LBL_WATERFALL_FALLING')}
    ];

    /**
     * the contexts of the report conditions the chart can be run with
     */
    public contextOptions: string[] = [];

    /**
     * the settings of the spice chart in the active layout item, read on access as the active layout item can change while the component lives
     */
    public get properties(): ReportsDesignerSpiceChartsParamsI {
        return this.model.getField('visualization_params')[this.reportsDesignerService.visualizeActiveLayoutItem].spicecharts;
    }

    /**
     * true when the chart has several series, which can be scaled logarithmically
     */
    public get hasSeveralSeries(): boolean {
        return (this.properties.dims == '21N' || this.properties.dims == '221') && !['Bubble', 'Sankey'].includes(this.properties.type);
    }

    /**
     * true when the chart is rendered as a funnel, which can write the share of its stages
     */
    public get isFunnel(): boolean {
        return this.properties.type == 'Funnel' || this.properties.type == 'FunnelHorizontal';
    }

    /**
     * true when the chart is a doughnut of a single series, which can write the total of its values into its hole
     */
    public get canShowTotal(): boolean {
        return !this.hasSeveralSeries && ['Doughnut', 'Doughnut180'].includes(this.properties.type);
    }

    /**
     * true when an installed part offers the waterfall and the chart type can be drawn as one: columns, bars, lines and splines side by side
     */
    public get canBeWaterfall(): boolean {
        return this.chartTypes().options.includes('waterfall') && ['Column', 'Bar', 'Line', 'Spline'].includes(this.properties.type);
    }

    /**
     * how the chart is drawn as a waterfall, not at all for a chart saved without it
     */
    public get waterfall(): string {
        return this.properties.waterfall ?? 'none';
    }

    /**
     * sets how the chart is drawn as a waterfall
     * @param value
     */
    public set waterfall(value: string) {
        this.properties.waterfall = value;
    }

    /**
     * the percentage the funnel writes under its stages, the share of the first stage for a chart saved without it
     */
    public get funnelShare(): string {
        return this.properties.funnelshare ?? 'first';
    }

    /**
     * sets the percentage the funnel writes under its stages
     * @param value
     */
    public set funnelShare(value: string) {
        this.properties.funnelshare = value;
    }

    /**
     * loads the chart types, reads the contexts and sets up the settings of a new chart
     */
    public ngOnInit(): void {
        this.backend.getRequest('module/KReports/core/charttypes').pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe((chartTypes: ReportsDesignerChartTypesI) => this.chartTypes.set(chartTypes));

        this.contextOptions = this.model.getField('whereconditions')
            .filter(condition => !!condition.context)
            .map(condition => condition.context);

        const layoutItem = this.model.getField('visualization_params')[this.reportsDesignerService.visualizeActiveLayoutItem];
        if (layoutItem.spicecharts?.uid) return;

        layoutItem.spicecharts = {
            uid: this.reportsDesignerService.generateGuid(),
            title: '',
            dims: '111',
            type: 'Column',
            dataseries: [],
            legend: 'bottom',
            funnelshare: 'first',
            waterfall: 'none',
            options: {},
            context: '',
            dimensions: {dimension1: null, dimension2: null, dimension3: null}
        };
    }

    /**
     * sets an option on or off
     * @param name
     * @param isOn
     */
    public setOption(name: string, isOn: boolean): void {
        this.properties.options[name] = isOn ? 'on' : 'off';
    }
}
