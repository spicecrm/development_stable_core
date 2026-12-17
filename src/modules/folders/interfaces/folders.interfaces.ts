/**
 * @module ModuleFolders
 */

/**
 * a folder as the backend returns it
 */
export interface FolderI {
    /**
     * the folder id
     */
    id: string;

    /**
     * the folder name
     */
    name: string;

    /**
     * the id of the parent folder, empty for a top level folder
     */
    parent_id?: string;
}

/**
 * a list record dragged onto a folder
 */
export interface DraggedRecordI {
    /**
     * the record id
     */
    id: string;

    /**
     * the access rights of the current user on the record
     */
    acl?: {
        /**
         * true when the user may edit the record
         */
        edit?: boolean;
    };
}

/**
 * the open context menu of the folder tree
 */
export interface FolderContextMenuI {
    /**
     * the folder the menu was opened on, the empty string for the root, null for the empty area of the tree
     */
    folderId: string | null;

    /**
     * false when the folder or one of its subfolders holds documents, which keeps it from being deleted
     */
    isDeletable: boolean;

    /**
     * the horizontal position of the menu in the viewport, in px
     */
    x: number;

    /**
     * the vertical position of the menu in the viewport, in px
     */
    y: number;
}

/**
 * one visible row of the folder tree
 */
export interface FolderTreeRowI {
    /**
     * the folder id, empty for the root that holds the documents without a folder
     */
    id: string;

    /**
     * the name shown in the row
     */
    name: string;

    /**
     * the indentation level, starting with 1 for the root
     */
    level: number;

    /**
     * true for the root row
     */
    isRoot: boolean;

    /**
     * true when the row has subfolders
     */
    hasChildren: boolean;

    /**
     * true while the subfolders are shown
     */
    isExpanded: boolean;
}
