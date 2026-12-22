/**
 * @module ModuleReports
 */
import {Injectable} from '@angular/core';
import {ReporterWhereConditionI} from '../interfaces/reports.interfaces';

/**
 * hands values for the user editable conditions of a report over to the view that opens it next, e.g. from a drilldown; they are never put into the url
 */
@Injectable({providedIn: 'root'})
export class ReportsService {

    /**
     * the values of the user editable conditions a report starts with, by report id
     */
    private startFilters = new Map<string, ReporterWhereConditionI[]>();

    /**
     * sets the values of the user editable conditions the report starts with when it is opened next
     * @param reportId
     * @param conditions
     */
    public setStartFilters(reportId: string, conditions: ReporterWhereConditionI[]): void {
        this.startFilters.set(reportId, conditions);
    }

    /**
     * the values of the user editable conditions the report starts with, none when nothing was handed over
     * @param reportId
     */
    public getStartFilters(reportId: string): ReporterWhereConditionI[] {
        return this.startFilters.get(reportId) ?? [];
    }

    /**
     * forgets the values handed over for the report
     * @param reportId
     */
    public clearStartFilters(reportId: string): void {
        this.startFilters.delete(reportId);
    }
}
