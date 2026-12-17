/**
 * @module ObjectFields
 */
import {ChangeDetectorRef, Component, computed, DestroyRef, effect, inject, OnInit, Signal, signal} from "@angular/core";
import {takeUntilDestroyed} from "@angular/core/rxjs-interop";
import {Subscription, timer} from "rxjs";
import {session} from "../../services/session.service";
import {backend} from "../../services/backend.service";
import {modelutilities} from "../../services/modelutilities.service";
import {fieldGeneric} from "./fieldgeneric";
import {WorklogAuthorModelI, WorklogEntryDisplayI, WorklogEntryI} from "../interfaces/objectfields.interfaces";

/**
 * append-only worklog: in edit mode an editable first row takes the new entry, a save adds it when it has text; entries show the employee or other parent object of their author
 */
@Component({
    selector: "field-worklog",
    templateUrl: "../templates/fieldworklog.html",
    standalone: false
})
export class fieldWorklog extends fieldGeneric implements OnInit {
    /**
     * the text of the entry being written
     */
    public newLogEntry = signal<string>('');

    /**
     * when the entry being written was last changed, shown in the editable row
     */
    public draftTimestamp = signal<number>(+new Date());

    /**
     * whether the whole trail is open, otherwise only the latest entries are shown
     */
    public isTrailExpanded = signal<boolean>(false);

    /**
     * whether this field is in edit mode
     */
    private isEditing = signal<boolean>(false);

    /**
     * whether the record is being edited, here or e.g. in an edit dialog on the same record
     */
    private isModelEditing = signal<boolean>(false);

    /**
     * the entries stored when the record went into edit mode, the history shows these while the record is edited
     */
    private savedLogs = signal<WorklogEntryI[]>([]);

    /**
     * counts the changes of the record data, so the entries are read again from the value
     */
    private dataVersion = signal<number>(0);

    /**
     * keys of the entries the user expanded
     */
    private expandedKeys = signal<Set<string>>(new Set());

    /**
     * timestamps of the entries the field has seen since the record loaded, null until it has loaded
     */
    private knownTimestamps: Set<number> | null = null;

    /**
     * timestamps of the entries that came in after the record loaded, marked as new
     */
    private newTimestamps = signal<Set<number>>(new Set());

    /**
     * moves the time of the editable row on with the clock while the field is in edit mode
     */
    private clockSubscription: Subscription | null = null;

    /**
     * the loaded records of the authors, by module and id
     */
    private authorRecords = signal<Record<string, Record<string, unknown>>>({});

    /**
     * the authors whose record was requested already, by module and id
     */
    private requestedAuthors = new Set<string>();

    /**
     * the model provider settings per author, kept so the same author always gets the same object
     */
    private authorModels = new Map<string, WorklogAuthorModelI>();

    /**
     * loads the records of the authors behind the shown entries
     */
    private backend = inject(backend);

    /**
     * converts a loaded author record into the format of a model
     */
    private modelutilities = inject(modelutilities);

    /**
     * the session, author of new entries
     */
    private session = inject(session);

    /**
     * ends the subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * marks the field for check when the mode or the data of the record changes
     */
    private cdRef = inject(ChangeDetectorRef);

    /**
     * the stored entries the history shows, newest first
     */
    public entries: Signal<WorklogEntryDisplayI[]> = computed(() => {
        this.dataVersion();
        const logs = this.isEditing() || this.isModelEditing() ? this.savedLogs() : this.readLogs();
        return logs.map(log => this.toDisplayEntry(log));
    });

    /**
     * the entries currently shown: all of them when the trail is open, otherwise the latest ones
     */
    public visibleEntries: Signal<WorklogEntryDisplayI[]> = computed(() => this.isTrailExpanded() ? this.entries() : this.entries().slice(0, this.collapsedCount));

    /**
     * whether the collapsed trail hides entries, which the chevron opens
     */
    public canExpandTrail: Signal<boolean> = computed(() => this.entries().length > this.collapsedCount);

    /**
     * the label after the entry count, singular for one entry
     */
    public countLabel: Signal<string> = computed(() => this.entries().length == 1 ? 'LBL_ENTRY' : 'LBL_ENTRIES');

    /**
     * loads the record of every author of a shown entry once
     */
    private loadAuthors = effect(() => {
        for (const entry of this.visibleEntries()) {
            if (entry.parentType && entry.parentId) this.loadAuthor(entry.parentType, entry.parentId);
        }
    });

    /**
     * the current user's parent object as the author of the editable row, null when the user has none
     */
    get currentAuthorModel(): WorklogAuthorModelI | null {
        const authData = this.session.authData;
        if (!authData.parent_type || !authData.parent) return null;

        return this.getAuthorModel(authData.parent_type, authData.parent_id, authData.parent);
    }

