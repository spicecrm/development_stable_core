/**
 * @module GlobalComponents
 */
import {Component, ComponentRef, ElementRef, computed, inject, signal, viewChild, viewChildren} from '@angular/core';
import {Router} from '@angular/router';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {session} from '../../services/session.service';
import {ADMIN_NAVIGATION_DATA_KEY, configurationService} from '../../services/configuration.service';
import {GlobalAdminNavigationGroupI, GlobalAppLauncherTileI} from '../interfaces/globalcomponents.interfaces';

/**
 * the app launcher dialog with the modules of the user, the workbench and the admin components matching the search, navigable with the keyboard
 */
@Component({
    selector: 'global-app-launcher-dialog',
    templateUrl: '../templates/globalapplauncherdialog.html',
    standalone: false
})
export class GlobalAppLauncherDialog {

    /**
     * the reference of the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the search term entered by the user
     */
    public searchTerm = signal<string>('');

    /**
     * true while the search input has the focus, the first result is highlighted then
     */
    public isSearchFocused = signal<boolean>(false);

    /**
     * true when the user may open the workbench
     */
    public hasWorkbenchAccess: boolean;

    /**
     * the module tiles matching the search, the workbench tile sorted in
     */
    public tiles = computed<GlobalAppLauncherTileI[]>(() => this.buildTiles(this.searchTerm().trim().toLowerCase()));

    /**
     * the admin components whose name matches the search, as tiles
     */
    public adminTiles = computed<GlobalAppLauncherTileI[]>(() => this.findAdminComponents(this.searchTerm().trim().toLowerCase()));

    /**
     * all results in the order they are shown and navigated: the module tiles, then the admin component tiles
     */
    public results = computed<GlobalAppLauncherTileI[]>(() => [...this.tiles(), ...this.adminTiles()]);

    /**
     * the position of the first admin component tile in the results, where the workbench heading is shown, -1 without admin components
     */
    public adminStartIndex = computed<number>(() => this.adminTiles().length > 0 ? this.tiles().length : -1);

    /**
     * true when the first result is opened by Enter in the search input
     */
    public isFirstResultHighlighted = computed<boolean>(() => this.isSearchFocused() && this.searchTerm().trim() !== '');

    /**
     * the search input
     */
    private searchInput = viewChild<ElementRef<HTMLInputElement>>('searchInput');

    /**
     * the buttons of all results, the tiles first, then the admin components
     */
    private resultButtons = viewChildren<ElementRef<HTMLElement>>('resultButton');

    /**
     * the metadata with the modules of the user
     */
    private metadata = inject(metadata);

    /**
     * translates the module names and admin labels
     */
    private language = inject(language);

    /**
     * navigates to the chosen result
     */
    private router = inject(Router);

    /**
     * the current user session, for the workbench access
     */
    private session = inject(session);

    /**
     * the app data holding the admin navigation, once the workbench requested it
     */
    private configurationService = inject(configurationService);

    /**
     * the admin groups with the admin components the user may open, read once from the app data, empty until the workbench was opened
     */
    private adminNavigation: GlobalAdminNavigationGroupI[];

    /**
     * the visible modules of the user as tiles, built once since they do not change while the dialog is open
     */
    private moduleTiles: GlobalAppLauncherTileI[];

    /**
     * the admin components the user may open as tiles, built once since they do not change while the dialog is open
     */
    private adminComponentTiles: GlobalAppLauncherTileI[];

    constructor() {
        this.hasWorkbenchAccess = !!this.session.authData.admin || !!this.session.authData.can_be_admin || !!this.metadata.checkModuleAcl('Administration');
        const adminNavigation = this.configurationService.getData(ADMIN_NAVIGATION_DATA_KEY);
        this.adminNavigation = Array.isArray(adminNavigation) ? adminNavigation : [];
        this.moduleTiles = this.buildModuleTiles();
        this.adminComponentTiles = this.buildAdminComponentTiles();
    }

    /**
     * sets the search term
     * @param searchTerm
     */
    public setSearchTerm(searchTerm: string): void {
        this.searchTerm.set(searchTerm ?? '');
    }

    /**
     * closes the dialog
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * navigates to the route of the given module or admin component tile and closes the dialog
     * @param tile
     */
    public openTile(tile: GlobalAppLauncherTileI): void {
        this.router.navigate(tile.route);
        this.close();
    }

