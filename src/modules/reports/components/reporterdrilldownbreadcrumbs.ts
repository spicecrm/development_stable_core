/**
 * @module ModuleReports
 */
import {Component, inject} from '@angular/core';
import {reporterconfig} from '../services/reporterconfig';

/**
 * full width breadcrumbs of the reports opened in place by drilldown links, the earlier ones link back to their report
 */
@Component({
    selector: 'reporter-drilldown-breadcrumbs',
    templateUrl: '../templates/reporterdrilldownbreadcrumbs.html',
    standalone: false
})
export class ReporterDrilldownBreadcrumbs {
    /**
     * holds the trail of the reports opened in place
     */
    public reporterconfig = inject(reporterconfig);
}
