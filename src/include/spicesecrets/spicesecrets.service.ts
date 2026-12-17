import {inject, Injectable} from '@angular/core';
import {firstValueFrom} from 'rxjs';
import {backend} from '../../services/backend.service';
import {helper} from '../../services/helper.service';
import {SecretsCryptoService, SecretsVaultError} from '../../services/secretscrypto.service';
import {
    SecretGrantPayloadI,
    SecretsMigrationFingerprintI,
    SecretsMigrationImportResultI,
    SecretsMigrationPackageI,
    SecretsMigrationPackageSecretI,
    SecretsMigrationPendingUserI,
    SecretsMigrationPublicKeysI,
    SecretsMigrationReportI,
    SecretsMigrationSourceI
} from './interfaces/spicesecrets.interfaces';

/**
 * moves the secrets vault to a system with another passkey relying party: exports the target's public keys,
 * re-wraps every secret's DEK on the source with the break glass key, and imports the package on the target
 */
@Injectable({providedIn: 'root'})
export class SpiceSecretsMigrationService {

    /**
     * loads the public keys and the source secrets and posts the package
     */
    private backend = inject(backend);
    /**
     * downloads the exported files
     */
    private helper = inject(helper);
    /**
     * runs the passkey ceremony and the envelope encryption
     */
    private crypto = inject(SecretsCryptoService);

    /**
     * the passkey relying party of this system
     */
    public readonly rpId: string = window.location.hostname;

    /**
     * load the public keys of this system for a source system to re-wrap its secrets for
     */
    public loadTargetPublicKeys(): Promise<SecretsMigrationPublicKeysI> {
        return firstValueFrom(this.backend.getRequest('secrets/migration/publickeys', {rpId: this.rpId}));
    }

    /**
     * load every secret of this system with its ciphertext, break glass wrap and grantees
     */
    public loadSourceSecrets(): Promise<SecretsMigrationSourceI[]> {
        return firstValueFrom(this.backend.getRequest('secrets/migration/sources'));
    }

    /**
     * load the keys of another host of the same database
     * @param targetRpId the new host name
     * @param targetUniqueKey the unique key of the system serving the new host, which owns its break glass key
     */
    public loadDomainSwitchKeys(targetRpId: string, targetUniqueKey: string): Promise<SecretsMigrationPublicKeysI> {
        return firstValueFrom(this.backend.getRequest('secrets/migration/domainswitch/keys', {targetRpId, targetUniqueKey}));
    }

    /**
     * store secrets re-wrapped for another host of the same database, keeping the grants of users without a key there
     * @param migrationPackage
     */
    public switchDomain(migrationPackage: SecretsMigrationPackageI): Promise<SecretsMigrationImportResultI[]> {
        return firstValueFrom(this.backend.postRequest('secrets/migration/domainswitch', {}, {rpId: this.rpId, package: migrationPackage}));
    }

    /**
     * create or update the secrets of a package on this system, replacing their grants
     * @param migrationPackage
     */
    public importPackage(migrationPackage: SecretsMigrationPackageI): Promise<SecretsMigrationImportResultI[]> {
        return firstValueFrom(this.backend.postRequest('secrets/migration/import', {}, {rpId: this.rpId, package: migrationPackage}));
    }

    /**
     * a value as the pretty printed json text written into the migration files
     * @param value
     */
    public serialize(value: SecretsMigrationPublicKeysI | SecretsMigrationPackageI): string {
        return JSON.stringify(value, null, 2);
    }

    /**
     * download a json text as a file
     * @param content
     * @param fileName
     */
    public downloadJson(content: string, fileName: string): void {
        const bytes = new TextEncoder().encode(content);
        this.helper.downloadFileInBrowser(this.crypto.arrayBufferToBase64(bytes.buffer), 'application/json', fileName);
    }

