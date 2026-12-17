<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceSecrets;

use SpiceCRM\includes\authentication\PasskeyAuthenticate\PasskeyUtils;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\Secrets\Secret;

/**
 * moves the secrets vault to a system with another passkey relying party: exports the target's public keys,
 * exports the source's secrets with their break glass wraps, and imports the secrets re-wrapped in the browser
 */
class SecretsMigrationHandler
{
    /**
     * the record fields of a secret carried in a migration package next to its crypto fields
     */
    private const RECORD_FIELDS = ['name', 'username', 'parent_type', 'parent_id', 'assigned_user_id', 'created_by', 'date_entered'];

    /**
     * the public keys of this system a source system re-wraps its secrets for
     * @param string $rpId the relying party of this system
     * @return array{rpId: string, breakGlassPublicKey: ?string, users: array<int, array{userId: string, userName: string, publicKey: string}>}
     */
    public function getTargetPublicKeys(string $rpId): array
    {
        $breakGlassPublicKey = SpiceConfig::getInstance()->get('system.decryption_break_glass_public_key');

        return [
            'rpId' => $rpId,
            'breakGlassPublicKey' => $breakGlassPublicKey ?: null,
            'users' => $this->getUserPublicKeys($rpId),
        ];
    }

    /**
     * the keys of the new host a domain switch on this database re-wraps the secrets for
     * @param string $targetRpId the relying party the secrets are re-wrapped for
     * @param string $targetUniqueKey the unique key of the installation serving the new host, which owns its break glass passkey
     * @return array{rpId: string, breakGlassPublicKey: ?string, users: array<int, array{userId: string, userName: string, publicKey: string}>}
     * @throws \Exception when the passkey library cannot be initialized
     */
    public function getDomainSwitchKeys(string $targetRpId, string $targetUniqueKey): array
    {
        return [
            'rpId' => $targetRpId,
            'breakGlassPublicKey' => (new PasskeyUtils($targetRpId))->getEncryptionPublicKey($targetUniqueKey, $targetRpId),
            'users' => $this->getUserPublicKeys($targetRpId),
        ];
    }

    /**
     * every user's secrets-vault public key registered for this relying party, with the user's name; break glass passkeys belong to no user and are left out
     * @param string $rpId
     * @return array<int, array{userId: string, userName: string, publicKey: string}>
     */
    private function getUserPublicKeys(string $rpId): array
    {
        $db = DBManagerFactory::getInstance();
        $rpIdQuoted = $db->quote($rpId);
        $rows = $db->fetchAll("SELECT DISTINCT p.user_id, p.encryption_public_key, u.user_name FROM authentication_passkeys p INNER JOIN users u ON u.id = p.user_id WHERE p.relying_party = '$rpIdQuoted' AND p.encryption_public_key IS NOT NULL AND u.deleted = 0 ORDER BY u.user_name") ?: [];

        return array_map(fn(array $row) => [
            'userId' => $row['user_id'],
            'userName' => $row['user_name'],
            'publicKey' => $row['encryption_public_key'],
        ], $rows);
    }

    /**
     * every secret of this system with its record fields, ciphertext, break glass wrap and grantees, never a grantee's wrap
     * @return array<int, array{id: string, record: array<string, ?string>, secret: string, iv: string, breakGlass: ?array{wrappedDek: string, dekIv: string, ephemeralPublicKey: string}, grantees: array<int, array{userId: string, userName: string}>}>
     */
    public function getSourceSecrets(): array
    {
        $db = DBManagerFactory::getInstance();
        $granteesBySecretId = $this->getGranteesBySecretId();

        # plain SQL instead of the bean list, so no ACL filter can leave a secret out of the migration
        $recordFields = implode(', ', self::RECORD_FIELDS);
        $rows = $db->fetchAll("SELECT id, $recordFields, secret, iv, break_glass_wrapped_dek, break_glass_dek_iv, break_glass_ephemeral_public_key FROM secrets WHERE deleted = 0 ORDER BY name") ?: [];

        return array_map(fn(array $row) => [
            'id' => $row['id'],
            'record' => array_intersect_key($row, array_flip(self::RECORD_FIELDS)),
            'secret' => $row['secret'],
            'iv' => $row['iv'],
            'breakGlass' => empty($row['break_glass_wrapped_dek']) ? null : [
                'wrappedDek' => $row['break_glass_wrapped_dek'],
                'dekIv' => $row['break_glass_dek_iv'],
                'ephemeralPublicKey' => $row['break_glass_ephemeral_public_key'],
            ],
            'grantees' => $granteesBySecretId[$row['id']] ?? [],
        ], $rows);
    }

    /**
     * the active grantees of every secret, keyed by secret id
     * @return array<string, array<int, array{userId: string, userName: string}>>
     */
    private function getGranteesBySecretId(): array
    {
        $rows = DBManagerFactory::getInstance()->fetchAll("SELECT su.secret_id, su.user_id, u.user_name FROM secrets_users su INNER JOIN users u ON u.id = su.user_id WHERE su.deleted = 0 ORDER BY u.user_name") ?: [];

        $granteesBySecretId = [];
        foreach ($rows as $row) {
            $granteesBySecretId[$row['secret_id']][] = ['userId' => $row['user_id'], 'userName' => $row['user_name']];
        }
        return $granteesBySecretId;
    }

