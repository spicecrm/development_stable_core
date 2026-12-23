<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceSession;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * Factory/facade for the currently configured custom session handler. Only meaningful when $spice_config['session']['class'] is set, since
 * PHP's built in "files" handler (used when no class is configured) is not managed by any of our classes.
 */
class SpiceSession
{
    /**
     * the key in a session that marks it as used by an MCP client
     */
    private const MCP_KEY = 'is_mcp';

    private function __construct()
    {
    }

    /**
     * returns the fully qualified class name of the configured session handler, or null if
     * PHP's default "files" handler is in use
     *
     * @return string|null
     */
    public static function getConfiguredClass(): ?string
    {
        $class = SpiceConfig::getInstance()->config['session']['class'] ?? null;
        return $class ? "SpiceCRM\\includes\\SpiceSession\\{$class}" : null;
    }

    /**
     * returns a fresh instance of the configured session handler, or null if none is configured
     *
     * @return SpiceSessionRedis|SpiceSessionFile|null
     */
    public static function instance()
    {
        $class = self::getConfiguredClass();
        return $class ? new $class() : null;
    }

    /**
     * registers the configured handler with PHP's session engine; must run before session_start()
     */
    public static function register(): void
    {
        $instance = self::instance();
        if ($instance) {
            session_set_save_handler($instance);
        }
    }

    /**
     * marks the current session as used by an MCP client
     * @return void
     */
    public static function markAsMCP(): void
    {
        $_SESSION[self::MCP_KEY] = true;
    }

    /**
     * returns a list of all sessions currently held by the configured handler, impersonated ones with the name of the
     * impersonating user
     *
     * @return array the sessions as the handler returns them, with impersonatingUserName: string|null
     * @throws \Exception when the name of an impersonating user can not be read
     */
    public static function getActiveSessions(): array
    {
        $sessions = self::instance()?->getActiveSessions() ?? [];
        $userNames = [];

        foreach ($sessions as &$session) {
            $userId = $session['impersonatingUserId'];
            if ($userId !== null) $userNames[$userId] ??= self::getUserName($userId);
            $session['impersonatingUserName'] = $userId === null ? null : $userNames[$userId];
        }

        return $sessions;
    }

    /**
     * the name of a user, the id when the user does not exist anymore
     * @param string $userId
     * @return string
     * @throws \Exception when the database can not be read
     */
    private static function getUserName(string $userId): string
    {
        $db = DBManagerFactory::getInstance();

        return $db->getOne("SELECT user_name FROM users WHERE id = '" . $db->quote($userId) . "'") ?: $userId;
    }

    /**
     * deletes a specific session by id with its agent sessions, e.g. to force a user to log out
     *
     * @param string $id
     * @return bool
     */
    public static function deleteSession(string $id): bool
    {
        return self::deleteSessionWithAgentSessions(md5($id));
    }

    /**
     * deletes a session with its agent sessions, identified by the md5 hash returned by getActiveSessions(), so the
     * real session id (which is also the bearer token) never has to be sent to the frontend
     *
     * refuses to delete the session the current request is running under, since that would pull
     * the rug out from under the request that is asking for the deletion
     *
     * @param string $hash
     * @return bool
     */
    public static function deleteSessionByHash(string $hash): bool
    {
        $currentId = session_id();
        if ($currentId !== '' && $hash === md5($currentId)) {
            return false;
        }

        return self::deleteSessionWithAgentSessions($hash);
    }

    /**
     * deletes a session and every agent session started from it; the agent sessions are found by their own link to the
     * session, since the session itself only knows the one started last
     *
     * @param string $hash md5 hash of the session id
     * @return bool false when the session was not found, its agent sessions are deleted anyway
     */
    private static function deleteSessionWithAgentSessions(string $hash): bool
    {
        $handler = self::instance();
        if (!$handler) return false;

        $isDeleted = $handler->deleteSessionByHash($hash);

        foreach ($handler->getActiveSessions() as $session) {
            if ($session['agentSessionOf'] === $hash) $handler->deleteSessionByHash($session['id']);
        }

        return $isDeleted;
    }

    /**
     * returns the fully deserialized $_SESSION content of a session identified by the md5 hash
     * returned by getActiveSessions(), or null if not found; linked sessions are named by their hash
     *
     * @param string $hash
     * @return array|null
     */
    public static function getSessionContent(string $hash): ?array
    {
        $content = self::instance()?->getSessionContentByHash($hash);

        return $content === null ? null : SpiceAgentSession::maskLinkedSessions($content);
    }

    /**
     * decodes a raw, still-serialized session data string into an array, using PHP's own session
     * (de)serializer so this works regardless of the configured session.serialize_handler.
     *
     * decoding merges into the current $_SESSION superglobal, so the current session is backed up
     * and restored around the decode to avoid leaking a foreign session's data into the request
     * that is currently running (e.g. an admin browsing the session list).
     *
     * @param string $data raw session data, as returned by the session handler's storage
     * @return array
     */
    public static function decodeSessionData(string $data): array
    {
        if ($data === '' || session_status() !== PHP_SESSION_ACTIVE) {
            return [];
        }

        $backup = $_SESSION;
        session_decode($data);
        $decoded = $_SESSION;
        $_SESSION = $backup;

        return $decoded;
    }

    /**
     * extracts the authenticated user, the impersonating user, the link of an agent session and the MCP mark from a raw, still-serialized session data string
     *
     * @param string $data raw session data, as returned by the session handler's storage
     * @return array{userId: string|null, userName: string|null, agentSessionOf: string|null, impersonatingUserId: string|null, isMCP: bool} agentSessionOf is the md5 hash of the session an agent session was started from, null for any other session
     */
    public static function extractSessionInfo(string $data): array
    {
        $decoded = self::decodeSessionData($data);

        return [
            'userId' => $decoded['authenticated_user_id'] ?? null,
            'userName' => $decoded['authenticated_user_name'] ?? null,
            'agentSessionOf' => SpiceAgentSession::getOriginalSessionHash($decoded),
            'impersonatingUserId' => ($decoded['impersonating_user_id'] ?? null) ?: null,
            'isMCP' => !empty($decoded[self::MCP_KEY]),
        ];
    }
}
