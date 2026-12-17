/**
 * @module GlobalComponents
 */
import {Component, ComponentRef, inject, input} from '@angular/core';
import {modal} from '../../services/modal.service';

/**
 * renders the app launcher button and the role menu, opens the app launcher dialog on click, Ctrl+Space or a double Shift
 */
@Component({
    selector: 'global-app-launcher',
    templateUrl: '../templates/globalapplauncher.html',
    host: {
        'class': 'slds-context-bar__primary slds-context-bar__item_divider-right',
        '(document:keydown)': 'onDocumentKeyDown($event)',
        '(document:keyup)': 'onDocumentKeyUp($event)',
        '(document:mousedown)': 'resetShiftSequence()'
    },
    standalone: false
})
export class GlobalAppLauncher {

    /**
     * true when the global header is collapsed, the role menu is hidden then
     */
    public isHeaderCollapsed = input<boolean>(false);

    /**
     * opens the app launcher dialog
     */
    private modal = inject(modal);

    /**
     * true while the app launcher dialog is open, so a shortcut does not open a second one
     */
    private isLauncherOpen: boolean = false;

    /**
     * true while Shift is held without any other key or click
     */
    private isShiftAlone: boolean = false;

    /**
     * the time the last lone Shift was released, 0 when no Shift counts
     */
    private lastShiftUp: number = 0;

    /**
     * opens the app launcher dialog unless it is already open
     */
    public showAppLauncher(): void {
        if (this.isLauncherOpen) return;

        this.isLauncherOpen = true;
        this.modal.openModal('GlobalAppLauncherDialog').subscribe({
            next: (dialog: ComponentRef<unknown> | false) => {
                if (dialog) {
                    dialog.onDestroy(() => this.isLauncherOpen = false);
                } else {
                    this.isLauncherOpen = false;
                }
            },
            error: () => this.isLauncherOpen = false
        });
    }

    /**
     * opens the launcher on Ctrl+Space and tracks whether Shift is pressed alone
     * @param event
     */
    public onDocumentKeyDown(event: KeyboardEvent): void {
        if (event.ctrlKey && event.code === 'Space') {
            event.preventDefault();
            this.resetShiftSequence();
            this.showAppLauncher();
            return;
        }

        if (event.key !== 'Shift') {
            this.resetShiftSequence();
        } else if (!event.repeat) {
            this.isShiftAlone = true;
        }
    }

    /**
     * opens the launcher when a lone Shift is released for the second time within 300 ms
     * @param event
     */
    public onDocumentKeyUp(event: KeyboardEvent): void {
        if (event.key !== 'Shift' || !this.isShiftAlone) return;

        this.isShiftAlone = false;
        const now = Date.now();
        if (now - this.lastShiftUp < 300) {
            this.lastShiftUp = 0;
            this.showAppLauncher();
        } else {
            this.lastShiftUp = now;
        }
    }

    /**
     * forgets a pending Shift, called when another key or the mouse is used in between
     */
    public resetShiftSequence(): void {
        this.isShiftAlone = false;
        this.lastShiftUp = 0;
    }
}
