/**
 * @module AdminComponentsModule
 */
import {Component, Input, ChangeDetectionStrategy} from '@angular/core';
import {Router} from '@angular/router';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {navigationtab} from '../../services/navigationtab.service';
import {administration} from "../services/administration.service";

@Component({
    selector: '[administration-card-item]',
    templateUrl: '../templates/administrationhomescreencarditem.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class AdministrationHomeScreenCardItem {

    @Input() public adminNavigationItem: any = {};
    @Input() public adminNavigationBlock: string = '';

    constructor(
        public router: Router,
        public metadata: metadata,
        public language: language,
        public administration: administration,
        public navigationtab: navigationtab
    ) {
    }

    /**
     * opens the admin component of the card item through its route
     */
    public openContent(): void {
        this.administration.openAdminComponent(this.adminNavigationItem.id);
    }

    /**
     * returns the icon
     */
    get icon() {
        return this.adminNavigationItem.icon ? this.adminNavigationItem.icon : 'empty';
    }

}
