/**
 * @module ModuleReports
 */
import {
    ChangeDetectionStrategy,
    inject,
    ChangeDetectorRef,
    Component,
    Injector,
    OnDestroy,
    OnInit,
    ViewChild,
    ViewContainerRef
} from '@angular/core';
import {ActivatedRoute, Router} from '@angular/router';
import {metadata} from '../../../services/metadata.service';
import {model} from '../../../services/model.service';
import {language} from '../../../services/language.service';
import {backend} from '../../../services/backend.service';
import {navigationtab} from '../../../services/navigationtab.service';
import {broadcast} from '../../../services/broadcast.service';

import {reporterconfig} from '../services/reporterconfig';
import {ReportsService} from '../services/reports.service';
import {ReporterDrilldownStepI} from '../interfaces/reports.interfaces';
import {animate, style, transition, trigger} from "@angular/animations";
import {view} from "../../../services/view.service";
import {Subscription} from "rxjs";

/** @ignore */
const REPORTERDETAILVIEWANIMATIONS = [
    trigger('displayfilter', [
        transition(':enter', [
            style({width: '0px', overflow: 'hidden'}),
            animate('.5s', style({width: '*'})),
            style({overflow: 'unset'})
        ]),
        transition(':leave', [
            style({overflow: 'hidden'}),
            animate('.5s', style({width: '0px'}))
        ])
    ])
];

/**
 * render the visualization and presentation components
 */