    /**
     * the SHA-256 of a file's text as hex in groups of eight, the same value shasum -a 256 prints for the file
     * @param content
     */
    public async checksum(content: string): Promise<string> {
        return (await this.sha256Hex(new TextEncoder().encode(content).buffer)).match(/.{8}/g).join(' ');
    }

    /**
     * the file name of an export, with the system's host and today's date
     * @param prefix
     */
    public buildFileName(prefix: string): string {
        return `${prefix}-${this.rpId}-${new Date().toISOString().substring(0, 10)}.json`;
    }

    /**
     * parse a public keys file, returning null when it is no public keys file
     * @param content the file content as text
     */
    public parsePublicKeys(content: string): SecretsMigrationPublicKeysI | null {
        const parsed = this.parseJson(content) as SecretsMigrationPublicKeysI;
        const isValid = typeof parsed?.rpId === 'string' && Array.isArray(parsed.users) && parsed.users.every(user => !!user.userId && !!user.publicKey);
        return isValid ? parsed : null;
    }

    /**
     * parse a migration package file, returning null when it is no migration package
     * @param content the file content as text
     */
    public parsePackage(content: string): SecretsMigrationPackageI | null {
        const parsed = this.parseJson(content) as SecretsMigrationPackageI;
        const isValid = typeof parsed?.targetRpId === 'string' && typeof parsed.sourceRpId === 'string' && Array.isArray(parsed.secrets);
        return isValid ? parsed : null;
    }

    /**
     * the break glass key and every user key of a public keys file with its fingerprint
     * @param publicKeys
     * @param breakGlassName the display name of the break glass key
     */
    public async buildFingerprints(publicKeys: SecretsMigrationPublicKeysI, breakGlassName: string): Promise<SecretsMigrationFingerprintI[]> {
        const keys = [{name: breakGlassName, publicKey: publicKeys.breakGlassPublicKey}, ...publicKeys.users.map(user => ({name: user.userName, publicKey: user.publicKey}))];
        return Promise.all(keys.filter(key => !!key.publicKey).map(async key => ({name: key.name, fingerprint: await this.fingerprint(key.publicKey)})));
    }

    /**
     * what a re-wrap of the source secrets for the given keys will do, before anything is decrypted
     * @param sources
     * @param publicKeys
     */
    public buildPrecheck(sources: SecretsMigrationSourceI[], publicKeys: SecretsMigrationPublicKeysI): SecretsMigrationReportI {
        const covered = sources.filter(source => !!source.breakGlass);
        return {
            total: sources.length,
            rewrapped: covered.length,
            withoutBreakGlass: sources.filter(source => !source.breakGlass).map(source => source.record.name),
            failed: [],
            pendingUsers: this.countPendingUsers(covered, publicKeys),
        };
    }

    /**
     * unlock with the break glass key once and re-wrap every source secret that has a break glass wrap for the target keys
     * @param sources
     * @param publicKeys
     * @param onProgress called with the number of secrets done so far
     */
    public async rewrap(sources: SecretsMigrationSourceI[], publicKeys: SecretsMigrationPublicKeysI, onProgress: (done: number) => void): Promise<{migrationPackage: SecretsMigrationPackageI, report: SecretsMigrationReportI}> {
        const privateKey = await this.unlockBreakGlass(sources.find(source => !!source.breakGlass));
        const report = this.buildPrecheck(sources, publicKeys);
        const secrets: SecretsMigrationPackageSecretI[] = [];

        for (const source of sources.filter(item => !!item.breakGlass)) {
            try {
                secrets.push(await this.rewrapSecret(source, privateKey, publicKeys));
            } catch {
                report.failed.push(source.record.name);
            }
            onProgress(secrets.length + report.failed.length);
        }
        report.rewrapped = secrets.length;

        return {
            migrationPackage: {sourceRpId: this.rpId, targetRpId: publicKeys.rpId, createdAt: new Date().toISOString(), secrets},
            report,
        };
    }