    /**
     * moves the focus to the first result on arrow down, to the result after the highlighted first one on arrow right at the end of the search term, and opens the first result on Enter
     * @param event
     */
    public onSearchKeyDown(event: KeyboardEvent): void {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            this.focusResult(0);
        } else if (event.key === 'ArrowRight' && this.isFirstResultHighlighted() && this.isCursorAtEnd()) {
            event.preventDefault();
            this.focusResult(Math.min(1, this.resultButtons().length - 1));
        } else if (event.key === 'Enter' && this.searchTerm().trim() !== '') {
            event.preventDefault();
            this.resultButtons()[0]?.nativeElement.click();
        }
    }

    /**
     * moves the focus with the arrow keys: left and right to the previous or next result, up and down to the nearest result in the row above or below, from the top row back to the search input
     * @param event
     * @param index the position of the focused result
     */
    public onResultKeyDown(event: KeyboardEvent, index: number): void {
        switch (event.key) {
            case 'ArrowRight':
                event.preventDefault();
                this.focusResult((index + 1) % this.resultButtons().length);
                break;
            case 'ArrowLeft':
                event.preventDefault();
                index === 0 ? this.focusSearch() : this.focusResult(index - 1);
                break;
            case 'ArrowDown':
                event.preventDefault();
                this.focusResult(this.findResultInRow(index, 'below'));
                break;
            case 'ArrowUp': {
                event.preventDefault();
                const indexAbove = this.findResultInRow(index, 'above');
                indexAbove < 0 ? this.focusSearch() : this.focusResult(indexAbove);
                break;
            }
        }
    }

    /**
     * called by the modal service on Escape, moves the focus back to the search input instead of closing when a result has the focus
     */
    public onModalEscX(): boolean {
        if (this.isSearchFocused()) return true;

        this.focusSearch();
        return false;
    }

    /**
     * moves the focus to the search input
     */
    private focusSearch(): void {
        this.searchInput()?.nativeElement.focus();
    }

    /**
     * true when the cursor stands at the end of the search input with no text selected
     */
    private isCursorAtEnd(): boolean {
        const input = this.searchInput()?.nativeElement;
        return !!input && input.selectionStart === input.value.length && input.selectionEnd === input.value.length;
    }

    /**
     * moves the focus to the result at the given position
     * @param index
     */
    private focusResult(index: number): void {
        this.resultButtons()[index]?.nativeElement.focus();
    }

    /**
     * the position of the result in the nearest row above or below the given one that is horizontally closest to it, -1 when there is no such row
     * @param index the position of the focused result
     * @param direction
     */
    private findResultInRow(index: number, direction: 'above' | 'below'): number {
        const rects = this.resultButtons().map(button => button.nativeElement.getBoundingClientRect());
        const current = rects[index];
        const isInDirection = (rect: DOMRect): boolean => direction === 'below' ? rect.top >= current.bottom - 1 : rect.bottom <= current.top + 1;

        const candidates = rects.map((rect, position) => ({rect, position})).filter(candidate => isInDirection(candidate.rect));
        if (candidates.length === 0) return -1;

        const rowTop = direction === 'below' ? Math.min(...candidates.map(c => c.rect.top)) : Math.max(...candidates.map(c => c.rect.top));
        const center = current.left + current.width / 2;

        return candidates
            .filter(candidate => Math.abs(candidate.rect.top - rowTop) < 1)
            .reduce((closest, candidate) => Math.abs(candidate.rect.left + candidate.rect.width / 2 - center) < Math.abs(closest.rect.left + closest.rect.width / 2 - center) ? candidate : closest)
            .position;
    }

    /**
     * the module tiles and the workbench tile whose name matches the search, sorted by name
     * @param term the lower case search term
     */
    private buildTiles(term: string): GlobalAppLauncherTileI[] {
        const tiles = this.moduleTiles.filter(tile => tile.searchText.includes(term));

        const workbenchLabel = this.language.getLabel('LBL_WORKBENCH');
        const workbenchSearchText = this.buildSearchText([workbenchLabel, 'Administration']);
        if (this.hasWorkbenchAccess && workbenchSearchText.includes(term)) {
            tiles.push({id: 'Administration', module: 'Administration', icon: 'settings', label: workbenchLabel, title: workbenchLabel, searchText: workbenchSearchText, route: ['/admin']});
        }

        return tiles.sort((a, b) => this.language.compareStrings(a.label, b.label));
    }

    /**
     * the visible modules the user may list as tiles, searchable by their translated and their technical name
     */
    private buildModuleTiles(): GlobalAppLauncherTileI[] {
        return this.metadata.getModules()
            .filter(module => this.isModuleVisible(module))
            .map(module => {
                const label = this.language.getModuleName(module) ?? module;
                return {
                    id: module,
                    module,
                    icon: '',
                    label,
                    title: this.language.getModuleName(module, false, 'long'),
                    searchText: this.buildSearchText([label, module]),
                    route: ['/module/' + module]
                };
            });
    }

    /**
     * the admin components the user may open as tiles, searchable by their translated label and their component action
     */
    private buildAdminComponentTiles(): GlobalAppLauncherTileI[] {
        return this.adminNavigation.flatMap(group => group.groupcomponents.map(component => {
            const label = this.language.getLabel(component.admin_label);
            return {
                id: component.id,
                module: '',
                icon: component.icon || 'empty',
                label,
                title: label,
                searchText: this.buildSearchText([label, component.adminaction]),
                route: ['/admin', component.adminaction?.trim() || component.id]
            };
        }));
    }

    /**
     * the lower case text a tile is searched in, joined from the given names
     * @param names
     */
    private buildSearchText(names: string[]): string {
        return names.filter(name => !!name).join(' ').toLowerCase();
    }

    /**
     * true when the module is visible to the user and the user may list it
     * @param module
     */
    private isModuleVisible(module: string): boolean {
        const moduleDefs = this.metadata.getModuleDefs(module);

        return !!moduleDefs?.visible
            && (!moduleDefs.visibleaclaction || this.metadata.checkModuleAcl(module, moduleDefs.visibleaclaction))
            && this.metadata.checkModuleAcl(module, 'list');
    }

    /**
     * the admin component tiles whose search text contains the search term, empty without a term or workbench access
     * @param term the lower case search term
     */
    private findAdminComponents(term: string): GlobalAppLauncherTileI[] {
        if (!term || !this.hasWorkbenchAccess) return [];

        return this.adminComponentTiles.filter(tile => tile.searchText.includes(term));
    }
}
