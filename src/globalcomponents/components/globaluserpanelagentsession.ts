/**
 * @module GlobalComponents
 */
import {Component, inject, OnInit, signal} from '@angular/core';
import {Clipboard} from '@angular/cdk/clipboard';
import {backend} from '../../services/backend.service';
import {configurationService} from '../../services/configuration.service';
import {helper} from '../../services/helper.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {session} from '../../services/session.service';
import {toast} from '../../services/toast.service';
import {AgentSessionConfigI, AgentSessionIconConfigI, AgentSessionStartI, AgentSessionStateI} from '../interfaces/globalcomponents.interfaces';

/**
 * user panel action that starts an agent session for an AI agent, hands over its instructions as set in the component configuration, and stops it again
 */
@Component({
    selector: 'global-user-panel-agent-session',
    templateUrl: '../templates/globaluserpanelagentsession.html',
    standalone: false
})
export class GlobalUserPanelAgentSession implements OnInit {
    /**
     * true while the current session has an agent session that has not ended
     */
    public isActive = signal<boolean>(false);

    /**
     * true while a start or stop request is running
     */
    public isBusy = signal<boolean>(false);

    /**
     * the AI icon while an agent session is active, red
     */
    public readonly activeIconConfig: AgentSessionIconConfigI = {variant: 'mark', size: '16px', isDecorative: true};

    /**
     * the AI icon while no agent session is active, grey like the other icons of the panel
     */
    public readonly inactiveIconConfig: AgentSessionIconConfigI = {variant: 'muted', size: '16px', isDecorative: true};

    /**
     * the backend the agent session is started on
     */
    private backend = inject(backend);

    /**
     * the configuration, for the backend url the agent connects to
     */
    private configuration = inject(configurationService);

    /**
     * the session of the current user, for the user name in the instructions
     */
    private session = inject(session);

    /**
     * the clipboard the instructions are copied to
     */
    private clipboard = inject(Clipboard);

    /**
     * the language service, for the instructions in the language of the user
     */
    private language = inject(language);

    /**
     * the metadata service, for the component configuration
     */
    private metadata = inject(metadata);

    /**
     * the helper service, to download the instructions as a file
     */
    private helper = inject(helper);

    /**
     * the toast service, to confirm a start or stop
     */
    private toast = inject(toast);

    /**
     * loads whether an agent session is already active
     */
    public ngOnInit(): void {
        this.backend.getRequest('spicesession/agentsession').subscribe({
            next: (state: AgentSessionStateI) => this.isActive.set(state.active)
        });
    }

    /**
     * starts an agent session when none is active, otherwise stops it
     */
    public toggle(): void {
        if (this.isBusy()) return;

        if (this.isActive()) {
            this.stop();
        } else {
            this.start();
        }
    }

    /**
     * starts an agent session and hands its instructions over to the agent
     */
    private start(): void {
        this.isBusy.set(true);
        this.backend.postRequest('spicesession/agentsession').subscribe({
            next: (agentSession: AgentSessionStartI) => {
                this.isActive.set(true);
                this.isBusy.set(false);
                this.handOver(this.buildInstructions(agentSession.id));
            },
            error: () => this.isBusy.set(false)
        });
    }

    /**
     * ends the agent session, the agent's requests are refused from then on
     */
    private stop(): void {
        this.isBusy.set(true);
        this.backend.deleteRequest('spicesession/agentsession').subscribe({
            next: () => {
                this.isActive.set(false);
                this.isBusy.set(false);
                this.toast.sendToast('MSG_AGENT_SESSION_STOPPED', 'success');
            },
            error: () => this.isBusy.set(false)
        });
    }

    /**
     * copies, downloads or opens the instructions in a link, as set in the component configuration, copying is the default
     * @param instructions
     */
    private handOver(instructions: string): void {
        const config: AgentSessionConfigI = this.metadata.getComponentConfig('GlobalUserPanelAgentSession');

        switch (config.handover) {
            case 'download':
                this.download(instructions);
                break;
            case 'link':
                this.openLink(instructions, config.link || 'claude://claude.ai/new?q={instructions}');
                break;
            default:
                this.copy(instructions);
        }
    }

    /**
     * copies the instructions to the clipboard, ends the agent session again when that fails since nobody would have its token
     * @param instructions
     */
    private copy(instructions: string): void {
        if (this.clipboard.copy(instructions)) {
            this.toast.sendToast('MSG_AGENT_SESSION_STARTED', 'success');
            return;
        }

        this.toast.sendToast('MSG_AGENT_SESSION_COPY_FAILED', 'error');
        this.stop();
    }

    /**
     * downloads the instructions as a markdown file
     * @param instructions
     */
    private download(instructions: string): void {
        // btoa only takes single byte characters, the instructions contain umlauts
        const content = window.btoa(String.fromCharCode(...new TextEncoder().encode(instructions)));
        this.helper.downloadFileInBrowser(content, 'text/markdown', 'spicecrm-agent-session.md');
        this.toast.sendToast('MSG_AGENT_SESSION_DOWNLOADED', 'success');
    }

    /**
     * opens the link with the instructions in place of its placeholder {instructions}
     * @param instructions
     * @param link
     */
    private openLink(instructions: string, link: string): void {
        window.location.assign(this.replacePlaceholders(link, {instructions: encodeURIComponent(instructions)}));
        this.toast.sendToast('MSG_AGENT_SESSION_LINK_OPENED', 'success');
    }

    /**
     * the markdown instructions in the language of the user that let an agent connect with the given agent session
     * @param token
     */
    private buildInstructions(token: string): string {
        return this.replacePlaceholders(this.language.getLabel('MSG_AGENT_SESSION_INSTRUCTIONS', '', 'long'), {
            apiUrl: new URL(this.configuration.getBackendUrl(), window.location.href).href.replace(/\/$/, ''),
            userName: this.session.authData.userName,
            token
        });
    }

    /**
     * replaces every {name} in the text by its value, names without a value stay as they are
     * @param text
     * @param values
     */
    private replacePlaceholders(text: string, values: Record<string, string>): string {
        return text.replace(/{(\w+)}/g, (placeholder: string, name: string) => values[name] ?? placeholder);
    }
}
