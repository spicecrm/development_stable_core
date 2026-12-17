/**
 * @module ObjectComponents
 */
import {Component, ComponentRef, DestroyRef, inject, OnInit, output, Signal, signal, TemplateRef, WritableSignal} from '@angular/core';
import {outputToObservable, takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {EmailTemplatesService} from '../../services/emailtemplates.service';
import {session} from '../../services/session.service';
import {ObjectEmailComposerI} from '../interfaces/objectcomponents.interfaces';

/**
 * modal to send a record by email in the email composer, related to the record and opening with the template list
 */
@Component({
    selector: 'object-action-mail-modal',
    templateUrl: '../templates/objectactionmailmodal.html',
    providers: [view, model],
    standalone: false
})
export class ObjectActionMailModal implements OnInit {

    /**
     * emits true once the email has been sent, the modal closes then
     */
    public mailsent = output<boolean>();

    /**
     * the record sent by email, set by the opening action
     */
    public parent: model = null;

    /**
     * the title of the modal
     */
    public titlelabel: string = 'LBL_BEANTOMAIL';

    /**
     * the email template the email starts with, parsed for the record with its files attached; empty to open with the template list
     */
    public emailTemplateId: string;

    /**
     * false for a test email of the starting template: parsed for the record, then left without related record, sent to the current user with the text read only and no draft
     */
    public isRelatedToParent: boolean = true;

    /**
     * reference to the modal window
     */
    public self: ComponentRef<this>;

    /**
     * the footer of the composer, shown in the modal footer once the composer is rendered
     */
    public composerFooter: WritableSignal<Signal<TemplateRef<unknown>>> = signal<Signal<TemplateRef<unknown>>>(undefined);

    /**
     * the email being composed
     */
    private model = inject(model, {self: true});

    /**
     * the edit mode of the email fields
     */
    private view = inject(view, {self: true});

    /**
     * ends the subscriptions with the modal
     */
    private destroyRef = inject(DestroyRef);

    /**
     * applies the starting email template
     */
    private emailTemplates = inject(EmailTemplatesService);

    /**
     * the current user, the recipient of a test email
     */
    private session = inject(session);

    /**
     * sets up the new email related to the record in edit mode
     */
    public ngOnInit(): void {
        this.model.module = 'Emails';
        this.model.initializeModel(this.parent);
        this.model.setFields({
            parent_type: this.parent.module,
            parent_id: this.parent.id,
            parent_name: this.parent.data.summary_text
        });
        this.view.isEditable = true;
        this.view.setEditMode();
    }

    /**
     * opens the composer with the starting template or the template list, shows its footer in the modal footer and closes the modal when the composer is done
     * @param composerRef
     */
    public onComposerCreated(composerRef: ComponentRef<ObjectEmailComposerI>): void {
        composerRef.setInput('hasExternalFooter', true);
        if (this.emailTemplateId) {
            if (!this.isRelatedToParent) this.prepareTestEmail(composerRef);
            this.emailTemplates.applyTemplate(this.model, this.emailTemplateId, {subject: 'name', body: 'body', replyTo: 'reply_to_addr'}).subscribe(() => {
                if (!this.isRelatedToParent) this.model.setFields({parent_id: '', parent_name: ''});
            });
        } else {
            composerRef.setInput('focusTemplates', true);
        }
        this.composerFooter.set(composerRef.instance.footerTemplate);
        outputToObservable(composerRef.instance.action$).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(action => {
            if (action == 'emailsent') this.mailsent.emit(true);
            this.close();
        });
    }

    /**
     * sets up a test email: read only text, no draft and the current user as recipient
     * @param composerRef
     */
    private prepareTestEmail(composerRef: ComponentRef<ObjectEmailComposerI>): void {
        composerRef.setInput('isBodyReadOnly', true);
        composerRef.setInput('isDraftHidden', true);
        if (this.session.authData.email) {
            this.model.setField('recipient_addresses', [{id: this.model.generateGuid(), address_type: 'to', email_address: this.session.authData.email}]);
        }
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }
}
