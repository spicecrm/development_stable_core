import {Component, computed, DestroyRef, ElementRef, inject, OnInit, output, Renderer2, signal, viewChildren} from "@angular/core";
import {takeUntilDestroyed} from "@angular/core/rxjs-interop";
import {CdkDrag, CdkDragDrop} from "@angular/cdk/drag-drop";
import {filter, switchMap, take} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {modellist} from '../../../services/modellist.service';
import {language} from "../../../services/language.service";
import {toast} from "../../../services/toast.service";
import {modal} from "../../../services/modal.service";
import {modelutilities} from "../../../services/modelutilities.service";
import {helper} from '../../../services/helper.service';
import {model} from '../../../services/model.service';
import {DraggedRecordI, FolderContextMenuI, FolderI, FolderTreeRowI} from "../interfaces/folders.interfaces";

/**
 * folder tree of the documents, with a root for the documents without a folder, a context menu to create, rename and delete folders, keyboard navigation and documents dropped onto a folder
 */
@Component({
    selector: "folder-view-tree",
    templateUrl: "../templates/folderviewtree.html",
    standalone: false
})
export class FolderViewTree implements OnInit {

    /**
     * emits the id of the selected folder, an empty string for the documents without a folder
     */
    public folderSelect$ = output<string>();

    /**
     * the module the folders belong to
     */
    private static readonly MODULE = 'Documents';

    /**
     * all folders of the module
     */
    public folders = signal<FolderI[]>([]);

    /**
     * the ids of the expanded rows, the empty string is the root
     */
    public expandedIds = signal<string[]>(['']);

    /**
     * the id of the selected row, null while nothing is selected
     */
    public selectedId = signal<string | null>(null);

    /**
     * the id of the folder whose name is edited inline
     */
    public editingId = signal<string | null>(null);

    /**
     * the id of the row a document is dragged over
     */
    public dropTargetId = signal<string | null>(null);

    /**
     * the open context menu, null while it is closed
     */
    public contextMenu = signal<FolderContextMenuI | null>(null);

    /**
     * the number of documents directly in each folder from the folder aggregate of the list, the empty string for the documents without a folder
     */
    public folderCounts = signal<Record<string, number>>({});

    /**
     * lets a folder accept a dragged record only when the user may edit it
     */
    public canDropRecord = (drag: CdkDrag<DraggedRecordI>): boolean => !!drag.data?.acl?.edit;

    /**
     * true while the folders are loaded
     */
    public isLoading = signal<boolean>(true);

    /**
     * the folders grouped by the id of their parent, the empty string for the top level, each group sorted by name
     */
    private foldersByParent = computed(() => {
        const groups: Record<string, FolderI[]> = {};
        for (const folder of this.folders()) {
            (groups[folder.parent_id || ''] ??= []).push(folder);
        }
        Object.values(groups).forEach(group => group.sort((a, b) => a.name.localeCompare(b.name, undefined, {sensitivity: 'base'})));
        return groups;
    });

    /**
     * the visible rows in display order, the root first
     */
    public rows = computed<FolderTreeRowI[]>(() => {
        const isRootExpanded = this.expandedIds().includes('');
        const rows: FolderTreeRowI[] = [{
            id: '',
            name: this.language.getModuleName(FolderViewTree.MODULE),
            level: 1,
            isRoot: true,
            hasChildren: !!this.foldersByParent()['']?.length,
            isExpanded: isRootExpanded
        }];
        if (isRootExpanded) this.addChildRows('', 2, rows);
        return rows;
    });

    /**
     * the rendered rows, to move the focus with the keyboard
     */
    private rowElements = viewChildren<ElementRef<HTMLElement>>('treeRow');

    /**
     * the id of a folder created inline that is not saved yet
     */
    private unsavedFolderId: string | null = null;

    /**
     * removes the listeners that close the open context menu
     */
    private removeMenuListeners: (() => void)[] = [];

    /**
     * the renderer, for the listeners that close the context menu
     */
    private renderer = inject(Renderer2);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the list the selected folder filters
     */
    private modellist = inject(modellist);

    /**
     * the language service
     */
    public language = inject(language);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the model utilities, for new ids
     */
    private modelutilities = inject(modelutilities);

    /**
     * the helper service, for the aggregate encoding
     */
    private helper = inject(helper);

    /**
     * the model that carries the selected folder for new documents
     */
    private model = inject(model);

    constructor() {
        inject(DestroyRef).onDestroy(() => {
            this.closeContextMenu();
            this.removeFolderFilter();
        });

        this.modellist.listDataChanged$.pipe(takeUntilDestroyed()).subscribe(() => this.readFolderCounts());
    }

