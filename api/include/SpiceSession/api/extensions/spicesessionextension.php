<?php

/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSession\api\controllers\SpiceSessionController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

$openAPI = new OpenApiResponse();

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('spicesession', '1.0', [], [
    [
        'method' => 'get',
        'route' => '/admin/spicesession/sessions',
        'class' => SpiceSessionController::class,
        'function' => 'getSessions',
        'scope' => 'read',
        'description' => 'returns all sessions currently held by the configured session handler, agent sessions name the session they were started from',
        'options' => ['adminOnly' => true],
        'responses' => $openAPI->json('the sessions, named by the md5 hash of their id since the id is also the token')->arrayOfObjects(
            $openAPI->property('id', ValidationMiddleware::TYPE_STRING, '5d41402abc4b2a76b9719d911017c592', ['description' => 'the md5 hash of the session id'], true),
            $openAPI->property('userId', ValidationMiddleware::TYPE_STRING, '1', ['description' => 'the id of the user, null when nobody is logged in']),
            $openAPI->property('userName', ValidationMiddleware::TYPE_STRING, 'admin', ['description' => 'the user name, null when nobody is logged in']),
            $openAPI->property('agentSessionOf', ValidationMiddleware::TYPE_STRING, '7d793037a0760186574b0282f2f435e7', ['description' => 'the hash of the session an agent session was started from, null for any other session']),
            $openAPI->property('impersonatingUserId', ValidationMiddleware::TYPE_STRING, '2f1c7a52-8f0e-4b8e-9a57-3f0b6d1c2e4a', ['description' => 'the id of the user impersonating the user of the session, null when it is not impersonated']),
            $openAPI->property('impersonatingUserName', ValidationMiddleware::TYPE_STRING, 'apiuser', ['description' => 'the user name of the impersonating user, null when the session is not impersonated']),
            $openAPI->property('isMCP', ValidationMiddleware::TYPE_BOOL, 'false', ['description' => 'true when an MCP client used the session'], true),
            $openAPI->property('size', ValidationMiddleware::TYPE_NUMERIC, '20480', ['description' => 'the size of the session content in bytes'], true),
            $openAPI->property('isCurrent', ValidationMiddleware::TYPE_BOOL, 'false', ['description' => 'true for the session of the request'], true),
            $openAPI->property('lastActivity', ValidationMiddleware::TYPE_STRING, '2026-12-22 12:00:00', ['description' => 'the last use of the session']),
            $openAPI->property('expiration', ValidationMiddleware::TYPE_STRING, '2026-12-22 14:00:00', ['description' => 'when the session expires']),
        ),
    ],
    [
        'method' => 'get',
        'route' => '/admin/spicesession/session/{id}',
        'class' => SpiceSessionController::class,
        'function' => 'getSession',
        'description' => 'returns the deserialized content of a session',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_ALPHANUMERIC
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/admin/spicesession/session/{id}',
        'class' => SpiceSessionController::class,
        'function' => 'deleteSession',
        'scope' => 'delete',
        'description' => 'deletes a session and all agent sessions started from it, e.g. to force a user to log out. The session of the request is not deleted.',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the md5 hash of the session id, as the list of sessions returns it',
                'type' => ValidationMiddleware::TYPE_ALPHANUMERIC,
                'example' => '5d41402abc4b2a76b9719d911017c592'
            ]
        ],
        'responses' => $openAPI->json('the result of the deletion')->object(
            $openAPI->property('success', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'false when the session was not found or is the session of the request'], true)
        ),
    ],
]);
