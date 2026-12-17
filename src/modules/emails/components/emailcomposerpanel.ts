/**
 * @module ModuleEmails
 */
import {AfterViewInit, ChangeDetectorRef, Component, DestroyRef, ElementRef, inject, input, NgZone, OnDestroy, OnInit, output, signal, TemplateRef, viewChild, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {filter} from 'rxjs/operators';
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {model} from '../../../services/model.service';
import {modelattachments} from '../../../services/modelattachments.service';
import {emailsService} from '../services/emails.service';
import {EmailTemplatesService} from '../../../services/emailtemplates.service';
import {EmailTemplateAttachmentI} from '../../../services/interfaces.service';
import {EmailComposerActionT, EmailComposerAttachmentsConfigI, EmailComposerFormFactorT, EmailComposerModeT, EmailComposerPanelConfigI, EmailComposerUploadFileI} from '../interfaces/emails.interfaces';

/**
 * the email composer: sender, recipients, subject with template, text, attachments and related record with draft and send in the footer; adapts its layout to its own width
 */
@Component({
    selector: 'email-composer-panel',
    templateUrl: '../templates/emailcomposerpanel.html',
    providers: [emailsService, modelattachments],
    standalone: false
})
export class EmailComposerPanel implements OnInit, AfterViewInit, OnDestroy {

    /**
     * below this width in px the composer uses the small form factor
     */
    public smallWidthBelow = input<number>(480);

    /**
     * from this width in px on the composer uses the large form factor
     */
    public largeWidthFrom = input<number>(900);

    /**
     * true when the container shows the footer template in its own footer, e.g. the footer of a modal
     */
    public hasExternalFooter = input<boolean>(false);

    /**
     * true to open the template list as soon as the related record is known, e.g. when a record is sent by email
     */
    public focusTemplates = input<boolean>(false);

    /**
     * an email with recipients, or a scheduled email with mass mailboxes, no recipients and templates kept with their placeholders
     */
    public mode = input<EmailComposerModeT>('email');

    /**
     * files attached to the email when the composer opens, e.g. a generated pdf
     */
    public uploadFiles = input<EmailComposerUploadFileI[]>([]);

    /**
     * true to show the text as it is sent instead of the editor, e.g. for a test email of a template
     */
    public isBodyReadOnly = input<boolean>(false);

    /**
     * true to leave out saving the email as draft, e.g. for a test email of a template
     */
    public isDraftHidden = input<boolean>(false);

    /**
     * emits when the composer is done: cancelled, sent, saved as draft or the draft discarded
     */
    public action$ = output<EmailComposerActionT>();

    /**
     * the settings set by a componentset, they take precedence over the inputs
     */
    public componentconfig: EmailComposerPanelConfigI = {};

    /**
     * what the composer writes, from the componentconfig or the mode input
     */
    public composerMode: EmailComposerModeT = 'email';

    /**
     * the form factor taken from the width of the composer
     */
    public formFactor: WritableSignal<EmailComposerFormFactorT> = signal<EmailComposerFormFactorT>('mid');

    /**
     * true when the email has everything it needs to be sent
     */
    public isSendable: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true while the email is sent or saved
     */
    public isBusy: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the field config of the text: rich text editor starting with the signature of the user
     */
    public readonly bodyFieldConfig = {fieldtype: 'richtext', hidelabel: true, asiframe: '1', minheight: '300', innerheight: '400', simplemode: true, useSignature: true};

    /**
     * the field of the text
     */
    public bodyField: string = 'body';

    /**
     * the text of the email as page shown in place of the editor while the text is read only
     */
    public bodyPreviewUrl: WritableSignal<SafeResourceUrl> = signal<SafeResourceUrl>(undefined);

    /**
     * the text the preview was built from
     */
    private previewedBody: string;

    /**
     * marks the text of the email as trusted page for the read only preview
     */
    private sanitizer = inject(DomSanitizer);

    /**
     * the field config of the related record, shown in the footer without a label
     */
    public readonly parentFieldConfig = {hidelabel: true};

    /**
     * the footer with related record, cancel, draft and send, for a container that shows it in its own footer
     */
    public footerTemplate = viewChild<TemplateRef<unknown>>('footer');

    /**
     * the email being composed
     */
    public model = inject(model);

    /**
     * checks, sends and saves the email
     */
    private emails = inject(emailsService);

    /**
     * ends the subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * marks the composer for check when the email changes
     */
    private changeDetectorRef = inject(ChangeDetectorRef);

    /**
     * the config of the attachments panel, compact and embedded in the composer
     */
    public readonly attachmentsConfig: EmailComposerAttachmentsConfigI = {compact: true, embedded: true};

    /**
     * the attachments of the email, shared with the attachments panel
     */
    private modelattachments = inject(modelattachments);

    /**
     * announces the files of a template applied to the email
     */
    private emailTemplates = inject(EmailTemplatesService);

    /**
     * the composer element, its width decides the form factor
     */
    private composer = viewChild<ElementRef<HTMLElement>>('composer');

    /**
     * watches the width of the composer
     */
    private resizeObserver: ResizeObserver;

    /**
     * the zone to read the email outside of
     */
    private ngZone = inject(NgZone);

    /**
     * true while a read of the email is scheduled
     */
    private isReadModelScheduled: boolean = false;

    /**
     * follows the email
     */
    public ngOnInit(): void {
        this.composerMode = this.componentconfig?.mode ?? this.mode();
        this.bodyField = this.composerMode == 'schedule' ? 'email_body' : 'body';
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            // a value written in code, e.g. by a template, reaches the fields only when the composer is checked
            this.changeDetectorRef.markForCheck();
            this.scheduleReadModel();
        });
        this.loadAttachments();
    }

    /**
     * starts watching the width of the composer
     */
    public ngAfterViewInit(): void {
        this.resizeObserver = new ResizeObserver(entries => this.setFormFactor(entries[0].contentRect.width));
        this.resizeObserver.observe(this.composer().nativeElement);
    }

    /**
     * stops watching the width of the composer
     */
    public ngOnDestroy(): void {
        this.resizeObserver?.disconnect();
    }

    /**
     * sends the email and reports it to the container
     */
    public send(): void {
        this.isBusy.set(true);
        this.emails.send(this.model).subscribe({
            next: () => this.action$.emit('emailsent'),
            error: () => this.isBusy.set(false)
        });
    }

    /**
     * saves the email as draft and reports it to the container
     */
    public saveDraft(): void {
        this.isBusy.set(true);
        this.emails.saveDraft(this.model).subscribe({
            next: () => this.action$.emit('emaildraftsaved'),
            error: () => this.isBusy.set(false)
        });
    }

    /**
     * loads the attachments of the email, uploads the files given to the composer and the files of applied templates
     */
    private loadAttachments(): void {
        this.modelattachments.module = this.model.module;
        this.modelattachments.id = this.model.id;
        this.modelattachments.getAttachments().subscribe(() => {
            this.uploadFileList(this.uploadFiles());
            this.setAttachmentFields();
        });
        this.modelattachments.attachmentDeleted$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.setAttachmentFields());
        this.emailTemplates.templateAttachments$.pipe(
            filter(event => event.emailId == this.model.id),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(event => this.uploadTemplateFiles(event.files));
    }

    /**
     * uploads the files of an applied template as attachments of the email, skipping a file of the same name the email already has
     * @param files
     */
    private uploadTemplateFiles(files: EmailTemplateAttachmentI[]): void {
        const attachedNames: Set<string> = new Set(this.modelattachments.files.map((file: {filename: string}) => file.filename));
        this.uploadFileList(files
            .filter(file => !attachedNames.has(file.filename))
            .map(file => ({name: file.filename, type: file.file_mime_type, size: Math.floor(file.file.length * 3 / 4), filecontent: file.file})));
    }

    /**
     * uploads base64 encoded files as attachments of the email
     * @param files
     */
    private uploadFileList(files: EmailComposerUploadFileI[]): void {
        if (files.length == 0) return;
        this.modelattachments.uploadAttachmentsBase64FromArray(files)?.subscribe(() => this.setAttachmentFields());
    }

    /**
     * keeps the count and the total size of the attachments on the email
     */
    private setAttachmentFields(): void {
        this.model.setField('attachments_size', this.modelattachments.totalFileSize, false);
        this.model.setField('attachments_count', this.modelattachments.files.length, false);
    }

    /**
     * reads the email once the current render is done
     */
    private scheduleReadModel(): void {
        if (this.isReadModelScheduled) return;

        this.isReadModelScheduled = true;
        // other components write to the email while they render: reading it right away would write signals during the render,
        // and a read inside the Angular zone would start the next render, which writes again
        this.ngZone.runOutsideAngular(() => queueMicrotask(() => {
            this.isReadModelScheduled = false;
            this.readModel();
        }));
    }

    /**
     * takes the send state and, while the text is read only, its preview from the email
     */
    private readModel(): void {
        this.isSendable.set(this.emails.isSendable(this.model));
        if (this.isBodyReadOnly()) this.readBodyPreview();
    }

    /**
     * rebuilds the read only preview when the text of the email changed
     */
    private readBodyPreview(): void {
        const body: string = this.model.getField(this.bodyField) ?? '';
        if (body == this.previewedBody) return;

        this.previewedBody = body;
        this.bodyPreviewUrl.set(this.sanitizer.bypassSecurityTrustResourceUrl('data:text/html;charset=UTF-8,' + encodeURIComponent(body)));
    }

    /**
     * sets the form factor for the width of the composer
     * @param width
     */
    private setFormFactor(width: number): void {
        if (width < this.smallWidthBelow()) {
            this.formFactor.set('small');
        } else if (width < this.largeWidthFrom()) {
            this.formFactor.set('mid');
        } else {
            this.formFactor.set('large');
        }
    }
}