    /**
     * loads the folders and selects the folder the list is filtered to, or the root when the list has no folder filter
     */
    public ngOnInit(): void {
        this.backend.getRequest('module/Folders/' + FolderViewTree.MODULE).pipe(take(1)).subscribe(data => {
            this.folders.set(data.list);
            this.isLoading.set(false);
            this.readFolderCounts();

            const folderId = this.getFolderIdFromList() ?? '';
            this.expandAncestors(folderId);
            this.select(folderId);
        });
    }

    /**
     * selects a row and filters the list to its documents
     * @param id
     */
    public select(id: string): void {
        this.folderSelect$.emit(id);
        if (id === this.selectedId()) return;

        this.selectedId.set(id);
        this.setAggregate(id);
        this.model.setField('folder_id', id);
    }

    /**
     * shows or hides the subfolders of a row, the empty string toggles the root; collapsing a row with the selection inside selects the row
     * @param id
     */
    public toggle(id: string): void {
        const isCollapsing = this.expandedIds().includes(id);
        this.expandedIds.update(ids => isCollapsing ? ids.filter(expandedId => expandedId !== id) : [...ids, id]);
        if (isCollapsing && this.isInside(this.selectedId(), id)) this.select(id);
    }

    /**
     * creates a folder below the given parent and starts its inline rename, it is saved when the name is confirmed
     * @param parentId
     */
    public addFolder(parentId: string): void {
        this.cancelUnsavedFolder();

        const folder: FolderI = {
            id: this.modelutilities.generateGuid(),
            name: this.language.getLabel('LBL_NEW_FOLDER'),
            parent_id: parentId || undefined
        };
        this.unsavedFolderId = folder.id;
        this.folders.update(folders => [...folders, folder]);
        if (!this.expandedIds().includes(parentId)) this.toggle(parentId);
        this.select(folder.id);
        this.editingId.set(folder.id);
    }

    /**
     * starts the inline rename of a folder
     * @param id
     */
    public startRename(id: string): void {
        if (id) this.editingId.set(id);
    }

    /**
     * saves the name entered inline, creating the folder when it is new
     * @param id
     * @param name
     */
    public commitName(id: string, name: string): void {
        this.editingId.set(null);

        const folder = this.folders().find(f => f.id === id);
        if (!folder) return;

        const isNew = id === this.unsavedFolderId;
        if (!isNew && folder.name === name) return;

        const previousName = folder.name;
        this.setFolderName(id, name);
        this.unsavedFolderId = null;

        const body = isNew ? {id, name, parent_id: folder.parent_id, module: FolderViewTree.MODULE} : {name};
        this.backend.postRequest('module/Folders/' + id, {}, body).pipe(take(1)).subscribe({
            error: () => {
                this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error');
                isNew ? this.removeFolders(id) : this.setFolderName(id, previousName);
            }
        });
    }

    /**
     * ends the inline rename without saving, a new folder is discarded
     */
    public cancelName(): void {
        const editedId = this.editingId();
        this.editingId.set(null);

        if (editedId && editedId === this.unsavedFolderId) {
            this.cancelUnsavedFolder();
        } else {
            this.focusRow(editedId);
        }
    }

    /**
     * deletes a folder with all its subfolders after a confirmation, a folder holding documents in it or in a subfolder is kept
     * @param id
     */
    public deleteFolder(id: string): void {
        if (!id || this.hasDocuments(id)) return;

        this.modal.confirm('MSG_DELETE_FOLDER_CONFIRM', 'LBL_DELETE').pipe(
            take(1),
            filter(Boolean),
            switchMap(() => this.backend.deleteRequest('module/Folders/' + id))
        ).subscribe({
            next: () => this.removeFolders(id),
            error: () => this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error')
        });
    }

    /**
     * moves a document dropped onto a row into that folder, when the user may edit the document
     * @param dropEvent
     * @param folderId
     */
    public drop(dropEvent: CdkDragDrop<unknown, unknown, DraggedRecordI>, folderId: string): void {
        this.dropTargetId.set(null);

        const documentId = dropEvent.item.data?.id;
        if (!documentId || !dropEvent.item.data.acl?.edit) return;

        this.backend.postRequest('module/' + FolderViewTree.MODULE + '/' + documentId, {}, {folder_id: folderId}).pipe(take(1)).subscribe(() => {
            // give the full text index a moment before the list is reloaded
            window.setTimeout(() => this.modellist.reLoadList(true), 500);
        });
    }

