/**
 * @module AdminComponentsModule
 */
import {ChangeDetectionStrategy, Component, signal} from '@angular/core';
import {LoginManagementTabI} from '../interfaces/admincomponents.interfaces';
import {LoginTemplatesService} from '../services/logintemplates.service';

/**
 * administration screen for the login settings, organized in tabs: password, two factor authentication, login restrictions, white and black listed IP addresses and blocked users
 */
@Component({
    selector: 'administration-login-management',
    templateUrl: '../templates/administrationloginmanagement.html',
    // stays eager as long as the components in the tabs hold their state in plain properties
    changeDetection: ChangeDetectionStrategy.Eager,
    providers: [LoginTemplatesService],
    standalone: false
})
export class AdministrationLoginManagement {

    /**
     * the tabs of the screen in the order they are displayed
     */
    public tabs: LoginManagementTabI[] = [
        {id: 'password', label: 'LBL_PASSWORD'},
        {id: 'twofactor', label: 'LBL_2FA_AUTHENTICATION'},
        {id: 'restrictions', label: 'LBL_LOGIN_RESTRICTIONS'},
        {id: 'blockedusers', label: 'LBL_BLOCKED_USERS'},
        {id: 'whitelist', label: 'LBL_WHITE_LISTED_IPADDRESSES'},
        {id: 'blacklist', label: 'LBL_BLACK_LISTED_IPADDRESSES'},
    ];

    /**
     * the id of the displayed tab
     */
    public activeTab = signal<LoginManagementTabI['id']>('password');
}
