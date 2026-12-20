/**
 * @module AdminComponentsModule
 */
import {Injectable, OnDestroy, inject} from '@angular/core';
import {Router} from '@angular/router';
import {navigationtab} from '../../services/navigationtab.service';
import {ADMIN_NAVIGATION_DATA_KEY, configurationService} from '../../services/configuration.service';

import {backend} from '../../services/backend.service';
import {broadcast} from '../../services/broadcast.service';
import {language} from '../../services/language.service';
import {BehaviorSubject} from "rxjs";
import {finalize} from "rxjs/operators";
import {AdministrationNavigationComponentI} from '../interfaces/admincomponents.interfaces';

@Injectable()
export class administration implements OnDestroy {

    /**
     * indicates that we are loading
     */
    public loading: boolean = true;

    /**
     *  the navoigation items
     */
    public adminNavigation: any[] = [];

    /**
     * the current selected item
     */
    public opened_itemid: any = {};

    /**
     * keep the open block
     */
    public opened_block: any;

    /**
     * the subscription to the broadfast service for laoder changes
     */
    public broadcastsubscription: any;

    /**
     * when the admin menu is minimized
     */
    public minimized: boolean = false;

    /**
     * the current admin
     */
    public admincomponent: any = {
        component: 'AdministrationHomeScreen',
        componentconfig: {}
    };

    /**
     * the behaviour subject for component changes
     */
    public admincomponent$: BehaviorSubject<any>;

    public loaded$: BehaviorSubject<boolean>;

    /**
     * a filter string to be applied to the content
     */
    public itemfilter: string = '';

    /**
     * navigates to the route of an admin component
     */
    private router = inject(Router);

    /**
     * the tab the administration is rendered in, for its title, route and tab data
     */
    private navigationtab = inject(navigationtab);

    /**
     * the app data the admin navigation is kept in, also in the IndexedDB, for the app launcher, further admin tabs and page reloads
     */
    private configurationService = inject(configurationService);

    /**
     * true while the admin navigation is requested from the backend
     */
    private isRequestingNavigation: boolean = false;

    constructor(
        public backend: backend,
        public broadcast: broadcast,
        public language: language
    ) {
        // initialize the beh subject
        this.admincomponent$ = new BehaviorSubject<any>(this.admincomponent);

        // load the navigation
        this.loaded$ = new BehaviorSubject<boolean>(false);
        this.loadNavigation();

        // read the navigation again when it is stored or reset
        this.broadcastsubscription = this.configurationService.datachanged$.subscribe(key => {
            if (key === ADMIN_NAVIGATION_DATA_KEY) this.loadNavigation();
        });
    }

    /**
     * make sure we unsubscribe when service is destroyed
     */
    public ngOnDestroy(): void {
        this.broadcastsubscription.unsubscribe();
    }


    /**
     * reads the admin navigation from the app data, requests it from the backend and stores it there when it is not loaded yet or was reset
     */
    public loadNavigation(): void {
        const navigation = this.configurationService.getData(ADMIN_NAVIGATION_DATA_KEY);
        if (Array.isArray(navigation)) {
            this.adminNavigation = navigation;
            this.loading = false;
            this.loaded$.next(true);
            return;
        }

        this.loading = true;
        if (this.isRequestingNavigation) return;

        this.isRequestingNavigation = true;
        this.backend.getRequest('system/spiceui/admin/navigation').pipe(
            finalize(() => this.isRequestingNavigation = false)
        ).subscribe(nav => this.configurationService.setData(ADMIN_NAVIGATION_DATA_KEY, Array.isArray(nav) ? nav : []));
    }

    /**
     * toggles the minimized flag
     */
    public toggleMinimized(){
        this.minimized = !this.minimized;
    }

    /**
     * navigate to the home screen for the admin section
     */
    public navigateHome() {
        this.opened_itemid = null;
        this.admincomponent = {
            component: 'AdministrationHomeScreen',
            componentconfig: {}
        };
        this.admincomponent$.next(this.admincomponent);
    }

    /**
     * returns the admin label for the item with the given id
     *
     * @param itemid
     */
    public getItemLabel(itemid: string): string {
        let adminaction;
        this.opened_block = undefined;
        this.adminNavigation.some(block => {
                adminaction = block.groupcomponents.find(comp => comp.id == itemid);
                if (adminaction) {
                    this.opened_block = block;
                    return true;
                }
            }
        );

        return adminaction?.admin_label;
    }