    /**
     * moves the selection and expands or collapses rows with the keyboard, as in a file explorer
     * @param event
     */
    public handleKeydown(event: KeyboardEvent): void {
        if (this.editingId() !== null) return;

        const rows = this.rows();
        const index = rows.findIndex(row => row.id === (this.selectedId() ?? ''));
        const row = rows[index];
        if (!row) return;

        switch (event.key) {
            case 'ArrowDown':
                this.selectRowAt(index + 1);
                break;
            case 'ArrowUp':
                this.selectRowAt(index - 1);
                break;
            case 'ArrowRight':
                if (row.hasChildren && !row.isExpanded) this.toggle(row.id);
                else if (row.hasChildren) this.selectRowAt(index + 1);
                break;
            case 'ArrowLeft':
                if (row.hasChildren && row.isExpanded) this.toggle(row.id);
                else if (!row.isRoot) this.selectRowAt(rows.findIndex(r => r.id === this.getParentId(row.id)));
                break;
            case 'ContextMenu':
                this.openContextMenuOnRow(index);
                break;
            case 'F10':
                if (!event.shiftKey) return;
                this.openContextMenuOnRow(index);
                break;
            case 'F2':
                this.startRename(row.id);
                break;
            case 'Delete':
                this.deleteFolder(row.id);
                break;
            default:
                return;
        }
        event.preventDefault();
    }

    /**
     * opens the context menu at the mouse, on a row it also selects the row
     * @param event
     * @param folderId the row the menu is opened on, null for the empty area of the tree
     */
    public openContextMenu(event: MouseEvent, folderId: string | null): void {
        event.preventDefault();
        event.stopPropagation();
        if (this.editingId() !== null) return;

        if (folderId !== null) this.select(folderId);
        this.showContextMenu({folderId, isDeletable: !this.hasDocuments(folderId ?? ''), x: event.clientX, y: event.clientY});
    }

    /**
     * runs the chosen context menu action on the folder the menu was opened on, a new folder from the empty area goes to the top level
     * @param action
     */
    public runMenuAction(action: 'add' | 'rename' | 'delete'): void {
        const folderId = this.contextMenu()?.folderId ?? '';
        this.closeContextMenu();

        if (action == 'add') this.addFolder(folderId);
        if (action == 'rename') this.startRename(folderId);
        if (action == 'delete') this.deleteFolder(folderId);
    }

    /**
     * closes the context menu and stops listening for the events that close it
     */
    public closeContextMenu(): void {
        this.contextMenu.set(null);
        this.removeMenuListeners.forEach(removeListener => removeListener());
        this.removeMenuListeners = [];
    }

    /**
     * returns true when the folder or one of its subfolders holds documents
     * @param id
     */
    private hasDocuments(id: string): boolean {
        const counts = this.folderCounts();
        return [id, ...this.getDescendantIds(id)].some(folderId => (counts[folderId] ?? 0) > 0);
    }

    /**
     * keeps a second click of a double click from selecting the row text
     * @param event
     */
    public preventTextSelection(event: MouseEvent): void {
        if (event.detail > 1) event.preventDefault();
    }

    /**
     * opens the context menu below the row at the given position, for the keyboard
     * @param index
     */
    private openContextMenuOnRow(index: number): void {
        const rect = this.rowElements()[index]?.nativeElement.getBoundingClientRect();
        if (!rect) return;

        const folderId = this.rows()[index].id;
        this.showContextMenu({folderId, isDeletable: !this.hasDocuments(folderId), x: rect.left + rect.width / 4, y: rect.bottom});
    }

    /**
     * shows the context menu and closes it again on the next click, right click elsewhere, escape, scroll or resize
     * @param menu
     */
    private showContextMenu(menu: FolderContextMenuI): void {
        this.closeContextMenu();
        this.contextMenu.set(menu);

        const close = () => this.closeContextMenu();
        this.removeMenuListeners = [
            this.renderer.listen('document', 'click', close),
            this.renderer.listen('document', 'contextmenu', close),
            this.renderer.listen('document', 'keydown', (event: KeyboardEvent) => event.key == 'Escape' && close()),
            this.renderer.listen('window', 'resize', close),
            this.renderer.listen('window', 'wheel', close)
        ];
    }

    /**
     * appends the rows of the subfolders of a folder, and of their expanded subfolders
     * @param parentId
     * @param level
     * @param rows
     */
    private addChildRows(parentId: string, level: number, rows: FolderTreeRowI[]): void {
        for (const folder of this.foldersByParent()[parentId] ?? []) {
            const isExpanded = this.expandedIds().includes(folder.id);
            rows.push({
                id: folder.id,
                name: folder.name,
                level,
                isRoot: false,
                hasChildren: !!this.foldersByParent()[folder.id]?.length,
                isExpanded
            });
            if (isExpanded) this.addChildRows(folder.id, level + 1, rows);
        }
    }

    /**
     * selects the row at the given position and moves the focus to it
     * @param index
     */
    private selectRowAt(index: number): void {
        const row = this.rows()[index];
        if (!row) return;

        this.select(row.id);
        this.rowElements()[index]?.nativeElement.focus();
    }

