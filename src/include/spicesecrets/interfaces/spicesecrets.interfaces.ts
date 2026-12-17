import {SpiceBeanI} from '../../../objectcomponents/interfaces/objectcomponents.interfaces';

/**
 * a user eligible to be granted decrypt access to a secret - only users with a stored
 * secrets-vault encryption public key can appear here
 */
export interface SecretGrantableUserI {
    id: string;
    user_name: string;
    first_name: string;
    last_name: string;
}

/**
 * one recipient's wrapped DEK, sent to the backend as part of a secret's create/grant payload
 */
export interface SecretGrantPayloadI {
    userId: string;
    wrappedDek: string;
    dekIv: string;
    ephemeralPublicKey: string;
}

/**
 * the reveal() endpoint's response: a secret's ciphertext and the current user's own wrapped DEK
 */
export interface SecretRevealResponseI {
    ciphertext: string;
    iv: string;
    wrappedDek: string;
    dekIv: string;
    ephemeralPublicKey: string;
}

/**
 * a secret's default-loaded "users" relationship data, keyed by granted user id
 */
export interface SecretUsersLinkI {
    beans: Record<string, SecretGrantableUserI>;
}

/**
 * a secret record as shown in the panel's list, including its default-loaded "users" relationship data
 */
export interface SecretListItemI extends SpiceBeanI {
    username?: string;
    created_by: string;
    created_by_user?: {full_name?: string};
    parent_type?: string;
    parent_id?: string;
    parent_name?: string;
    users?: SecretUsersLinkI;
}

/**
 * a secret as shown on a dashlet card, with its ownership, decrypt access and grant count worked out once
 */
export interface SecretCardI {
    secret: SecretListItemI;
    isOwner: boolean;
    canDecrypt: boolean;
    grantCount: number;
    ownerName: string;
}

/**
 * what the secrets migration does: move the vault to another system, or switch the host name on the same database
 */
export type SecretsMigrationModeT = 'transfer' | 'switch';

/**
 * which side of a transfer this system is: the old system the secrets come from, or the new one they go to
 */
export type SecretsMigrationRoleT = 'source' | 'target';

/**
 * one user's secrets-vault public key on the target system of a migration
 */
export interface SecretsMigrationUserKeyI {
    userId: string;
    userName: string;
    publicKey: string;
}

/**
 * the public keys file exported on the target system of a migration
 */
export interface SecretsMigrationPublicKeysI {
    rpId: string;
    breakGlassPublicKey: string | null;
    users: SecretsMigrationUserKeyI[];
}

/**
 * a public key shown with its short fingerprint, so the admin can compare it between both systems
 */
export interface SecretsMigrationFingerprintI {
    name: string;
    fingerprint: string;
}

/**
 * the record fields of a secret carried in a migration package next to its crypto fields
 */
export interface SecretsMigrationRecordI {
    name: string;
    username: string | null;
    parent_type: string | null;
    parent_id: string | null;
    assigned_user_id: string | null;
    created_by: string | null;
    date_entered: string | null;
}

/**
 * a user holding a decrypt grant on a secret of the source system
 */
export interface SecretsMigrationGranteeI {
    userId: string;
    userName: string;
}

/**
 * a wrapped DEK as stored for one recipient
 */
export interface SecretsMigrationWrapI {
    wrappedDek: string;
    dekIv: string;
    ephemeralPublicKey: string;
}

/**
 * a secret of the source system as returned for re-wrapping: its ciphertext, break glass wrap and grantees
 */
export interface SecretsMigrationSourceI {
    id: string;
    record: SecretsMigrationRecordI;
    secret: string;
    iv: string;
    breakGlass: SecretsMigrationWrapI | null;
    grantees: SecretsMigrationGranteeI[];
}

/**
 * a secret of a migration package, re-wrapped for the target system's keys
 */
export interface SecretsMigrationPackageSecretI {
    id: string;
    record: SecretsMigrationRecordI;
    secret: string;
    iv: string;
    breakGlass: SecretsMigrationWrapI;
    grants: SecretGrantPayloadI[];
    pendingUserIds: string[];
}

/**
 * the migration package file produced on the source system and imported on the target system
 */
export interface SecretsMigrationPackageI {
    sourceRpId: string;
    targetRpId: string;
    createdAt: string;
    secrets: SecretsMigrationPackageSecretI[];
}

/**
 * a grantee without a key on the target system, with the number of secrets they are pending for
 */
export interface SecretsMigrationPendingUserI {
    userName: string;
    secretCount: number;
}

/**
 * what a re-wrap run will do or did: the secrets it covers, skips and failed on, and the pending users
 */
export interface SecretsMigrationReportI {
    total: number;
    rewrapped: number;
    withoutBreakGlass: string[];
    failed: string[];
    pendingUsers: SecretsMigrationPendingUserI[];
}

/**
 * what happened to one secret of an import or a domain switch
 */
export type SecretsMigrationImportStatusT = 'created' | 'updated' | 'notFound';

/**
 * the result of importing one secret of a migration package on the target system
 */
export interface SecretsMigrationImportResultI {
    id: string;
    name: string;
    status: SecretsMigrationImportStatusT;
    grants: number;
    pending: number;
}