    /**
     * navigates to the route admin/:componentAction with the id of the given admin component, or shows it directly when the route already names it without further params
     * @param itemid
     */
    public openAdminComponent(itemid: string): void {
        const routeParams = this.navigationtab.activeRoute?.params;

        if (!this.findAdminComponent(component => component.id == itemid) || (routeParams?.componentAction?.trim() == itemid && !routeParams?.id)) {
            this.showAdminComponent(itemid);
        } else {
            this.router.navigate(['/admin', itemid]);
        }
    }

    /**
     * the id of the admin component a route names, by its id or, for links from before the id was used, by its component action (adminaction)
     * @param componentAction
     */
    public getItemIdByRouteParam(componentAction: string): string {
        const routeParam: string = componentAction?.trim();
        return this.findAdminComponent(component => component.id == routeParam)?.id
            ?? this.findAdminComponent(component => component.adminaction?.trim() == routeParam)?.id;
    }

    /**
     * the first admin component of the navigation that matches the given condition
     * @param matches
     */
    private findAdminComponent(matches: (component: AdministrationNavigationComponentI) => boolean): AdministrationNavigationComponentI {
        for (const block of this.adminNavigation) {
            const component = block.groupcomponents.find(matches);
            if (component) return component;
        }
        return undefined;
    }

    /**
     * shows the given admin component and sets the tab title and tab data, does nothing when it is already shown
     * @param itemid
     */
    public showAdminComponent(itemid: string): void {
        if (this.opened_itemid == itemid) return;

        const adminLabel = this.getItemLabel(itemid);
        this.navigationtab.setTabInfo({displayname: this.language.getLabel(adminLabel ? adminLabel : 'LBL_ADMINISTRATION'), displayicon: 'settings'});

        if (this.navigateto(itemid)) {
            this.navigationtab.tabdata = {itemid};
        }
    }

    /**
     * opens the admin component with the given id, opens the home screen instead and returns false when the user has no such component
     * @param itemid
     */
    public navigateto(itemid: string): boolean {

        let adminaction;
        this.adminNavigation.some(block => {
                adminaction = block.groupcomponents.find(comp => comp.id == itemid);
                if (adminaction) {
                    return true;
                }
            }
        );

        if (!adminaction?.component) {
            this.navigateHome();
            return false;
        }

        this.admincomponent = adminaction;
        if ( !this.admincomponent.componentconfig.label ) this.admincomponent.componentconfig.label = this.admincomponent.admin_label;
        this.admincomponent$.next(this.admincomponent);
        this.opened_itemid = itemid;
        return true;
    }


    /**
     * returns the filtered navigation
     */
    get navigationGroups() {
        // check if we have a filter .. if not just return the complete tree
        if (this.itemfilter == '' || this.minimized) {
            return this.adminNavigation;
        }

        // filter the tree
        let groups = [];
        for (let group of this.adminNavigation) {
            // check if the group mnatches .. if yes return the complete group
            if (
                (group.label && this.language.getLabel(group.label).toLowerCase().indexOf(this.itemfilter.toLowerCase()) >= 0) ||
                (group.label && this.language.getLabel(group.label, '', 'long').toLowerCase().indexOf(this.itemfilter.toLowerCase()) >= 0)
            ) {
                groups.push(group);
            } else {
                // search if we find any component that matches
                let filteredcompopnents = [];
                for (let groupcomponent of group.groupcomponents) {
                    let splited = this.itemfilter.split(' ');
                    if (splited.every(filter => this.language.getLabel(groupcomponent.admin_label).toLowerCase().indexOf(filter.toLowerCase()) >= 0 || groupcomponent.admin_label.toLowerCase().indexOf(filter.toLowerCase()) >= 0)) {
                        filteredcompopnents.push(groupcomponent);
                    }
                }
                // if we did find at least one component ... add the group with the filtered components
                if (filteredcompopnents.length > 0) {
                    groups.push({
                        id: group.id,
                        name: group.name,
                        label: group.label,
                        groupcomponents: filteredcompopnents
                    });
                }
            }
        }

        return groups;
    }

}
