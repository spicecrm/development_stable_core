<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceSession;

use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\TimeDate;

/**
 * an agent session is a copy of the current user's session under its own id, handed to an AI agent as its token;
 * both sessions know each other: the user can end the agent session, and it is refused once the original session is gone
 */
class SpiceAgentSession
{
    /**
     * error code of a request refused because it comes from an agent session
     */
    public const ERROR_AGENT_SESSION_DENIED = 'agentSessionDenied';

    /**
     * the key in the original session that holds the id of its agent session
     */
    private const AGENT_SESSION_KEY = 'agent_session_id';

    /**
     * the key in the agent session that holds the id of the original session, its presence marks a session as agent session
     */
    private const ORIGINAL_SESSION_KEY = 'agent_session_original_id';

    /**
     * whether the current request runs in an agent session
     * @return bool
     */
    public static function isAgentSession(): bool
    {
        return !empty($_SESSION[self::ORIGINAL_SESSION_KEY]);
    }

    /**
     * refuses the current request when it runs in an agent session
     * @param string $message
     * @return void
     * @throws ForbiddenException when the current session is an agent session
     */
    public static function deny(string $message): void
    {
        if (self::isAgentSession()) {
            throw new ForbiddenException($message, self::ERROR_AGENT_SESSION_DENIED);
        }
    }

    /**
     * starts an agent session linked to the current session, replacing one started before
     * @return string the id of the agent session, which is its token
     * @throws ForbiddenException when the current session is an agent session itself
     */
    public static function start(): string
    {
        self::deny('An agent session can not start another agent session.');
        self::stop();

        $agentSession = $_SESSION;
        $agentSession[self::ORIGINAL_SESSION_KEY] = session_id();
        $agentSession['agent_session_started'] = TimeDate::getInstance()->nowDb();

        $agentSessionId = session_create_id();
        self::runInSession($agentSessionId, function () use ($agentSession): void {
            $_SESSION = $agentSession;
        });

        $_SESSION[self::AGENT_SESSION_KEY] = $agentSessionId;

        return $agentSessionId;
    }

    /**
     * whether the current session has an agent session that has not ended yet, forgetting one that expired
     * @return bool
     */
    public static function isActive(): bool
    {
        $agentSessionId = $_SESSION[self::AGENT_SESSION_KEY] ?? null;
        if (empty($agentSessionId)) return false;

        $exists = self::sessionExists($agentSessionId);
        if (!$exists) unset($_SESSION[self::AGENT_SESSION_KEY]);

        return $exists;
    }

    /**
     * ends the agent session of the current session, if there is one
     * @return void
     */
    public static function stop(): void
    {
        $agentSessionId = $_SESSION[self::AGENT_SESSION_KEY] ?? null;
        if (empty($agentSessionId)) return;

        self::runInSession($agentSessionId, function (): void {
            session_destroy();
        });

        unset($_SESSION[self::AGENT_SESSION_KEY]);
    }

    /**
     * whether the current session may still be used: an agent session only while the session it was copied from exists, any other session always;
     * an agent session that lost its original session is destroyed
     * @return bool
     */
    public static function isUsable(): bool
    {
        if (!self::isAgentSession() || self::sessionExists($_SESSION[self::ORIGINAL_SESSION_KEY])) return true;

        session_destroy();
        $_SESSION = [];

        return false;
    }

    /**
     * replaces the ids of linked sessions in the content of a session by their hash, since a session id is also the token of that session
     * @param array $content
     * @return array
     */
    public static function maskLinkedSessions(array $content): array
    {
        foreach ([self::AGENT_SESSION_KEY, self::ORIGINAL_SESSION_KEY] as $key) {
            if (!empty($content[$key])) $content[$key] = md5($content[$key]);
        }

        return $content;
    }

    /**
     * the hash of the session an agent session was started from
     * @param array $content the content of a session
     * @return string|null null when the content is not that of an agent session
     */
    public static function getOriginalSessionHash(array $content): ?string
    {
        return empty($content[self::ORIGINAL_SESSION_KEY]) ? null : md5($content[self::ORIGINAL_SESSION_KEY]);
    }

    /**
     * whether an authenticated session with the given id exists; reads it without writing, so a request running in it at the same time loses nothing
     * @param string $sessionId
     * @return bool
     */
    private static function sessionExists(string $sessionId): bool
    {
        $currentSessionId = session_id();
        $currentSession = $_SESSION;
        session_write_close();

        session_id($sessionId);
        session_start(['read_and_close' => true]);
        $exists = !empty($_SESSION['authenticated_user_id']);

        self::returnToSession($currentSessionId, $currentSession);

        return $exists;
    }

    /**
     * runs the callback with the given session open in place of the current one, then returns to the current session
     * @param string $sessionId
     * @param callable $callback
     * @return void
     */
    private static function runInSession(string $sessionId, callable $callback): void
    {
        $currentSessionId = session_id();
        $currentSession = $_SESSION;
        session_write_close();

        session_id($sessionId);
        session_start();
        $callback();
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

        self::returnToSession($currentSessionId, $currentSession);
    }

    /**
     * opens the session of the current request again, with the content it had before another session was opened
     * @param string $sessionId
     * @param array $content
     * @return void
     */
    private static function returnToSession(string $sessionId, array $content): void
    {
        session_id($sessionId);
        session_start();
        $_SESSION = $content;
    }
}
