<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceTasks;

use DateInterval;
use DateTime;
use DateTimeZone;
use Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\Employees\Employee;

/**
 * the planner board of maintenance tasks: the unscheduled backlog, the tasks scheduled in a period by resource, the working time and absences of the employees and the conflicts between them
 */
class MaintenancePlanner
{
    /**
     * the resource module of an internal lane, an employee
     */
    public const EMPLOYEE_MODULE = 'Employees';

    /**
     * the statuses of an absence that does not take the employee away
     */
    private const IGNORED_ABSENCE_STATUSES = ['rejected', 'revoked'];

    /**
     * the start of the period, UTC in database format
     */
    private string $start;

    /**
     * the end of the period, UTC in database format, exclusive
     */
    private string $end;

    /**
     * the module of the assets of a company code, the only parents with a company code and a location
     */
    public const ASSET_MODULE = 'CompanyCodeAssets';

    /**
     * which tasks the board shows: the module of their parents, and the company code and location of their assets, each empty for all
     * @var array{parentType: string, companyCodeId: string, locationId: string}
     */
    private array $filter;

    /**
     * the lanes asked for in addition to those of the tasks, each as module and id
     * @var array{module: string, id: string}[]
     */
    private array $extraLanes;

    /**
     * the time zone of the current user, the days of the board are its days
     */
    private DateTimeZone $userTimeZone;

    /**
     * @param string $start the start of the period, UTC in database format
     * @param string $end the end of the period, UTC in database format, exclusive
     * @param array{parentType?: string, companyCodeId?: string, locationId?: string} $filter which tasks to show, each empty or left out for all
     * @param array{module: string, id: string}[] $extraLanes lanes to show even without a task in the period
     */
    public function __construct(string $start, string $end, array $filter = [], array $extraLanes = [])
    {
        $this->start = $start;
        $this->end = $end;
        $this->filter = ['parentType' => $filter['parentType'] ?? '', 'companyCodeId' => $filter['companyCodeId'] ?? '', 'locationId' => $filter['locationId'] ?? ''];
        $this->extraLanes = $extraLanes;
        $this->userTimeZone = MaintenanceTask::getUserTimeZone();
    }

    /**
     * the board of the period: the backlog, the scheduled tasks with their conflicts, the lanes with the working time of their employees, the absences of the employees, and the company codes and locations of the open tasks to filter by
     * @return array{backlog: array, tasks: array, lanes: array, absences: array, filterOptions: array}
     * @throws Exception when a stored date cannot be read
     */
    public function getBoard(): array
    {
        $tasks = array_map(fn(MaintenanceTask $task) => $this->getTaskEntry($task), $this->readScheduledTasks());
        $backlog = array_map(fn(MaintenanceTask $task) => $this->getTaskEntry($task), $this->readBacklog());
        $lanes = $this->getLanes(array_merge($tasks, $backlog));
        $absences = $this->readAbsences(array_column(array_filter($lanes, fn(array $lane) => $lane['module'] === self::EMPLOYEE_MODULE), 'id'));
        $availability = array_column(array_filter($lanes, fn(array $lane) => $lane['availability'] !== null), 'availability', 'id');

        foreach ($tasks as &$task) {
            $task['conflicts'] = $this->getConflicts($task, $tasks, $absences, $availability);
        }

        return ['backlog' => $backlog, 'tasks' => $tasks, 'lanes' => $lanes, 'absences' => $absences, 'filterOptions' => $this->getFilterOptions()];
    }

    /**
     * schedules a task into a slot with a resource and its participating employees, and tells the conflicts the slot has in its week; conflicts do not block it
     * @param MaintenanceTask $task
     * @param array{start: string, end: ?string, resourceType: string, resourceId: string, participants: ?string[]} $slot UTC dates in database format
     * @return array the entry of the task with its conflicts
     * @throws UnprocessableContentException when the task cannot be scheduled in its status or the end is before the start
     * @throws ForbiddenException when the task is completed
     * @throws Exception when a date cannot be read or a notification cannot be saved
     */
    public function schedule(MaintenanceTask $task, array $slot): array
    {
        $task->resource_type = $slot['resourceType'];
        $task->resource_id = $slot['resourceId'];
        if (isset($slot['participants'])) $this->setParticipants($task, $slot['participants']);
        $task->schedule($slot['start'], $slot['end'] ?? null);

        $board = $this->getBoard();
        foreach ($board['tasks'] as $entry) {
            if ($entry['id'] === $task->id) return $entry;
        }
        return $this->getTaskEntry($task);
    }

