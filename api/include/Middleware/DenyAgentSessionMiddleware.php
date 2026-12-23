<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Routing\RouteContext;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceSession\SpiceAgentSession;

/**
 * refuses requests of an agent session that would change users, their credentials or access rights, or reveal the token of another session
 */
class DenyAgentSessionMiddleware
{
    /**
     * routes an agent session can not use at all: credentials and logins (except reading its own login and logging out), sessions, secrets,
     * and the logs, which hold session ids
     */
    private const DENIED_ROUTES = '#^/(authentication/(?!login$)|spicesession/|admin/spicesession/|admin/(apilog|crmlog|log)(/|$)|admin/user$|secrets/)#';

    /**
     * routes an agent session can only read: users with their preferences and access rights, and settings per user outside the modules;
     * a user id in a module route is business data, e.g. the participant of a meeting
     */
    private const READ_ONLY_ROUTES = '#^/module/(Users?|UserPreferences|SpiceACL\w*)(/|$)|/preferences(/|$)|^/(?!module/).*\{user_?id\}#i';

    /**
     * modules an agent session can only read, also through the generic module routes
     */
    private const READ_ONLY_MODULES = '#^(Users|UserPreferences|SpiceACL\w*)$#i';

    /**
     * tables an agent session can not reach through the generic configuration routes
     */
    private const DENIED_TABLES = '#^(users?(_.*)?|authentication_.*|sysauthconfig|spiceacl.*)$#i';

    /**
     * @param array $route the definition of the route the middleware guards
     */
    public function __construct(private array $route)
    {
    }

    /**
     * @param Request $request
     * @param RequestHandler $handler
     * @return ResponseInterface
     * @throws ForbiddenException when an agent session may not use the route with these arguments
     */
    public function __invoke(Request $request, RequestHandler $handler): ResponseInterface
    {
        if ($this->isDenied(RouteContext::fromRequest($request)->getRoute()->getArguments())) {
            SpiceAgentSession::deny('An agent session can not change users, credentials or access rights, or read other sessions.');
        }

        return $handler->handle($request);
    }

    /**
     * whether an agent session may not use the route with the given path arguments
     * @param array $arguments
     * @return bool
     */
    private function isDenied(array $arguments): bool
    {
        $module = $arguments['beanName'] ?? $arguments['module'] ?? '';

        # the trackers hold the session ids of all users
        if (preg_match(self::DENIED_ROUTES, $this->route['route']) || strcasecmp($module, 'Trackers') === 0) return true;
        if (preg_match(self::DENIED_TABLES, $arguments['table'] ?? '')) return true;
        if (strtolower($this->route['method']) === 'get') return false;

        return preg_match(self::READ_ONLY_ROUTES, $this->route['route']) || preg_match(self::READ_ONLY_MODULES, $module);
    }
}
