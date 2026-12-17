/**
 * @module ModuleEmails
 */
import {ChangeDetectorRef, Component, DestroyRef, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {Router} from '@angular/router';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {metadata} from '../../../services/metadata.service';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {EmailTemplateContentMethodI} from '../interfaces/emails.interfaces';

/**
 * field holding the content method of an email template: shows the name of the method and offers the public methods of the backend classes implementing EmailTemplateContentMethodsI
 */
@Component({
    selector: 'field-email-template-content-method',
    templateUrl: '../templates/fieldemailtemplatecontentmethod.html',
    standalone: false
})
export class fieldEmailTemplateContentMethod extends fieldGeneric implements OnInit {

    /**
     * the content methods to select from
     */
    public contentMethods: WritableSignal<EmailTemplateContentMethodI[]> = signal<EmailTemplateContentMethodI[]>([]);

    /**
     * the name of the selected method, the stored value when the method is not offered
     */
    public contentMethodName: WritableSignal<string> = signal<string>('');

    /**
     * loads the content methods
     */
    private backend = inject(backend);

    /**
     * marks the field for check when the record or the view mode changes
     */
    private cdRef = inject(ChangeDetectorRef);

    /**
     * ends the subscriptions with the field
     */
    private destroyRef = inject(DestroyRef);

    /**
     * hands the services the generic field is built with to it
     */
    constructor() {
        super(inject(model), inject(view), inject(language), inject(metadata), inject(Router));
    }

    /**
     * loads the content methods when the user may edit the record and follows the record and the view mode
     */
    public ngOnInit(): void {
        super.ngOnInit();

        this.view.mode$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.cdRef.markForCheck());
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            this.setContentMethodName();
            this.cdRef.markForCheck();
        });

        if (!this.model.checkAccess('edit')) return;

        this.backend.getRequest('module/EmailTemplates/contentmethods').subscribe({
            next: (contentMethods: EmailTemplateContentMethodI[]) => {
                this.contentMethods.set(contentMethods ?? []);
                this.setContentMethodName();
                this.cdRef.markForCheck();
            }
        });
    }

    /**
     * sets the selected content method
     * @param value the class and the method separated by ->, empty for none
     */
    public selectContentMethod(value: string): void {
        this.value = value;
        this.setContentMethodName();
    }

    /**
     * takes the name of the selected content method
     */
    private setContentMethodName(): void {
        const value: string = this.value ?? '';
        const contentMethod: EmailTemplateContentMethodI = this.contentMethods().find(entry => entry.value == value);
        this.contentMethodName.set(contentMethod ? contentMethod.method : value);
    }
}