    /**
     * run the break glass passkey ceremony, failing with noMatchingKey when the unlocked key cannot open the break glass wrap of the given secret
     * @param sample a secret with a break glass wrap the unlocked key must open
     */
    private async unlockBreakGlass(sample: SecretsMigrationSourceI | undefined): Promise<CryptoKey> {
        const keyPair = await firstValueFrom(this.crypto.unlock('', true));
        if (!sample) return keyPair.privateKey;

        try {
            const dek = await this.crypto.unwrapDek(keyPair.privateKey, sample.breakGlass.wrappedDek, sample.breakGlass.dekIv, sample.breakGlass.ephemeralPublicKey);
            await this.crypto.decryptWithDek(dek, sample.secret, sample.iv);
        } catch {
            throw new SecretsVaultError('noMatchingKey');
        }
        return keyPair.privateKey;
    }

    /**
     * unwrap one secret's DEK with the break glass key, check it against the ciphertext and wrap it for the target keys
     * @param source
     * @param privateKey the break glass private key of this system
     * @param publicKeys
     */
    private async rewrapSecret(source: SecretsMigrationSourceI, privateKey: CryptoKey, publicKeys: SecretsMigrationPublicKeysI): Promise<SecretsMigrationPackageSecretI> {
        const dek = await this.crypto.unwrapDek(privateKey, source.breakGlass.wrappedDek, source.breakGlass.dekIv, source.breakGlass.ephemeralPublicKey);
        await this.crypto.decryptWithDek(dek, source.secret, source.iv);

        const keysByUserId = new Map(publicKeys.users.map(user => [user.userId, user.publicKey]));
        const grants: SecretGrantPayloadI[] = [];
        for (const grantee of source.grantees.filter(item => keysByUserId.has(item.userId))) {
            grants.push({userId: grantee.userId, ...await this.crypto.wrapDekForRecipient(dek, keysByUserId.get(grantee.userId))});
        }

        return {
            id: source.id,
            record: source.record,
            secret: source.secret,
            iv: source.iv,
            breakGlass: await this.crypto.wrapDekForRecipient(dek, publicKeys.breakGlassPublicKey),
            grants,
            pendingUserIds: source.grantees.filter(item => !keysByUserId.has(item.userId)).map(item => item.userId),
        };
    }

    /**
     * the grantees of the given secrets without a key on the target, with the number of secrets each is pending for
     * @param sources
     * @param publicKeys
     */
    private countPendingUsers(sources: SecretsMigrationSourceI[], publicKeys: SecretsMigrationPublicKeysI): SecretsMigrationPendingUserI[] {
        const userIdsWithKey = new Set(publicKeys.users.map(user => user.userId));
        const counts = new Map<string, number>();
        for (const grantee of sources.flatMap(source => source.grantees).filter(item => !userIdsWithKey.has(item.userId))) {
            counts.set(grantee.userName, (counts.get(grantee.userName) ?? 0) + 1);
        }
        return [...counts].map(([userName, secretCount]) => ({userName, secretCount}));
    }

    /**
     * the first 16 hex characters of the SHA-256 hash of a base64 public key, grouped in fours
     * @param publicKeyBase64
     */
    private async fingerprint(publicKeyBase64: string): Promise<string> {
        const hex = await this.sha256Hex(this.crypto.base64ToArrayBuffer(publicKeyBase64));
        return hex.substring(0, 16).match(/.{4}/g).join(' ');
    }

    /**
     * the SHA-256 of the given bytes as lower case hex
     * @param bytes
     */
    private async sha256Hex(bytes: ArrayBuffer): Promise<string> {
        const hash = await crypto.subtle.digest('SHA-256', bytes);
        return Array.from(new Uint8Array(hash), byte => byte.toString(16).padStart(2, '0')).join('');
    }

    /**
     * parse json, returning null for content that is no json
     * @param content
     */
    private parseJson(content: string): unknown {
        try {
            return JSON.parse(content);
        } catch {
            return null;
        }
    }
}
