<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSession\api\controllers\SpiceAgentSessionController;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

$openAPI = new OpenApiResponse();

RESTManager::getInstance()->registerExtension('spiceagentsession', '1.0', [], [
    [
        'method'      => 'get',
        'route'       => '/spicesession/agentsession',
        'class'       => SpiceAgentSessionController::class,
        'function'    => 'getAgentSession',
        'description' => 'tells whether the current session has an agent session that has not ended or expired',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'responses'   => $openAPI->json('the state of the agent session of the current session')->object(
            $openAPI->property('active', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'true while the agent session can still be used'], true)
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/spicesession/agentsession',
        'class'       => SpiceAgentSessionController::class,
        'function'    => 'startAgentSession',
        'description' => 'starts an agent session: a copy of the current session under its own id, linked to it, with the same user and admin state, for an AI agent to authenticate with in the OAuth-Token header. Requires the ACL action agenthandover or all on the module Application. The agent session can not change users, credentials or access rights. An agent session started before by the same session is ended first. It ends when the user stops it, logs out, or it expires like any session. 403 without the right or when called from an agent session.',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'responses'   => $openAPI->json('the agent session that was started')->object(
            $openAPI->property('id', ValidationMiddleware::TYPE_STRING, 'k3j5h2g8f9d7s6a4q1w2e3r4t5', ['description' => 'the id of the agent session, to be sent as OAuth-Token header'], true)
        ),
    ],
    [
        'method'      => 'delete',
        'route'       => '/spicesession/agentsession',
        'class'       => SpiceAgentSessionController::class,
        'function'    => 'stopAgentSession',
        'description' => 'ends the agent session of the current session; requests with its token are refused from then on. Nothing happens when there is none.',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'responses'   => $openAPI->empty('the agent session is ended'),
    ],
]);
