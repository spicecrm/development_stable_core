import {Component, computed, inject, signal} from '@angular/core';
import {language} from '../../../services/language.service';
import {modal} from '../../../services/modal.service';
import {toast} from '../../../services/toast.service';
import {SecretsCryptoService, SecretsVaultError} from '../../../services/secretscrypto.service';
import {SpiceSecretsMigrationService} from '../spicesecrets.service';
import {
    SecretsMigrationFingerprintI,
    SecretsMigrationImportStatusT,
    SecretsMigrationImportResultI,
    SecretsMigrationModeT,
    SecretsMigrationPackageI,
    SecretsMigrationPublicKeysI,
    SecretsMigrationReportI,
    SecretsMigrationRoleT,
    SecretsMigrationSourceI
} from '../interfaces/spicesecrets.interfaces';

/**
 * admin screen moving the secrets vault to another host name: either to another system through files, or by a domain switch on the same database
 */
@Component({
    selector: 'spice-secrets-migration',
    templateUrl: '../templates/spicesecretsmigration.html',
    standalone: false,
})
export class SpiceSecretsMigration {

    /**
     * loads, re-wraps and imports the secrets
     */
    private migration = inject(SpiceSecretsMigrationService);
    /**
     * translates the error reasons of the passkey ceremony
     */
    private crypto = inject(SecretsCryptoService);
    /**
     * shows the error and success messages
     */
    private toast = inject(toast);
    /**
     * resolves the break glass key name shown in the fingerprint list and the error reasons
     */
    private language = inject(language);
    /**
     * shows the processing overlay
     */
    private modal = inject(modal);

    /**
     * the passkey relying party of this system
     */
    public readonly rpId: string = this.migration.rpId;
    /**
     * the label of each result status of an import or a domain switch
     */
    public readonly statusLabels: Record<SecretsMigrationImportStatusT, string> = {created: 'LBL_CREATED', updated: 'LBL_UPDATED', notFound: 'MSG_NO_RECORDS_FOUND'};
    /**
     * the migration chosen, null while the choice is shown
     */
    public mode = signal<SecretsMigrationModeT>(null);
    /**
     * the side of a transfer this system is, null while the choice is shown
     */
    public role = signal<SecretsMigrationRoleT>(null);
    /**
     * true once the admin confirmed on the new system that the secrets were re-wrapped on the old system, which shows the import
     */
    public isRewrapDone = signal<boolean>(false);
    /**
     * true while a request or the re-wrap is running
     */
    public isBusy = signal<boolean>(false);
    /**
     * the keys exported on this system, or loaded from the key file on the old system, with their fingerprints
     */
    public fingerprints = signal<SecretsMigrationFingerprintI[]>([]);
    /**
     * the key file loaded on the old system
     */
    public publicKeys = signal<SecretsMigrationPublicKeysI>(null);
    /**
     * the secrets of the old system to re-wrap
     */
    public sources = signal<SecretsMigrationSourceI[]>([]);
    /**
     * what the re-wrap will do before it runs, and what it did afterwards
     */
    public report = signal<SecretsMigrationReportI>(null);
    /**
     * the names of the secrets the re-wrap cannot cover, as one line
     */
    public withoutBreakGlassNames = computed<string>(() => this.report()?.withoutBreakGlass.join(', ') ?? '');
    /**
     * the names of the secrets the re-wrap failed on, as one line
     */
    public failedNames = computed<string>(() => this.report()?.failed.join(', ') ?? '');
    /**
     * the number of secrets re-wrapped so far
     */
    public progress = signal<number>(0);
    /**
     * the SHA-256 of the package downloaded on the old system, to compare with the one shown before the import
     */
    public packageChecksum = signal<string>(null);
    /**
     * the SHA-256 of the package file loaded on the new system, to compare with the one shown after the re-wrap
     */
    public loadedPackageChecksum = signal<string>(null);
    /**
     * checked once the break glass key was registered on the new system
     */
    public isTargetBreakGlassRegistered = signal<boolean>(false);
    /**
     * checked once the users registered their secrets passkeys on the new system
     */
    public isTargetUserPasskeysRegistered = signal<boolean>(false);
    /**
     * true when every step on the new system is checked, which shows the host name and unique key inputs
     */
    public isSwitchPrepared = computed<boolean>(() => this.isTargetBreakGlassRegistered() && this.isTargetUserPasskeysRegistered());
    /**
     * the new host name entered for a domain switch on the same database
     */
    public targetHost = signal<string>('');
    /**
     * the unique key of the system serving the new host, entered for a domain switch
     */
    public targetUniqueKey = signal<string>('');
    /**
     * the package file loaded on the new system
     */
    public migrationPackage = signal<SecretsMigrationPackageI>(null);
    /**
     * the result of the import per secret
     */
    public importResults = signal<SecretsMigrationImportResultI[]>([]);

