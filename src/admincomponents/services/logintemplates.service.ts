/**
 * @module AdminComponentsModule
 */
import {inject, Injectable, signal} from '@angular/core';
import {backend} from '../../services/backend.service';
import {metadata} from '../../services/metadata.service';
import {CredentialTemplateI} from '../interfaces/admincomponents.interfaces';

/**
 * @ignore
 */
declare var _: any;

/**
 * loads the email and text message templates that can be selected in the login management
 */
@Injectable()
export class LoginTemplatesService {

    /**
     * holds the active templates by channel and template type
     */
    public templates = signal<Record<'email' | 'sms', Record<string, CredentialTemplateI[]>>>({email: {}, sms: {}});

    /**
     * loads the templates from the backend
     */
    private backend = inject(backend);

    /**
     * tells which modules are loaded in the system
     */
    private metadata = inject(metadata);

    constructor() {
        this.loadTemplates('EmailTemplates', 'email');
        this.loadTemplates('TextMessageTemplates', 'sms');
    }

    /**
     * load the active templates of a channel, nothing when the module is not in the system
     * @param module
     * @param channel
     */
    private loadTemplates(module: string, channel: 'email' | 'sms'): void {
        if (!this.metadata.getModuleDefs(module)) return;
        // read from the database, a template that is not in the search index yet would be missing
        this.backend.getRequest(`module/${module}`, {start: 0, limit: 500, listid: 'all', source: 'db'}).subscribe(
            (results: {list: CredentialTemplateI[]}) => {
                const activeTemplates = results.list
                    .filter(template => !Number(template.is_inactive))
                    .sort((a, b) => a.name.localeCompare(b.name));
                this.templates.update(templates => ({...templates, [channel]: _.groupBy(activeTemplates, 'type')}));
            }
        );
    }
}