    /**
     * create or update the secrets of a migration package re-wrapped for this system, replacing all their grants
     * @param array{sourceRpId: string, targetRpId: string, secrets: array<int, array>} $package
     * @param string $rpId the relying party of this system
     * @return array<int, array{id: string, name: string, status: string, grants: int, pending: int}>
     * @throws BadRequestException when the package was made for another system or a secret in it is incomplete
     * @throws \Exception when a secret cannot be saved
     */
    public function importPackage(array $package, string $rpId): array
    {
        if (($package['targetRpId'] ?? null) !== $rpId) {
            throw new BadRequestException('The package was re-wrapped for another system.', 'secretsMigrationWrongTarget');
        }

        $secrets = $package['secrets'] ?? [];
        array_walk($secrets, fn(array $secretData) => $this->validateSecret($secretData));

        return array_map(fn(array $secretData) => $this->importSecret($secretData), $secrets);
    }

    /**
     * replace the break glass wrap and the given users' grants of the secrets re-wrapped for another host of this database,
     * keeping the grants of users without a key on that host
     * @param array{sourceRpId: string, targetRpId: string, secrets: array<int, array>} $package
     * @param string $rpId the relying party the switch was run on
     * @return array<int, array{id: string, name: string, status: string, grants: int, pending: int}>
     * @throws BadRequestException when the package was not made on this host or a secret in it is incomplete
     * @throws \Exception when a secret cannot be saved
     */
    public function switchDomain(array $package, string $rpId): array
    {
        if (($package['sourceRpId'] ?? null) !== $rpId || empty($package['targetRpId'])) {
            throw new BadRequestException('The secrets were not re-wrapped on this host.', 'secretsMigrationWrongTarget');
        }

        $secrets = $package['secrets'] ?? [];
        array_walk($secrets, fn(array $secretData) => $this->validateSecret($secretData));

        return array_map(fn(array $secretData) => $this->switchSecret($secretData), $secrets);
    }

    /**
     * store one secret's new break glass wrap and update the grants of the users re-wrapped for, leaving every other grant
     * @param array $secretData
     * @return array{id: string, name: string, status: string, grants: int, pending: int}
     * @throws \Exception when the secret cannot be saved
     */
    private function switchSecret(array $secretData): array
    {
        /** @var Secret $secret */
        $secret = BeanFactory::getBean('Secrets', $secretData['id']);
        if (!$secret) {
            return ['id' => $secretData['id'], 'name' => $secretData['record']['name'], 'status' => 'notFound', 'grants' => 0, 'pending' => 0];
        }

        $secret->break_glass_wrapped_dek = $secretData['breakGlass']['wrappedDek'];
        $secret->break_glass_dek_iv = $secretData['breakGlass']['dekIv'];
        $secret->break_glass_ephemeral_public_key = $secretData['breakGlass']['ephemeralPublicKey'];
        # adding a grant the user already holds replaces its wrap, so the grants of pending users stay as they are
        $secret->applyGrants($secretData['grants'] ?? []);

        return [
            'id' => $secret->id,
            'name' => $secret->name,
            'status' => 'updated',
            'grants' => count($secretData['grants'] ?? []),
            'pending' => count($secretData['pendingUserIds'] ?? []),
        ];
    }

    /**
     * refuse a package secret that lacks an id, its ciphertext, its break glass wrap or a complete grant
     * @param array $secretData
     * @return void
     * @throws BadRequestException when a required value is missing
     */
    private function validateSecret(array $secretData): void
    {
        $wrapFields = ['wrappedDek', 'dekIv', 'ephemeralPublicKey'];
        $isComplete = !empty($secretData['id']) && !empty($secretData['secret']) && !empty($secretData['iv'])
            && !empty($secretData['record']['name']) && $this->hasValues($secretData['breakGlass'] ?? [], $wrapFields);

        foreach ($secretData['grants'] ?? [] as $grant) {
            $isComplete = $isComplete && $this->hasValues($grant, array_merge(['userId'], $wrapFields));
        }

        if (!$isComplete) {
            throw new BadRequestException('A secret in the package is incomplete.', 'secretsMigrationIncomplete');
        }
    }

    /**
     * true if every given key has a non-empty value
     * @param array $values
     * @param string[] $keys
     * @return bool
     */
    private function hasValues(array $values, array $keys): bool
    {
        foreach ($keys as $key) {
            if (empty($values[$key])) return false;
        }
        return true;
    }

    /**
     * create the secret with its source id, or update it on a re-run, then replace its grants
     * @param array $secretData
     * @return array{id: string, name: string, status: string, grants: int, pending: int}
     * @throws \Exception when the secret cannot be saved
     */
    private function importSecret(array $secretData): array
    {
        /** @var Secret $secret */
        $secret = BeanFactory::getBean('Secrets', $secretData['id']);
        $isNew = !$secret;
        if ($isNew) {
            $secret = BeanFactory::newBean('Secrets');
            $secret->id = $secretData['id'];
            $secret->new_with_id = true;
            $secret->set_created_by = false;
        }

        foreach (self::RECORD_FIELDS as $field) {
            $secret->$field = $secretData['record'][$field] ?? null;
        }
        $secret->secret = $secretData['secret'];
        $secret->iv = $secretData['iv'];
        $secret->break_glass_wrapped_dek = $secretData['breakGlass']['wrappedDek'];
        $secret->break_glass_dek_iv = $secretData['breakGlass']['dekIv'];
        $secret->break_glass_ephemeral_public_key = $secretData['breakGlass']['ephemeralPublicKey'];
        $secret->save();

        $grants = $secretData['grants'] ?? [];
        $secret->replaceGrants($grants);

        return [
            'id' => $secret->id,
            'name' => $secret->name,
            'status' => $isNew ? 'created' : 'updated',
            'grants' => count($grants),
            'pending' => count($secretData['pendingUserIds'] ?? []),
        ];
    }
}