    /**
     * pick the migration to run and forget what was loaded
     * @param mode
     */
    public chooseMode(mode: SecretsMigrationModeT): void {
        this.mode.set(mode);
        this.role.set(null);
        this.isRewrapDone.set(false);
        this.isTargetBreakGlassRegistered.set(false);
        this.isTargetUserPasskeysRegistered.set(false);
        this.resetLoaded();
    }

    /**
     * pick the side of the transfer this system is: the old one shows the re-wrap, the new one the key export and the import
     * @param role
     */
    public chooseRole(role: SecretsMigrationRoleT): void {
        this.role.set(role);
        this.resetLoaded();
    }

    /**
     * go back one choice: from a system to the system choice, or to the migration choice
     */
    public goBack(): void {
        this.chooseMode(this.mode() === 'transfer' && this.role() ? 'transfer' : null);
    }

    /**
     * forget the keys, secrets, packages and results loaded so far
     */
    private resetLoaded(): void {
        this.fingerprints.set([]);
        this.publicKeys.set(null);
        this.sources.set([]);
        this.report.set(null);
        this.packageChecksum.set(null);
        this.loadedPackageChecksum.set(null);
        this.migrationPackage.set(null);
        this.importResults.set([]);
    }

    /**
     * download the public keys of this system as a file right away and show their fingerprints, refusing without a break glass key
     */
    public async exportPublicKeys(): Promise<void> {
        await this.runBusy(async () => {
            const publicKeys = await this.migration.loadTargetPublicKeys();
            if (!publicKeys.breakGlassPublicKey) {
                this.toast.sendToast('MSG_SECRETS_MIGRATION_NO_BREAK_GLASS', 'error');
                return;
            }
            this.fingerprints.set(await this.migration.buildFingerprints(publicKeys, this.language.getLabel('LBL_BREAK_GLASS_KEY')));
            this.migration.downloadJson(this.migration.serialize(publicKeys), this.migration.buildFileName('secrets-publickeys'));
        });
    }

    /**
     * load the key file on the old system, check it comes from another system and load the secrets to re-wrap
     * @param content the file content as text
     */
    public async loadPublicKeysFile(content: string): Promise<void> {
        const publicKeys = this.migration.parsePublicKeys(content);
        if (!publicKeys?.breakGlassPublicKey) {
            this.toast.sendToast('MSG_SECRETS_MIGRATION_INVALID_FILE', 'error');
            return;
        }
        if (publicKeys.rpId === this.rpId) {
            this.toast.sendToast('MSG_SECRETS_MIGRATION_SAME_SYSTEM', 'error');
            return;
        }

        await this.runBusy(async () => {
            const sources = await this.migration.loadSourceSecrets();
            this.fingerprints.set(await this.migration.buildFingerprints(publicKeys, this.language.getLabel('LBL_BREAK_GLASS_KEY')));
            this.publicKeys.set(publicKeys);
            this.sources.set(sources);
            this.report.set(this.migration.buildPrecheck(sources, publicKeys));
        });
    }