    /**
     * moves the focus to the row of the given folder
     * @param id
     */
    private focusRow(id: string | null): void {
        const index = this.rows().findIndex(row => row.id === (id ?? ''));
        this.rowElements()[index]?.nativeElement.focus();
    }

    /**
     * returns the id of the parent row of a folder, the empty string for the root
     * @param id
     */
    private getParentId(id: string): string {
        return this.folders().find(folder => folder.id === id)?.parent_id || '';
    }

    /**
     * returns true when the folder lies somewhere below the given row, the empty string stands for the root
     * @param folderId
     * @param rowId
     */
    private isInside(folderId: string | null, rowId: string): boolean {
        if (!folderId) return false;

        for (let parentId = this.getParentId(folderId); ; parentId = this.getParentId(parentId)) {
            if (parentId === rowId) return true;
            if (!parentId) return false;
        }
    }

    /**
     * expands every folder above the given one so it is visible
     * @param id
     */
    private expandAncestors(id: string): void {
        const ancestors: string[] = [];
        for (let parentId = this.getParentId(id); parentId; parentId = this.getParentId(parentId)) {
            ancestors.push(parentId);
        }
        this.expandedIds.update(ids => [...new Set([...ids, ...ancestors])]);
    }

    /**
     * changes the name of a folder in the tree
     * @param id
     * @param name
     */
    private setFolderName(id: string, name: string): void {
        this.folders.update(folders => folders.map(folder => folder.id === id ? {...folder, name} : folder));
    }

    /**
     * returns the ids of all folders below the given one
     * @param id
     */
    private getDescendantIds(id: string): string[] {
        const descendantIds = new Set<string>();
        let isGrowing = true;
        while (isGrowing) {
            const before = descendantIds.size;
            this.folders().forEach(folder => {
                if (folder.parent_id && (folder.parent_id === id || descendantIds.has(folder.parent_id))) descendantIds.add(folder.id);
            });
            isGrowing = descendantIds.size > before;
        }
        return [...descendantIds];
    }

    /**
     * removes a folder with all its subfolders from the tree, selecting its parent when the selection was inside it
     * @param id
     */
    private removeFolders(id: string): void {
        const removedIds = new Set<string>([id, ...this.getDescendantIds(id)]);

        const parentId = this.getParentId(id);
        this.folders.update(folders => folders.filter(folder => !removedIds.has(folder.id)));
        if (removedIds.has(this.selectedId() ?? '')) this.select(parentId);
    }

    /**
     * discards a folder created inline that was not saved
     */
    private cancelUnsavedFolder(): void {
        if (!this.unsavedFolderId) return;

        const id = this.unsavedFolderId;
        this.unsavedFolderId = null;
        this.removeFolders(id);
        this.focusRow(this.selectedId());
    }

    /**
     * takes the number of documents per folder from the folder aggregate of the current list result
     */
    private readFolderCounts(): void {
        const counts: Record<string, number> = {};
        for (const bucket of this.modellist.searchAggregates?.folder_id?.buckets ?? []) {
            counts[bucket.key === '#not#set#' ? '' : bucket.key] = bucket.doc_count;
        }
        this.folderCounts.set(counts);
    }

    /**
     * removes the folder filter from the list and its cached state and reloads the list, so the list is unfiltered outside the folder view
     */
    private removeFolderFilter(): void {
        if (!this.modellist.selectedAggregates.some(aggregate => aggregate.startsWith('folder_id::'))) return;

        this.modellist.removeAggregatesOfField('folder_id');
        this.modellist.setToSession();
        this.modellist.scheduleReloadList();
    }

    /**
     * filters the list to the documents of the given folder, an empty id filters to the documents without a folder
     * @param folderId
     */
    private setAggregate(folderId: string): void {
        const key = folderId || '#not#set#';
        const aggregateData = this.helper.encodeBase64('{"key":"' + key + '","displayName":"' + key + '"}');
        if (this.modellist.checkAggregate('folder_id', aggregateData)) return;

        this.modellist.removeAggregatesOfField('folder_id');
        this.modellist.setAggregate('folder_id', aggregateData);
        this.modellist.scheduleReloadList();
    }

    /**
     * returns the folder the list is filtered to, an empty string for the documents without a folder, null when the list has no folder filter
     */
    private getFolderIdFromList(): string | null {
        let folderId: string | null = null;
        this.modellist.selectedAggregates.forEach(aggregate => {
            const [field, data] = aggregate.split('::', 2);
            if (field === 'folder_id') folderId = JSON.parse(this.helper.decodeBase64(data)).key;
        });
        return folderId === '#not#set#' ? '' : folderId;
    }
}