    /**
     * the name the current user writes entries under: the name of the user's parent object, otherwise the user's full name
     */
    get authorName(): string {
        const authData = this.session.authData;
        return authData.parent?.summary_text || authData.user?.full_name || authData.userName;
    }

    /**
     * the initials of the current user's author name, for the editable row
     */
    get authorInitials(): string {
        return this.getInitials(this.authorName);
    }

    /**
     * how many of the latest entries the collapsed trail shows
     */
    get collapsedCount(): number {
        return this.fieldconfig.collapsedentries !== undefined ? +this.fieldconfig.collapsedentries : 3;
    }

    /**
     * the rows of the text field
     */
    get inputRows(): number {
        return this.fieldconfig.inputrows ? +this.fieldconfig.inputrows : 4;
    }

    /**
     * the placeholder of the text field
     */
    get placeholder(): string {
        return this.language.getLabel('LBL_WORKLOG_PLACEHOLDER');
    }

    /**
     * follows the mode and the data of the record
     */
    public ngOnInit(): void {
        super.ngOnInit();

        this.view.mode$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(mode => this.handleViewModeChanged(mode));
        this.model.mode$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(mode => this.handleModelModeChanged(mode));
        this.destroyRef.onDestroy(() => this.stopClock());
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            if (!this.isModelEditing() && !this.isEditing()) this.trackNewEntries();
            this.dataVersion.update(version => version + 1);
            this.cdRef.markForCheck();
        });
    }

    /**
     * takes the text of the new entry and writes it into the value ahead of the stored entries, an empty text adds no entry
     * @param text
     */
    public setNewLogEntry(text: string): void {
        this.newLogEntry.set(text);
        this.draftTimestamp.set(+new Date());
        this.writeDraft();
    }

    /**
     * writes the new entry ahead of the stored entries into the value, or only the stored entries when the text is empty
     */
    private writeDraft(): void {
        const text = this.newLogEntry();
        if (!text?.trim()) {
            this.writeLogs(this.savedLogs());
            return;
        }

        this.writeLogs([this.createEntry(text), ...this.savedLogs()]);
    }

    /**
     * switches the record to edit mode with the focus on the text field of the new entry, only when the field is editable
     */
    public startEditing(): void {
        if (this.isEditMode() || !this.isEditable()) return;

        this.model.startEdit();
        this.view.setEditMode(this.fieldid);
    }

    /**
     * opens the whole trail or folds it back to the latest entries
     */
    public toggleTrail(): void {
        this.isTrailExpanded.update(isExpanded => !isExpanded);
    }

    /**
     * expands a truncated entry or collapses an expanded one
     * @param key
     */
    public toggleExpanded(key: string): void {
        this.expandedKeys.update(keys => {
            const expandedKeys = new Set(keys);
            if (expandedKeys.has(key)) {
                expandedKeys.delete(key);
            } else {
                expandedKeys.add(key);
            }
            return expandedKeys;
        });
    }

    /**
     * keeps the stored entries when this field goes into edit mode, and drops the text when it leaves it
     * @param mode
     */
    private handleViewModeChanged(mode: string): void {
        if (mode == 'edit') {
            this.keepSavedLogs();
            this.draftTimestamp.set(+new Date());
            this.isEditing.set(true);
            this.startClock();
        } else {
            this.stopClock();
            this.newLogEntry.set('');
            this.isEditing.set(false);
        }
        this.cdRef.markForCheck();
    }

    /**
     * moves the time of the editable row, and of the entry being written, to the current time at every full minute
     */
    private startClock(): void {
        this.stopClock();

        const millisecondsToNextMinute = 60000 - (Date.now() % 60000);
        this.clockSubscription = timer(millisecondsToNextMinute, 60000).subscribe(() => {
            this.draftTimestamp.set(+new Date());
            if (this.newLogEntry().trim()) this.writeDraft();
        });
    }

    /**
     * stops moving the time of the editable row on
     */
    private stopClock(): void {
        this.clockSubscription?.unsubscribe();
        this.clockSubscription = null;
    }

    /**
     * keeps the stored entries while the record is edited anywhere, and looks for the saved entry when the editing ends
     * @param mode
     */
    private handleModelModeChanged(mode: string): void {
        if (mode == 'edit') {
            if (!this.isEditing()) this.keepSavedLogs();
            this.isModelEditing.set(true);
        } else {
            this.isModelEditing.set(false);
            this.trackNewEntries();
            this.dataVersion.update(version => version + 1);
        }
        this.cdRef.markForCheck();
    }

    /**
     * remembers the stored entries before an edit writes the new one into the value
     */
    private keepSavedLogs(): void {
        if (!this.isModelEditing()) this.savedLogs.set(this.readLogs());
    }

    /**
     * marks the entries that appeared since the field last looked as new, the first look after loading only remembers them
     */
    private trackNewEntries(): void {
        if (this.model.isLoading) return;

        const timestamps = this.readLogs().map(log => log.timestamp);
        if (this.knownTimestamps) {
            const addedTimestamps = timestamps.filter(timestamp => !this.knownTimestamps.has(timestamp));
            if (addedTimestamps.length > 0) this.newTimestamps.update(newTimestamps => new Set([...newTimestamps, ...addedTimestamps]));
        }
        this.knownTimestamps = new Set(timestamps);
    }

    /**
     * the entries stored in the value, empty when the value holds none or is not valid
     */
    private readLogs(): WorklogEntryI[] {
        if (!this.value) return [];
        if (typeof this.value != 'string') return Array.isArray(this.value) ? this.value : [];

        try {
            const logs = JSON.parse(this.value);
            return Array.isArray(logs) ? logs : [];
        } catch (e) {
            return [];
        }
    }

    /**
     * writes the entries into the value, as JSON text unless the field is of type json
     * @param logs
     */
    private writeLogs(logs: WorklogEntryI[]): void {
        this.value = this.field_defs.type != 'json' ? JSON.stringify(logs) : logs;
    }

    /**
     * a new entry by the current user, with the user's parent object as its author
     * @param text
     */
    private createEntry(text: string): WorklogEntryI {
        const authData = this.session.authData;
        const entry: WorklogEntryI = {
            timestamp: this.draftTimestamp(),
            user_name: authData.userName,
            user_id: authData.userId,
            author_name: this.authorName,
            text: text,
        };

        if (authData.parent_type && authData.parent_id) {
            entry.parent_type = authData.parent_type;
            entry.parent_id = authData.parent_id;
        }

        return entry;
    }

    /**
     * loads the record of an author once, an author the user may not see keeps the stored name
     * @param module
     * @param id
     */
    private loadAuthor(module: string, id: string): void {
        const authorKey = module + ':' + id;
        if (this.requestedAuthors.has(authorKey)) return;

        this.requestedAuthors.add(authorKey);
        this.backend.getRequest(`module/${module}/${id}`).subscribe({
            next: record => this.authorRecords.update(records => ({...records, [authorKey]: this.modelutilities.backendModel2spice(module, record)})),
            error: () => {}
        });
    }

    /**
     * the model provider settings of an author, the same object for as long as the record does not change
     * @param module
     * @param id
     * @param record
     */
    private getAuthorModel(module: string, id: string, record: Record<string, unknown>): WorklogAuthorModelI {
        const authorKey = module + ':' + id;
        const authorModel = this.authorModels.get(authorKey);
        if (authorModel?.data === record) return authorModel;

        const newAuthorModel = {module, data: record};
        this.authorModels.set(authorKey, newAuthorModel);
        return newAuthorModel;
    }

    /**
     * the entry the way the history displays it
     * @param log
     */
    private toDisplayEntry(log: WorklogEntryI): WorklogEntryDisplayI {
        const key = log.timestamp + '_' + log.user_id;
        const authorName = log.author_name || log.user_name || '';
        const authorRecord = log.parent_type && log.parent_id ? this.authorRecords()[log.parent_type + ':' + log.parent_id] : null;
        const isExpanded = this.expandedKeys().has(key);
        const truncatedLines = this.truncateText(log.text ?? '');

        return {
            key,
            authorName,
            parentType: log.parent_type ?? '',
            parentId: log.parent_id ?? '',
            authorModel: authorRecord ? this.getAuthorModel(log.parent_type, log.parent_id, authorRecord) : null,
            initials: this.getInitials(authorName),
            timestamp: log.timestamp,
            lines: this.toLines(isExpanded || !truncatedLines ? log.text ?? '' : truncatedLines),
            isTruncated: !!truncatedLines,
            isExpanded,
            isNew: this.newTimestamps().has(log.timestamp),
        };
    }

    /**
     * the shortened text when it has more lines than the clamp allows or more characters than fit them, null when it fits
     * @param text
     */
    private truncateText(text: string): string | null {
        const clamp = this.fieldconfig.clamp !== undefined ? +this.fieldconfig.clamp : 3;
        if (!clamp) return null;

        const lines = text.split('\n');
        const maxCharacters = clamp * 120;
        if (lines.length <= clamp && text.length <= maxCharacters) return null;

        return lines.slice(0, clamp).join('\n').substring(0, maxCharacters).trimEnd() + '…';
    }

    /**
     * the text split into lines, an empty line keeps its height
     * @param text
     */
    private toLines(text: string): string[] {
        return text.split('\n').map(line => line || ' ');
    }

    /**
     * the initials of a name: first and last part, or the first two letters of a single word
     * @param name
     */
    private getInitials(name: string): string {
        const parts = name.trim().split(/\s+/).filter(part => part);
        if (parts.length == 0) return '?';
        if (parts.length == 1) return parts[0].substring(0, 2).toUpperCase();

        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }
}
