<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceFTSManager;

use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceSocket\SpiceSocket;

/**
 * tells the open activity streams of a record through the socket that an activity was added to it; the parents come from the activity configuration
 */
class SpiceFTSActivityNotifier
{
    /**
     * the rooms to notify once the index is written, keyed by room
     * @var array<string, bool>
     */
    private static array $pendingRooms = [];

    /**
     * the rooms already notified per activity in this process, a new activity is indexed again for each record linked to it
     * @var array<string, bool>
     */
    private static array $notifiedRooms = [];

    /**
     * the socket room of the activity streams of a record
     * @param string $parentId
     * @return string
     */
    private static function getRoom(string $parentId): string
    {
        return md5("Activities:$parentId");
    }

    /**
     * queues the notification of all parents of an activity that was not in the index before
     * @param SpiceBean $bean
     * @param array{module: string, id: string}[] $parents
     * @return void
     */
    public static function queue(SpiceBean $bean, array $parents): void
    {
        if ($bean->deleted || (!$bean->isNew() && !empty($bean->date_indexed))) return;

        foreach ($parents as $parent) {
            $room = self::getRoom($parent['id']);
            if (isset(self::$notifiedRooms["$bean->id:$room"])) continue;

            self::$notifiedRooms["$bean->id:$room"] = true;
            self::$pendingRooms[$room] = true;
        }
    }

    /**
     * sends the queued notifications; they carry no data of the activity since the room is not access controlled, only the room so a stream recognizes its own
     * @return void
     */
    public static function send(): void
    {
        $rooms = array_keys(self::$pendingRooms);
        self::$pendingRooms = [];

        foreach ($rooms as $room) {
            # php turns a purely numeric array key into an integer, the socket server only matches strings
            SpiceSocket::getInstance()->emit('module', 'activityadded', (string) $room, ['room' => (string) $room]);
        }
    }

    /**
     * drops the queued notifications
     * @return void
     */
    public static function reset(): void
    {
        self::$pendingRooms = [];
    }
}
