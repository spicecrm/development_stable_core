/**
 * @module GlobalComponents
 */
import {Component, DestroyRef, computed, inject, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {filter} from 'rxjs/operators';
import {Router} from '@angular/router';
import {broadcast} from '../../services/broadcast.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {userpreferences} from '../../services/userpreferences.service';
import {GlobalRoleMenuItemI, GlobalUserRoleI} from '../interfaces/globalcomponents.interfaces';

/**
 * the name of the active role in the header with a dropdown on hover to switch to another assigned role
 */
@Component({
    selector: 'global-app-launcher-role-menu',
    templateUrl: '../templates/globalapplauncherrolemenu.html',
    host: {
        'class': 'slds-context-bar__dropdown-trigger slds-dropdown-trigger slds-grid slds-grid_vertical-align-center',
        '[class.slds-dropdown-trigger_hover]': '!isClosedUntilLeave()',
        '[class.slds-dropdown-trigger_click]': 'isClosedUntilLeave()',
        '[class.slds-hide]': '!hasMultipleRoles()',
        '(mouseleave)': 'isClosedUntilLeave.set(false)'
    },
    standalone: false
})
export class GlobalAppLauncherRoleMenu {

    /**
     * the roles assigned to the user
     */
    public roles = signal<GlobalUserRoleI[]>([]);

    /**
     * the id of the active role
     */
    public activeRoleId = signal<string>(undefined);

    /**
     * true after a role was picked, keeps the dropdown closed until the mouse leaves the role name
     */
    public isClosedUntilLeave = signal<boolean>(false);

    /**
     * the roles with their labels translated for the dropdown
     */
    public menuItems = computed<GlobalRoleMenuItemI[]>(() => this.roles().map(role => this.buildMenuItem(role)));

    /**
     * true when the user has more than one role, the role is not shown otherwise
     */
    public hasMultipleRoles = computed<boolean>(() => this.roles().length > 1);

    /**
     * the translated name of the active role
     */
    public activeRoleName = computed<string>(() => this.menuItems().find(item => item.id === this.activeRoleId())?.name ?? '');

    /**
     * the metadata holding the roles and the active role
     */
    private metadata = inject(metadata);

    /**
     * translates the role labels
     */
    private language = inject(language);

    /**
     * stores the chosen role as preference
     */
    private userpreferences = inject(userpreferences);

    /**
     * the app wide event bus
     */
    private broadcast = inject(broadcast);

    /**
     * navigates home when the role name is clicked
     */
    private router = inject(Router);

    /**
     * cleans up the broadcast subscription
     */
    private destroyRef = inject(DestroyRef);

    constructor() {
        this.loadRoles();
        this.broadcast.message$.pipe(
            filter(message => message.messagetype === 'applauncher.setrole' || message.messagetype === 'loader.reloaded'),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.loadRoles());
    }

    /**
     * navigates to the home screen
     */
    public navigateHome(): void {
        this.router.navigate(['module/Home']);
    }

    /**
     * activates the given role, stores it as preference and broadcasts the change, closes the dropdown, does nothing else for the active role
     * @param roleId
     */
    public selectRole(roleId: string): void {
        this.isClosedUntilLeave.set(true);
        if (roleId === this.activeRoleId() || !this.metadata.setActiveRole(roleId)) return;

        this.userpreferences.setPreference('userrole', roleId);
        this.broadcast.broadcastMessage('applauncher.setrole', roleId);
    }

    /**
     * reads the roles and the active role from the metadata
     */
    private loadRoles(): void {
        this.roles.set(this.metadata.getRoles() ?? []);
        this.activeRoleId.set(this.metadata.getActiveRole().id);
    }

    /**
     * translates the labels of a role for the dropdown
     * @param role
     */
    private buildMenuItem(role: GlobalUserRoleI): GlobalRoleMenuItemI {
        const name = role.label ? this.language.getLabel(role.label) : role.name;
        const description = role.label ? this.language.getLabel(role.label, '', 'long') : '';

        return {
            id: role.id,
            name,
            initials: role.label ? this.language.getLabel(role.label, '', 'short') : role.name?.substring(0, 2),
            description: description === name ? '' : description,
            icon: role.icon
        };
    }
}
