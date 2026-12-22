/**
 * @module ModuleReports
 */
import {Component, ChangeDetectionStrategy, inject} from '@angular/core';
import {Router} from '@angular/router';
import {language} from '../../../services/language.service';
import {view} from '../../../services/view.service';
import {model} from '../../../services/model.service';
import {metadata} from '../../../services/metadata.service';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {ReporterCategoryI} from '../interfaces/reports.interfaces';

/**
 * the category of a report: stores the category id in its field and shows the category name from the loaded report categories
 */
@Component({
    selector: 'field-report-category',
    templateUrl: '../templates/fieldreportcategory.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class FieldReportCategory extends fieldGeneric {

    /**
     * the report categories to choose from, loaded by the load task reportcategories
     */
    public categories: ReporterCategoryI[] = this.configurationService.getData('reportcategories') ?? [];

    constructor() {
        super(inject(model), inject(view), inject(language), inject(metadata), inject(Router));
    }

    /**
     * the name of the category the report is in, empty when it has none or the category is unknown
     */
    get categoryName(): string {
        return this.categories.find(category => category.id == this.value)?.name ?? '';
    }
}
