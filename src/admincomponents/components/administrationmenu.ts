/**
 * @module AdminComponentsModule
 */
import {
  OnInit,
  Component,
  ChangeDetectionStrategy, DestroyRef, inject
} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {combineLatest} from 'rxjs';
import {filter} from 'rxjs/operators';
import {language} from '../../services/language.service';
import {navigationtab} from '../../services/navigationtab.service';
import {administration} from "../services/administration.service";

/**
 * the admin navigation menu, opens the admin component of the routes admin/:componentAction, admin/:componentAction/:id and admin/:componentAction/:module/:id
 */
@Component({
    selector: 'administration-menu',
    templateUrl: '../templates/administrationmenu.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationMenu implements OnInit {

    /**
     * cleans up the route subscription
     */
    private destroyRef = inject(DestroyRef);

    constructor(
        public language: language,
        public navigationtab: navigationtab,
        public administration: administration
    ) {

    }

    /**
     * opens the admin component of the route once the navigation is loaded, or the one stored in the tab data when the route names none
     */
    public ngOnInit(): void {
        combineLatest([
            this.administration.loaded$.pipe(filter(loaded => loaded)),
            this.navigationtab.activeRoute$
        ]).pipe(
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(([, activeRoute]) => {
            const componentAction = activeRoute?.params?.componentAction;
            const itemId = componentAction ? this.administration.getItemIdByRouteParam(componentAction) : this.navigationtab.tabdata?.itemid;
            if (itemId) {
                this.administration.showAdminComponent(itemId);
            } else if (componentAction) {
                this.administration.navigateHome();
            }
        });
    }

    /**
     * trackby function to opütimize performnce onm the for loop
     *
     * @param index
     * @param item
     */
    public trackbyfn(index, item) {
        return item.id;
    }

    /**
     * opens the given admin component through its route
     * @param itemid
     */
    public openContent(itemid: string): void {
        this.administration.openAdminComponent(itemid);
    }

}
