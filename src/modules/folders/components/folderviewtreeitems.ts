import {Component, effect, ElementRef, input, output, viewChild} from "@angular/core";
import {FolderTreeRowI} from "../interfaces/folders.interfaces";

/**
 * renders the content of one folder tree row: chevron, folder icon, and the name or its rename input
 */
@Component({
    selector: "folder-view-tree-item",
    templateUrl: "../templates/folderviewitems.html",
    standalone: false
})
export class FolderViewTreeItems {

    /**
     * the row to render
     */
    public row = input.required<FolderTreeRowI>();

    /**
     * true while the name is edited inline
     */
    public isEditing = input<boolean>(false);

    /**
     * the number of documents in the folder, shown next to its name
     */
    public count = input<number>();

    /**
     * emits when the subfolders are shown or hidden
     */
    public toggle$ = output<void>();

    /**
     * emits the entered name when the inline rename is confirmed
     */
    public nameCommit$ = output<string>();

    /**
     * emits when the inline rename is cancelled
     */
    public nameCancel$ = output<void>();

    /**
     * the inline rename input
     */
    private nameInput = viewChild<ElementRef<HTMLInputElement>>('nameInput');

    /**
     * true once the current rename was confirmed or cancelled, so the blur that follows does not commit it a second time
     */
    private isEditClosed = false;

    constructor() {
        effect(() => {
            const nameInput = this.nameInput()?.nativeElement;
            if (!nameInput) return;

            this.isEditClosed = false;
            nameInput.focus();
            nameInput.select();
        });
    }

    /**
     * shows or hides the subfolders without selecting the row
     * @param event
     */
    public toggle(event: MouseEvent): void {
        event.stopPropagation();
        this.toggle$.emit();
    }

    /**
     * confirms the rename on enter and cancels it on escape
     * @param event
     */
    public handleNameKey(event: KeyboardEvent): void {
        event.stopPropagation();
        if (event.key == 'Enter') this.commitName();
        if (event.key == 'Escape') this.cancelName();
    }

    /**
     * emits the entered name, an empty name cancels the rename
     */
    public commitName(): void {
        if (this.isEditClosed) return;
        this.isEditClosed = true;

        const name = this.nameInput()?.nativeElement.value.trim();
        if (name) {
            this.nameCommit$.emit(name);
        } else {
            this.nameCancel$.emit();
        }
    }

    /**
     * cancels the rename
     */
    public cancelName(): void {
        if (this.isEditClosed) return;
        this.isEditClosed = true;
        this.nameCancel$.emit();
    }
}