    /**
     * the earliest free slots of the given employees for a task, searched from now up to the end of its due day, or over the next four weeks when it is due earlier
     * @param MaintenanceTask $task
     * @param string[] $employeeIds
     * @param int $limit the number of suggestions at most
     * @return array{employeeId: string, employeeName: string, start: string, end: string}[] UTC dates in database format
     * @throws Exception when a date cannot be read
     */
    public static function suggestFor(MaintenanceTask $task, array $employeeIds, int $limit): array
    {
        $timeZone = MaintenanceTask::getUserTimeZone();
        $start = (new DateTime('now', $timeZone))->setTime(0, 0);
        $end = (clone $start)->modify('+28 days');
        if (!empty($task->date_planned)) {
            $due = (new DateTime($task->date_planned, new DateTimeZone('UTC')))->setTimezone($timeZone)->setTime(0, 0)->modify('+1 day');
            if ($due > (clone $start)->modify('+1 day')) $end = $due;
        }

        $utc = new DateTimeZone('UTC');
        $planner = new self($start->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s'));
        return $planner->suggestSlots($task, $employeeIds, $limit);
    }

    /**
     * the earliest free slot of every given employee for a task within the period: inside the working time of its service calendar, not on an absence, not overlapping its other tasks and not in the past; ordered by start
     * @param MaintenanceTask $task
     * @param string[] $employeeIds
     * @param int $limit the number of suggestions at most
     * @return array{employeeId: string, employeeName: string, start: string, end: string}[] UTC dates in database format
     * @throws Exception when a date cannot be read
     */
    public function suggestSlots(MaintenanceTask $task, array $employeeIds, int $limit): array
    {
        # a task without a planned duration is planned for an hour
        $minutes = (int) round((float) $task->planned_duration * 60) ?: 60;
        $tasks = array_filter(array_map(fn(MaintenanceTask $other) => $this->getTaskEntry($other), $this->readScheduledTasks()), fn(array $entry) => $entry['id'] !== $task->id);
        $absences = $this->readAbsences($employeeIds);
        $now = new DateTime('now', new DateTimeZone('UTC'));

        $suggestions = [];
        foreach ($employeeIds as $employeeId) {
            $availability = $this->getAvailability($employeeId);
            if ($availability === null) continue;

            $busy = array_values(array_filter($tasks, fn(array $entry) => !empty($entry['date_scheduled_start']) && in_array($employeeId, $this->getEmployeeIds($entry))));
            $slot = $this->findFreeSlot($employeeId, $availability, $busy, $absences, $minutes, $now);
            if ($slot) $suggestions[] = ['employeeId' => $employeeId, 'employeeName' => $this->getRecordName(self::EMPLOYEE_MODULE, $employeeId)] + $slot;
        }

        usort($suggestions, fn(array $a, array $b) => $a['start'] <=> $b['start']);
        return array_slice($suggestions, 0, $limit);
    }

    /**
     * the first gap of an employee long enough for the task, day by day through its working time slots
     * @param string $employeeId
     * @param array $availability the working time of the employee by day
     * @param array $busy the task entries the employee works on
     * @param array $absences
     * @param int $minutes the length of the task
     * @param DateTime $now UTC, no slot starts before it
     * @return array{start: string, end: string}|null UTC dates in database format
     * @throws Exception when a date cannot be read
     */
    private function findFreeSlot(string $employeeId, array $availability, array $busy, array $absences, int $minutes, DateTime $now): ?array
    {
        foreach ($availability as $day => $dayAvailability) {
            if ($this->isAbsent($employeeId, $day, $absences)) continue;

            foreach ($dayAvailability['times'] as $time) {
                $start = new DateTime("{$day} {$time['start']}", $this->userTimeZone);
                $end = new DateTime("{$day} {$time['end']}", $this->userTimeZone);
                if ($start < $now) $start = $this->roundUpToQuarter((clone $now)->setTimezone($this->userTimeZone));

                foreach ($this->getBusyIntervals($busy) as [$busyStart, $busyEnd]) {
                    $candidateEnd = (clone $start)->modify("+{$minutes} minutes");
                    if ($busyStart < $candidateEnd && $busyEnd > $start) $start = max($start, $busyEnd);
                }
                $candidateEnd = (clone $start)->modify("+{$minutes} minutes");
                if ($candidateEnd <= $end) {
                    return ['start' => $this->toDb($start), 'end' => $this->toDb($candidateEnd)];
                }
            }
        }
        return null;
    }

    /**
     * the slots of the task entries as start and end, ordered by start
     * @param array $entries
     * @return DateTime[][]
     * @throws Exception when a date cannot be read
     */
    private function getBusyIntervals(array $entries): array
    {
        $intervals = array_map(fn(array $entry) => [$this->toUserTime($entry['date_scheduled_start']), $this->toUserTime($entry['date_scheduled_end'] ?: $entry['date_scheduled_start'])], $entries);
        usort($intervals, fn(array $a, array $b) => $a[0] <=> $b[0]);
        return $intervals;
    }

    /**
     * whether an employee is absent on a day
     * @param string $employeeId
     * @param string $day Y-m-d
     * @param array $absences
     * @return bool
     */
    private function isAbsent(string $employeeId, string $day, array $absences): bool
    {
        foreach ($absences as $absence) {
            if ($absence['employeeId'] === $employeeId && $day >= $absence['date_start'] && $day <= $absence['date_end']) return true;
        }
        return false;
    }

    /**
     * a time rounded up to the next quarter of an hour
     * @param DateTime $time
     * @return DateTime
     */
    private function roundUpToQuarter(DateTime $time): DateTime
    {
        $minutes = (int) $time->format('i');
        $rounded = (int) (ceil($minutes / 15) * 15);
        return $time->setTime((int) $time->format('H'), 0)->modify("+{$rounded} minutes");
    }

    /**
     * a date and time as UTC in database format
     * @param DateTime $time
     * @return string
     */
    private function toDb(DateTime $time): string
    {
        return (clone $time)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * the open tasks with a slot in the period, and the external tasks with a provider appointment in it
     * @return MaintenanceTask[]
     */
    private function readScheduledTasks(): array
    {
        $db = DBManagerFactory::getInstance();
        $start = $db->quote($this->start);
        $end = $db->quote($this->end);
        return $this->readTasks("status != 'cancelled' AND ((date_scheduled_start >= '{$start}' AND date_scheduled_start < '{$end}') "
            . "OR (date_scheduled_start IS NULL AND provider_appointment >= '{$start}' AND provider_appointment < '{$end}'))");
    }

    /**
     * the planned and deferred tasks without a slot and without a provider appointment, by due date
     * @return MaintenanceTask[]
     */
    private function readBacklog(): array
    {
        $statuses = implode("', '", MaintenanceTask::ACTION_STATUSES['schedule']);
        return $this->readTasks("status IN ('{$statuses}') AND date_scheduled_start IS NULL AND provider_appointment IS NULL");
    }

    /**
     * the tasks matching the condition and the filter of the board, by due date
     * @param string $condition
     * @return MaintenanceTask[]
     */
    private function readTasks(string $condition): array
    {
        $db = DBManagerFactory::getInstance();
        if (!empty($this->filter['parentType'])) $condition .= " AND parent_type = '{$db->quote($this->filter['parentType'])}'";
        $assetCondition = $this->getAssetCondition();
        if (!empty($assetCondition)) {
            $condition .= " AND parent_type = '" . self::ASSET_MODULE . "' AND parent_id IN (SELECT id FROM companycodeassets WHERE deleted = 0 AND {$assetCondition})";
        }

        $result = $db->query("SELECT id FROM maintenancetasks WHERE deleted = 0 AND {$condition} ORDER BY date_planned");
        $tasks = [];
        while ($row = $db->fetchByAssoc($result)) {
            /** @var MaintenanceTask $task */
            $task = BeanFactory::getBean('MaintenanceTasks', $row['id']);
            if ($task && $task->ACLAccess('view')) $tasks[] = $task;
        }
        return $tasks;
    }

    /**
     * the condition on the assets for the company code and location of the filter, empty when neither is set
     * @return string
     */
    private function getAssetCondition(): string
    {
        $db = DBManagerFactory::getInstance();
        $conditions = [];
        if (!empty($this->filter['companyCodeId'])) $conditions[] = "companycode_id = '{$db->quote($this->filter['companyCodeId'])}'";
        if (!empty($this->filter['locationId'])) $conditions[] = "companycodelocation_id = '{$db->quote($this->filter['locationId'])}'";
        return implode(' AND ', $conditions);
    }

    /**
     * the parent modules of the open tasks, and the company codes and the locations of the assets with open tasks, each by name; a location carries the company code of its assets
     * @return array{parentTypes: string[], companyCodes: array{id: string, name: string}[], locations: array{id: string, name: string, companyCodeId: ?string}[]}
     */
    private function getFilterOptions(): array
    {
        $db = DBManagerFactory::getInstance();
        $closed = implode("', '", MaintenanceTask::CLOSED_STATUSES);
        $parentTypes = [];
        $result = $db->query("SELECT DISTINCT parent_type FROM maintenancetasks WHERE deleted = 0 AND parent_type IS NOT NULL AND status NOT IN ('{$closed}')");
        while ($row = $db->fetchByAssoc($result)) $parentTypes[] = $row['parent_type'];

        $result = $db->query("SELECT DISTINCT companycode_id, companycodelocation_id FROM companycodeassets WHERE deleted = 0 AND id IN "
            . "(SELECT parent_id FROM maintenancetasks WHERE deleted = 0 AND parent_type = '" . self::ASSET_MODULE . "' AND status NOT IN ('{$closed}'))");

        $companyCodes = [];
        $locations = [];
        while ($row = $db->fetchByAssoc($result)) {
            if (!empty($row['companycode_id']) && !isset($companyCodes[$row['companycode_id']])) {
                $companyCodes[$row['companycode_id']] = ['id' => $row['companycode_id'], 'name' => $this->getRecordName('CompanyCodes', $row['companycode_id'])];
            }
            if (!empty($row['companycodelocation_id']) && !isset($locations[$row['companycodelocation_id']])) {
                $locations[$row['companycodelocation_id']] = ['id' => $row['companycodelocation_id'], 'name' => $this->getRecordName('CompanyCodeLocations', $row['companycodelocation_id']), 'companyCodeId' => $row['companycode_id']];
            }
        }
        $byName = fn(array $a, array $b) => strcasecmp($a['name'] ?? '', $b['name'] ?? '');
        usort($companyCodes, $byName);
        usort($locations, $byName);
        sort($parentTypes);
        return ['parentTypes' => $parentTypes, 'companyCodes' => $companyCodes, 'locations' => $locations];
    }

    /**
     * a task as the board shows it, its participating employees with their names
     * @param MaintenanceTask $task
     * @return array
     */
    private function getTaskEntry(MaintenanceTask $task): array
    {
        $participants = [];
        if ($task->load_relationship('participants_employees')) {
            foreach ($task->get_linked_beans('participants_employees') as $employee) {
                $participants[] = ['id' => $employee->id, 'name' => $employee->get_summary_text()];
            }
        }

        return [
            'id' => $task->id,
            'name' => $task->name,
            'task_number' => $task->task_number,
            'status' => $task->status,
            'priority' => $task->priority,
            'execution_type' => $task->execution_type,
            'maintenance_type' => $task->maintenance_type,
            'parent_type' => $task->parent_type,
            'parent_id' => $task->parent_id,
            'parent_name' => $this->getRecordName($task->parent_type, $task->parent_id),
            'date_planned' => $task->date_planned,
            'date_scheduled_start' => $task->date_scheduled_start,
            'date_scheduled_end' => $task->date_scheduled_end,
            'provider_appointment' => $task->provider_appointment,
            'external_reference' => $task->external_reference,
            'planned_duration' => (float) $task->planned_duration,
            'resource_type' => $task->resource_type,
            'resource_id' => $task->resource_id,
            'resource_name' => $this->getRecordName($task->resource_type, $task->resource_id),
            'participants' => $participants,
            'conflicts' => [],
        ];
    }

    /**
     * the lanes of the board: every resource and participating employee of the tasks and the extra lanes, employees first, each by name; an employee lane carries its availability
     * @param array $entries the task entries
     * @return array the lanes with module, id, name and availability (null for a provider or an employee without a service calendar)
     * @throws Exception when a date of the period cannot be read
     */
    private function getLanes(array $entries): array
    {
        $lanes = [];
        foreach ($entries as $entry) {
            if (!empty($entry['resource_type']) && !empty($entry['resource_id'])) {
                $lanes["{$entry['resource_type']}:{$entry['resource_id']}"] = ['module' => $entry['resource_type'], 'id' => $entry['resource_id'], 'name' => $entry['resource_name']];
            }
            foreach ($entry['participants'] as $participant) {
                $lanes[self::EMPLOYEE_MODULE . ":{$participant['id']}"] = ['module' => self::EMPLOYEE_MODULE, 'id' => $participant['id'], 'name' => $participant['name']];
            }
        }
        foreach ($this->extraLanes as $lane) {
            $key = "{$lane['module']}:{$lane['id']}";
            if (!isset($lanes[$key])) $lanes[$key] = ['module' => $lane['module'], 'id' => $lane['id'], 'name' => $this->getRecordName($lane['module'], $lane['id'])];
        }

        $lanes = array_values(array_filter($lanes, fn(array $lane) => !empty($lane['name'])));
        foreach ($lanes as &$lane) {
            $lane['availability'] = $lane['module'] === self::EMPLOYEE_MODULE ? $this->getAvailability($lane['id']) : null;
        }
        usort($lanes, fn(array $a, array $b) => [$a['module'] !== self::EMPLOYEE_MODULE, $a['name']] <=> [$b['module'] !== self::EMPLOYEE_MODULE, $b['name']]);
        return $lanes;
    }

    /**
     * the working time the service calendar of an employee (its own, else the one of its company code) states for every day of the period, null when the employee has none
     * @param string $employeeId
     * @return array<string, array{hours: float, times: array{start: string, end: string}[], reason: ?string}>|null keyed by day, reason holiday or non-working on a day without working time
     * @throws Exception when a date of the period cannot be read
     */
    private function getAvailability(string $employeeId): ?array
    {
        /** @var Employee|false $employee */
        $employee = BeanFactory::getBean(self::EMPLOYEE_MODULE, $employeeId);
        $calendar = $employee ? $employee->getServiceCalendar() : null;
        if (!$calendar || empty($calendar->id)) return null;

        $availability = [];
        foreach ($this->getDays() as $day) {
            $times = $calendar->isHoliday($day) ? [] : $calendar->getWorkingTimes($day);
            $hours = empty($times) ? 0 : round($calendar->getWorkingSeconds($day) / 3600, 2);
            $reason = $calendar->isHoliday($day) ? 'holiday' : ($hours > 0 ? null : 'non-working');
            $availability[$day->format('Y-m-d')] = ['hours' => $hours, 'times' => $times, 'reason' => $reason];
        }
        return $availability;
    }

    /**
     * the days of the period in the time zone of the current user
     * @return DateTime[]
     * @throws Exception when a date of the period cannot be read
     */
    private function getDays(): array
    {
        $day = (new DateTime($this->start, new DateTimeZone('UTC')))->setTimezone($this->userTimeZone);
        $end = (new DateTime($this->end, new DateTimeZone('UTC')))->setTimezone($this->userTimeZone);
        $days = [];
        while ($day < $end) {
            $days[] = clone $day;
            $day->add(new DateInterval('P1D'));
        }
        return $days;
    }

    /**
     * the absences of the employees overlapping the period, except rejected and revoked ones
     * @param string[] $employeeIds
     * @return array the absences with id, employee id, type, start and end
     */
    private function readAbsences(array $employeeIds): array
    {
        if (empty($employeeIds)) return [];

        $db = DBManagerFactory::getInstance();
        $employees = implode("', '", array_map(fn(string $id) => $db->quote($id), $employeeIds));
        $statuses = implode("', '", self::IGNORED_ABSENCE_STATUSES);
        $result = $db->query("SELECT id, employee_id, type, date_start, date_end FROM employeeabsences WHERE deleted = 0 AND employee_id IN ('{$employees}') "
            . "AND (status IS NULL OR status NOT IN ('{$statuses}')) AND date_start < '{$db->quote(substr($this->end, 0, 10))}' AND date_end >= '{$db->quote(substr($this->start, 0, 10))}'");

        $absences = [];
        while ($row = $db->fetchByAssoc($result)) {
            $absences[] = ['id' => $row['id'], 'employeeId' => $row['employee_id'], 'type' => $row['type'], 'date_start' => $row['date_start'], 'date_end' => $row['date_end']];
        }
        return $absences;
    }

    /**
     * the conflicts of a scheduled task: other tasks overlapping its slot that share an employee, absences of its employees on its day, and a slot outside the working time of one of its employees
     * @param array $task the task entry
     * @param array $tasks all scheduled task entries
     * @param array $absences
     * @param array $availability the availability of the employees with a service calendar, keyed by employee id
     * @return array the conflicts with type (task, absence or workingtime), id and the name, absence type or employee name
     * @throws Exception when the slot cannot be read
     */
    private function getConflicts(array $task, array $tasks, array $absences, array $availability): array
    {
        if (empty($task['date_scheduled_start'])) return [];

        $employees = $this->getEmployeeIds($task);
        $conflicts = [];
        foreach ($tasks as $other) {
            if ($other['id'] === $task['id'] || empty($other['date_scheduled_start'])) continue;
            if (empty(array_intersect($employees, $this->getEmployeeIds($other))) || !$this->overlaps($task, $other)) continue;
            $conflicts[] = ['type' => 'task', 'id' => $other['id'], 'name' => $other['name']];
        }

        $start = $this->toUserTime($task['date_scheduled_start']);
        $end = $this->toUserTime($task['date_scheduled_end'] ?: $task['date_scheduled_start']);
        $day = $start->format('Y-m-d');
        $absentEmployees = [];
        foreach ($absences as $absence) {
            if (!in_array($absence['employeeId'], $employees) || $day < $absence['date_start'] || $day > $absence['date_end']) continue;
            $conflicts[] = ['type' => 'absence', 'id' => $absence['id'], 'name' => $absence['type']];
            $absentEmployees[] = $absence['employeeId'];
        }

        foreach (array_diff($employees, $absentEmployees) as $employeeId) {
            $times = $availability[$employeeId][$day]['times'] ?? null;
            if ($times === null || $this->isWithin($start, $end, $times)) continue;
            $conflicts[] = ['type' => 'workingtime', 'id' => $employeeId, 'name' => $this->getRecordName(self::EMPLOYEE_MODULE, $employeeId)];
        }
        return $conflicts;
    }

    /**
     * whether a slot lies within one of the working time slots of its day
     * @param DateTime $start in the time zone of the user
     * @param DateTime $end in the time zone of the user
     * @param array{start: string, end: string}[] $times H:i
     * @return bool
     */
    private function isWithin(DateTime $start, DateTime $end, array $times): bool
    {
        $from = $start->format('H:i');
        $to = $end->format('Y-m-d') > $start->format('Y-m-d') ? '24:00' : $end->format('H:i');
        foreach ($times as $time) {
            if ($from >= $time['start'] && $to <= $time['end']) return true;
        }
        return false;
    }

    /**
     * a database date and time in the time zone of the user
     * @param string $dateTime UTC
     * @return DateTime
     * @throws Exception when the date cannot be read
     */
    private function toUserTime(string $dateTime): DateTime
    {
        return (new DateTime($dateTime, new DateTimeZone('UTC')))->setTimezone($this->userTimeZone);
    }

    /**
     * the employees working on a task: its resource when that is an employee, and its participants
     * @param array $task the task entry
     * @return string[]
     */
    private function getEmployeeIds(array $task): array
    {
        $ids = array_column($task['participants'], 'id');
        if ($task['resource_type'] === self::EMPLOYEE_MODULE && !empty($task['resource_id'])) $ids[] = $task['resource_id'];
        return $ids;
    }

    /**
     * whether the slots of two scheduled tasks overlap
     * @param array $task
     * @param array $other
     * @return bool
     */
    private function overlaps(array $task, array $other): bool
    {
        $end = $task['date_scheduled_end'] ?: $task['date_scheduled_start'];
        $otherEnd = $other['date_scheduled_end'] ?: $other['date_scheduled_start'];
        return $task['date_scheduled_start'] < $otherEnd && $other['date_scheduled_start'] < $end;
    }

    /**
     * replaces the participating employees of a task
     * @param MaintenanceTask $task
     * @param string[] $employeeIds
     */
    private function setParticipants(MaintenanceTask $task, array $employeeIds): void
    {
        if (!$task->load_relationship('participants_employees')) return;

        $current = array_map(fn($employee) => $employee->id, $task->get_linked_beans('participants_employees'));
        foreach (array_diff($current, $employeeIds) as $id) {
            $task->participants_employees->delete($task->id, $id);
        }
        foreach (array_diff($employeeIds, $current) as $id) {
            $task->participants_employees->add($id);
        }
    }

    /**
     * the name of a record, null when there is none
     * @param string|null $module
     * @param string|null $id
     * @return string|null
     */
    private function getRecordName(?string $module, ?string $id): ?string
    {
        if (empty($module) || empty($id)) return null;
        $record = BeanFactory::getBean($module, $id);
        return $record ? $record->get_summary_text() : null;
    }
}