@Component({
    selector: 'reporter-detilview',
    templateUrl: '../templates/reporterdetailview.html',
    providers: [view, model, reporterconfig],
    animations: REPORTERDETAILVIEWANIMATIONS,
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class ReporterDetailView implements OnInit, OnDestroy {
    /**
     * container reference to render the presentation component inside
     */
    @ViewChild('presentationContainer', {
        read: ViewContainerRef,
        static: true
    }) public presentationContainer: ViewContainerRef;
    /**
     * container reference of the presentation component
     */
    public presentationComponentRef: any = undefined;
    /**
     * set to true if the report should show the visualization
     */
    public hasVisualization: boolean = false;

    /**
     * the height of the visualization container
     */
    public visualizationHeight: number = 0;

    /**
     * where conditions will be passed to the children
     */
    public whereConditions: any = {};
    /**
     * integration parms will be passed to the action buttons
     */
    public integrationParams: any = {};
    /**
     * show/hide filter panel
     */
    public showFilters: boolean = false;

    /**
     * hands over the values the user editable conditions start with, e.g. from a drilldown
     */
    private reportsService = inject(ReportsService);
    /**
     * to save observable subscriptions for unsubscribe purpose
     */
    public subscriptions: Subscription = new Subscription();

    constructor(public broadcast: broadcast,
                public language: language,
                public metadata: metadata,
                public injector: Injector,
                public model: model,
                public backend: backend,
                public activatedRoute: ActivatedRoute,
                public navigationtab: navigationtab,
                public router: Router,
                public reporterconfig: reporterconfig,
                public cdRef: ChangeDetectorRef,
                public view: view) {

        this.subscribeToBroadcast();
    }

    /**
     * set the navigation tab infos
     * set the model data
     * set view editable from acl
     * subscribe to broadcast message
     */
    public ngOnInit(): void {

        this.setNavigationTabInfos(this.language.getModuleName(this.model.module));
        this.reporterconfig.drilldownInPlace.set(true);
        this.subscriptions.add(this.reporterconfig.drilldownShow$.subscribe(step => this.showDrilldownStep(step)));
        this.setModelData();
        this.view.isEditable = this.metadata.checkModuleAcl(this.model.module, 'edit');
    }

    /**
     * unsubscribe from subscriptions
     */
    public ngOnDestroy() {
        this.subscriptions.unsubscribe();
    }

    /**
     * subscribe to broadcast message and, if the currently displayed model was saved,
     * reload it from the backend and rerender the complete view from that fresh data
     */
    public subscribeToBroadcast() {
        this.subscriptions.add(
            this.broadcast.message$.subscribe(msg => {
                if (msg.messagetype == 'model.save' && msg.messagedata.module == this.model.module && msg.messagedata.id == this.model.id) {
                    this.showFilters = false;
                    this.reloadModelData();
                }
            })
        );
    }

    /**
     * set the navigation paradigm
     */
    public setNavigationTabInfos(displayName) {
        this.navigationtab.setTabInfo({
            displayname: displayName,
            displaymodule: this.model.module
        });
    }

    /**
     * set the module/id from the route and load the model data
     */
    public setModelData() {
        this.model.module = this.navigationtab.activeRoute.params.module;
        this.model.id = this.navigationtab.activeRoute.params.id;
        this.reporterconfig.startFilters = this.reportsService.getStartFilters(this.model.id);
        this.reportsService.clearStartFilters(this.model.id);
        this.restoreDrilldownSteps();

        this.reloadModelData();
    }

    /**
     * restores the drilldown trail the tab kept in its tab data, e.g. after a reload, and shows its last report
     */
    private restoreDrilldownSteps(): void {
        const steps: ReporterDrilldownStepI[] = this.navigationtab.tabdata?.reportDrilldownSteps;
        if (!Array.isArray(steps) || steps.length < 2 || steps[0].reportId != this.model.id) return;
        const step = steps[steps.length - 1];
        this.reporterconfig.drilldownSteps.set(steps);
        this.model.id = step.reportId;
        this.reporterconfig.startFilters = step.whereConditions;
    }

    /**
     * keeps the drilldown trail in the tab data, which the navigation stores in the session storage
     */
    private keepDrilldownSteps(): void {
        if (!this.navigationtab.objecttab) return;
        this.navigationtab.tabdata = {...(this.navigationtab.tabdata ?? {}), reportDrilldownSteps: this.reporterconfig.drilldownSteps()};
    }

    /**
     * shows a report of the drilldown trail in place of the current one, with the conditions it was opened with, and keeps the trail in the tab data
     * @param step
     */
    private showDrilldownStep(step: ReporterDrilldownStepI): void {
        this.keepDrilldownSteps();
        this.showFilters = false;
        this.model.id = step.reportId;
        this.reporterconfig.startFilters = step.whereConditions;
        this.reporterconfig.interactionFilters.set([]);
        this.reloadModelData();
    }

    /**
     * get the model data from the backend and rerender the complete view: navigation
     * tab infos, where conditions, visualization, presentation and integration params
     */
    public reloadModelData() {
        this.model.getData(true, 'detailview', true, true).subscribe(data => {

            this.setNavigationTabInfos(data.summary_text);

            this.setVisualizationProperties(data.visualization_params);

            // load the where conditions
            this.reporterconfig.resetUserFilters();
            this.whereConditions = data.whereconditions;

            // render the presentation, with the click filters and the drilldowns when the report enables them
            this.reporterconfig.setInteractionEnabled(data.presentation_params, data.integration_params);
            this.renderPresentation(data.presentation_params);
            this.setIntegrationParams(data.integration_params);
            this.reporterconfig.refresh();
            this.cdRef.detectChanges();
        });
    }

    /**
     * set the integration params
     */
    public setIntegrationParams(integrationParams) {
        this.integrationParams = integrationParams || {};
    }

    /**
     * set the visualization properties
     * @param visualizationParams
     */
    public setVisualizationProperties(visualizationParams) {
        this.hasVisualization = false;
        if (!(!!visualizationParams)) return;

        if (visualizationParams && visualizationParams.layout && visualizationParams.layout != '-') {
            this.hasVisualization = true;
            this.visualizationHeight = visualizationParams.chartheight ? visualizationParams.chartheight : 300;
        }
    }

    /**
     * render the presentation component
     */
    public renderPresentation(presentationParams) {

        if (this.presentationComponentRef) {
            this.presentationComponentRef.destroy();
            this.presentationComponentRef = undefined;
        }

        if (!presentationParams) return;

        let presentationComponent = '';
        switch (presentationParams.plugin) {
            case 'standard':
                presentationComponent = 'ReporterDetailPresentationStandard';
                break;
            case 'grouped':
                presentationComponent = 'ReporterDetailPresentationGrouped';
                break;
            case 'standardws':
                presentationComponent = 'ReporterDetailPresentationStandardWS';
                break;
            case 'tree':
                presentationComponent = 'ReporterDetailPresentationTree';
                break;
            case 'pivot':
                presentationComponent = 'ReporterDetailPresentationPivot';
                break;
        }

        if (presentationComponent != '') {
            this.metadata.addComponent(presentationComponent, this.presentationContainer).subscribe(componentRef => {
                this.presentationComponentRef = componentRef;
                this.presentationComponentRef.changeDetectorRef.detectChanges();
            });
        }
    }

    /*
     * toggle showing the filter panel
     */
    public toggleFilters(event) {
        this.showFilters = event;
    }

    /**
     * when the filters are saved hide the panel
     */
    public filterApplied() {
        this.showFilters = false;
    }
}