    /**
     * unlock with the break glass key, re-wrap every secret for the loaded keys and download the package
     */
    public async rewrap(): Promise<void> {
        this.progress.set(0);
        await this.runBusy(async () => {
            const result = await this.migration.rewrap(this.sources(), this.publicKeys(), done => this.progress.set(done));
            const content = this.migration.serialize(result.migrationPackage);
            this.report.set(result.report);
            this.packageChecksum.set(await this.migration.checksum(content));
            this.migration.downloadJson(content, `secrets-package-${this.rpId}-to-${result.migrationPackage.targetRpId}.json`);
        });
    }

    /**
     * load the package file on the new system and show its checksum, refusing a package made for another system
     * @param content the file content as text
     */
    public async loadPackageFile(content: string): Promise<void> {
        const migrationPackage = this.migration.parsePackage(content);
        if (!migrationPackage) {
            this.toast.sendToast('MSG_SECRETS_MIGRATION_INVALID_FILE', 'error');
            return;
        }
        if (migrationPackage.targetRpId !== this.rpId) {
            this.toast.sendToast('MSG_SECRETS_MIGRATION_WRONG_TARGET', 'error');
            return;
        }
        this.importResults.set([]);
        this.loadedPackageChecksum.set(await this.migration.checksum(content));
        this.migrationPackage.set(migrationPackage);
    }

    /**
     * create or update the secrets of the loaded package on this system, replacing their grants
     */
    public async importPackage(): Promise<void> {
        await this.runBusy(async () => {
            this.importResults.set(await this.migration.importPackage(this.migrationPackage()));
            this.toast.sendToast('LBL_DATA_SAVED', 'success');
        });
    }

    /**
     * load the keys of the new host, owned by the entered unique key, and the secrets of this database for a domain switch, refusing when the new host has no break glass key
     */
    public async loadDomainSwitch(): Promise<void> {
        const targetRpId = this.targetHost().trim().toLowerCase();
        const targetUniqueKey = this.targetUniqueKey().trim();
        if (!targetRpId || !targetUniqueKey) return;

        await this.runBusy(async () => {
            const keys = await this.migration.loadDomainSwitchKeys(targetRpId, targetUniqueKey);
            if (!keys.breakGlassPublicKey) {
                this.toast.sendToast('MSG_SECRETS_MIGRATION_NO_BREAK_GLASS_TARGET', 'error');
                return;
            }
            const sources = await this.migration.loadSourceSecrets();
            this.publicKeys.set(keys);
            this.sources.set(sources);
            this.importResults.set([]);
            this.report.set(this.migration.buildPrecheck(sources, keys));
        });
    }

    /**
     * unlock with this host's break glass key, re-wrap every secret for the new host and store it, keeping the grants of pending users
     */
    public async switchDomain(): Promise<void> {
        this.progress.set(0);
        await this.runBusy(async () => {
            const result = await this.migration.rewrap(this.sources(), this.publicKeys(), done => this.progress.set(done));
            this.report.set(result.report);
            this.importResults.set(await this.migration.switchDomain(result.migrationPackage));
            this.toast.sendToast('LBL_DATA_SAVED', 'success');
        });
    }

    /**
     * run an action with the busy overlay, showing a toast with the reason when it fails
     * @param action
     */
    private async runBusy(action: () => Promise<void>): Promise<void> {
        this.isBusy.set(true);
        const awaitModal = this.modal.await('LBL_PROCESSING');
        try {
            await action();
        } catch (error) {
            const isWrongPasskey = error instanceof SecretsVaultError && error.code === 'noMatchingKey';
            this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error', isWrongPasskey ? this.language.getLabel('MSG_SECRETS_MIGRATION_WRONG_BREAK_GLASS') : this.crypto.describeError(error));
        } finally {
            awaitModal.emit(true);
            this.isBusy.set(false);
        }
    }
}
