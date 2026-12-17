<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSecrets\api\controllers\SecretsController;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

$RESTManager = RESTManager::getInstance();
$openAPI = new OpenApiResponse();

$routes = [
    [
        'method' => 'post',
        'route' => '/secrets/{secretId}/grants',
        'class' => SecretsController::class,
        'function' => 'addGrants',
        'description' => 'grant additional users decrypt access to an already-created secret',
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [
            'secretId' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the secret id', 'example' => '91e35ad0-947a-11eb-ac92-00fffe0c4f07', 'required' => true],
            'grants' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_OBJECT,
                'description' => 'one entry per newly granted user, each already wrapped client-side: {userId, wrappedDek, dekIv, ephemeralPublicKey}',
                'required' => true,
            ],
        ],
        'responses' => $openAPI->beanAsJson('the secret, re-retrieved with its "users" relationship resolved so the caller can update its own copy without a separate fetch'),
    ],
    [
        'method' => 'get',
        'route' => '/secrets/{secretId}/reveal',
        'class' => SecretsController::class,
        'function' => 'reveal',
        'description' => 'get the ciphertext and the current users wrapped DEK for one secret, so it can be decrypted client-side',
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [
            'secretId' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the secret id', 'example' => '91e35ad0-947a-11eb-ac92-00fffe0c4f07', 'required' => true],
            'breakGlass' => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_BOOL, 'description' => 'when set, return this secret\'s break glass grant wrap instead of the caller\'s own personal grant - used when the caller\'s own passkey ceremony was performed with the break glass credential rather than their personal one', 'required' => false],
        ],
        'responses' => $openAPI->json('the ciphertext and the current user\'s wrapped DEK, so it can be decrypted client-side')->object(
            $openAPI->property('ciphertext', ValidationMiddleware::TYPE_STRING, 'eF/steUhelXbQ6suA8KUoxs6J2Lv8IoP', [], true),
            $openAPI->property('iv', ValidationMiddleware::TYPE_STRING, 'eaVWhFToBxPLInAX', [], true),
            $openAPI->property('wrappedDek', ValidationMiddleware::TYPE_STRING, '', [], true),
            $openAPI->property('dekIv', ValidationMiddleware::TYPE_STRING, '', [], true),
            $openAPI->property('ephemeralPublicKey', ValidationMiddleware::TYPE_STRING, '', [], true),
        ),
    ],
    [
        'method' => 'delete',
        'route' => '/secrets/{secretId}/grants/{userId}',
        'class' => SecretsController::class,
        'function' => 'removeGrant',
        'description' => "'revoke a user's decrypt grant on a secret'",
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [
            'secretId' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the secret id', 'example' => '91e35ad0-947a-11eb-ac92-00fffe0c4f07', 'required' => true],
            'userId' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the user id whose grant should be revoked', 'example' => '91e35ad0-947a-11eb-ac92-00fffe0c4f07', 'required' => true],
        ],
        'responses' => $openAPI->beanAsJson('the secret, re-retrieved with its "users" relationship resolved so the caller can update its own copy without a separate fetch'),
    ],
    [
        'method' => 'get',
        'route' => '/secrets/breakglass/publickey',
        'class' => SecretsController::class,
        'function' => 'getBreakGlassPublicKey',
        'description' => "get the system-wide break glass recovery key's stored secrets-vault public key alone, so a newly created secret can silently wrap a grant for it - null if no break glass key is registered",
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [],
    ],
    [
        'method' => 'get',
        'route' => '/secrets/grants/mine',
        'class' => SecretsController::class,
        'function' => 'hasGrants',
        'description' => 'check whether the current user holds any decrypt grant, so the frontend can warn before they delete their passkey',
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [],
    ],
    [
        'method' => 'get',
        'route' => '/secrets/accessible',
        'class' => SecretsController::class,
        'function' => 'getAccessible',
        'description' => 'list the secrets the current user created or holds a decrypt grant for',
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [],
        'responses' => $openAPI->arrayAsJson('the secrets the current user created or was granted decrypt access to, sorted by name, each mapped like a regular Secrets record (id, name, username, parent_type, parent_id, parent_name, created_by, created_by_user, ...) with its "users" relationship - the users holding a decrypt grant - resolved under users.beans; never with its ciphertext or wrapped DEKs', ValidationMiddleware::TYPE_OBJECT),
    ],
    [
        'method' => 'get',
        'route' => '/secrets/breakglass/hasgrants',
        'class' => SecretsController::class,
        'function' => 'hasBreakGlassGrants',
        'description' => 'check whether any secret currently carries a break glass grant, so the general settings screen can warn before removing the break glass key',
        'options' => ['adminOnly' => true, 'validate' => false],
        'parameters' => [],
    ],
    [
        'method' => 'get',
        'route' => '/secrets/migration/publickeys',
        'class' => SecretsController::class,
        'function' => 'getMigrationPublicKeys',
        'description' => "get the secrets-vault public keys of this system's users and its break glass key, so a source system can re-wrap its secrets for this system",
        'scope' => 'read',
        'dictionaries' => ['authentication_passkeys', 'config'],
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'rpId' => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the passkey relying party of this system, its host name', 'example' => 'crm.example.com', 'required' => true],
        ],
        'responses' => $openAPI->json('the relying party, the break glass public key (null if none is registered) and every user with a secrets-vault public key for this relying party')->object(
            $openAPI->property('rpId', ValidationMiddleware::TYPE_STRING, 'crm.example.com', [], true),
            $openAPI->property('breakGlassPublicKey', ValidationMiddleware::TYPE_STRING, 'p2x0iT9F1H2a8pB0nWkZ7c3vYlQe5r6sTuVwXyZaBcD=', [], false),
            $openAPI->propertyArrayOfObjects('users',
                $openAPI->property('userId', ValidationMiddleware::TYPE_GUID, '91e35ad0-947a-11eb-ac92-00fffe0c4f07', [], true),
                $openAPI->property('userName', ValidationMiddleware::TYPE_STRING, 'jdoe', [], true),
                $openAPI->property('publicKey', ValidationMiddleware::TYPE_STRING, 'p2x0iT9F1H2a8pB0nWkZ7c3vYlQe5r6sTuVwXyZaBcD=', [], true),
            ),
        ),
    ],
    [
        'method' => 'get',
        'route' => '/secrets/migration/sources',
        'class' => SecretsController::class,
        'function' => 'getMigrationSources',
        'description' => 'get every secret with its record fields, ciphertext, break glass wrap and grantees, so the browser can re-wrap it for another system',
        'scope' => 'read',
        'dictionaries' => ['secrets', 'secrets_users'],
        'options' => ['adminOnly' => true, 'validate' => false],
        'parameters' => [],
        'responses' => $openAPI->arrayAsJson('one entry per secret: {id, record: {name, username, parent_type, parent_id, assigned_user_id, created_by, date_entered}, secret, iv, breakGlass: {wrappedDek, dekIv, ephemeralPublicKey} or null when the secret has no break glass grant, grantees: [{userId, userName}]}; never a grantee\'s wrapped DEK', ValidationMiddleware::TYPE_OBJECT),
    ],
    [
        'method' => 'post',
        'route' => '/secrets/migration/import',
        'class' => SecretsController::class,
        'function' => 'importMigrationPackage',
        'description' => 'create or update the secrets of a migration package re-wrapped for this system, replacing all their grants',
        'scope' => 'edit',
        'dictionaries' => ['secrets', 'secrets_users'],
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'rpId' => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the passkey relying party of this system, which must be the target of the package', 'example' => 'crm.example.com', 'required' => true],
            'package' => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_OBJECT, 'description' => 'the migration package from the source system: {sourceRpId, targetRpId, secrets: [{id, record, secret, iv, breakGlass, grants: [{userId, wrappedDek, dekIv, ephemeralPublicKey}], pendingUserIds}]}', 'required' => true],
        ],
        'responses' => $openAPI->arrayAsJson('one result per secret of the package: {id, name, status: created|updated, grants: number of grants added, pending: number of grantees without a key on this system}', ValidationMiddleware::TYPE_OBJECT),
    ],
    [
        'method' => 'get',
        'route' => '/secrets/migration/domainswitch/keys',
        'class' => SecretsController::class,
        'function' => 'getDomainSwitchKeys',
        'description' => "get the break glass key (owned by the given unique key) and the user keys of another host of the same database, so the secrets can be re-wrapped for that host",
        'scope' => 'read',
        'dictionaries' => ['authentication_passkeys'],
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'targetRpId' => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the passkey relying party the secrets are re-wrapped for, the new host name', 'example' => 'crm.example.com', 'required' => true],
            'targetUniqueKey' => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the unique key of the installation serving the new host, as shown in its general settings; it owns the break glass passkey of the new host', 'example' => 'ad54b2efba2c5277c2cbd7806f4e6d0f', 'required' => true],
        ],
        'responses' => $openAPI->json('the new host name, its break glass key (null if none is registered for the given unique key) and the users with a secrets key on it')->object(
            $openAPI->property('rpId', ValidationMiddleware::TYPE_STRING, 'crm.example.com', [], true),
            $openAPI->property('breakGlassPublicKey', ValidationMiddleware::TYPE_STRING, '80NXv3IdQlF0j7w0iu3zbubH...', [], false),
            $openAPI->propertyArrayOfObjects('users',
                $openAPI->property('userId', ValidationMiddleware::TYPE_GUID, '91e35ad0-947a-11eb-ac92-00fffe0c4f07', [], true),
                $openAPI->property('userName', ValidationMiddleware::TYPE_STRING, 'jdoe', [], true),
                $openAPI->property('publicKey', ValidationMiddleware::TYPE_STRING, 'p2x0iT9F1H2a8pB0nWkZ7c3vYlQe5r6sTuVwXyZaBcD=', [], true),
            ),
        ),
    ],
    [
        'method' => 'post',
        'route' => '/secrets/migration/domainswitch',
        'class' => SecretsController::class,
        'function' => 'switchDomain',
        'description' => 'store the secrets re-wrapped for another host of the same database: replaces the break glass wrap and the grants of the users with a key on that host, keeps the grants of all other users',
        'scope' => 'edit',
        'dictionaries' => ['secrets', 'secrets_users'],
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'rpId' => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the passkey relying party the switch was run on, which must be the source of the package', 'example' => 'crm.old-example.com', 'required' => true],
            'package' => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_OBJECT, 'description' => 'the re-wrapped secrets: {sourceRpId, targetRpId, secrets: [{id, record, secret, iv, breakGlass, grants: [{userId, wrappedDek, dekIv, ephemeralPublicKey}], pendingUserIds}]}', 'required' => true],
        ],
        'responses' => $openAPI->arrayAsJson('one result per secret: {id, name, status: updated|notFound, grants: number of grants replaced, pending: number of grantees without a key on the new host, whose grants are kept}', ValidationMiddleware::TYPE_OBJECT),
    ],
];

$RESTManager->registerExtension(
    'secrets',
    '1.0',
    [],
    $routes
);
