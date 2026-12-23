<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceSession\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceSession\SpiceAgentSession;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * starts, reports and ends the agent session of the current user's session
 */
class SpiceAgentSessionController
{
    /**
     * whether the current session has an active agent session
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getAgentSession(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(['active' => SpiceAgentSession::isActive()]);
    }

    /**
     * starts an agent session as a copy of the current session and returns its token
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not hand over to an agent or the current session is an agent session itself
     * @throws \Exception when the access rights can not be determined
     */
    public function startAgentSession(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('Application', 'agenthandover')) {
            throw new ForbiddenException('No right to hand over to an agent.');
        }

        return $res->withJson(['id' => SpiceAgentSession::start()]);
    }

    /**
     * ends the agent session of the current session
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function stopAgentSession(Request $req, Response $res, array $args): Response
    {
        SpiceAgentSession::stop();

        return $res->withStatus(204);
    }
}
