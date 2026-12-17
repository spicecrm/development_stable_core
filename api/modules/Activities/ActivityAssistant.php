<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Activities;

use DateTime;
use DateTimeZone;
use Exception;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSActivityBuilder;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSActivityQuery;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSUtils;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SysModuleFilters\SysModuleFilters;
use SpiceCRM\modules\ServiceCalendars\ServiceCalendar;
use SpiceCRM\modules\Users\User;

/**
 * the Activity Assistant of the current user: the open activities the user works on as owner or participant, grouped by due
 * date with aggregations for the filter panel, and the weekly load of booked against available hours
 */
class ActivityAssistant
{
    /**
     * the view of the activity configuration the assistant shows
     */
    const VIEW = 'assistant';

    /**
     * the due buckets of the list in their order
     */
    const DUE_BUCKETS = ['overdue', 'today', 'tomorrow', 'later', 'none'];

    /**
     * the maximum number of items the list returns
     */
    const MAX_ITEMS = 500;

    /**
     * the maximum number of records the weekly load sums up
     */
    const MAX_BOOKINGS = 1000;

    /**
     * the number of seconds of a day
     */
    const DAY_SECONDS = 86400;

    /**
     * the current user
     */
    private User $user;

    /**
     * the time zone of the current user, the days and due buckets are calculated in
     */
    private DateTimeZone $timeZone;

    /**
     * the names of the users loaded in this request, by user id
     * @var array<string, string>
     */
    private array $userNames = [];

    /**
     * initializes the assistant for the current user
     */
    public function __construct()
    {
        $this->user = AuthenticationController::getInstance()->getCurrentUser();
        $this->timeZone = new DateTimeZone($this->user->getPreference('timezone') ?: 'UTC');
    }

    /**
     * the assistant items of the current user matching the selection, sorted by end date with items without one last, and the aggregations of the aggregates panel, each counted with the selection of the other aggregates
     * @param array{modules?: string[], due?: string[], parents?: string[], roles?: string[]} $selection parents as module of the parent record or none
     * @return array{total: int, items: array[], aggregations: array<string, array{buckets: array[]}>}
     * @throws Exception when elastic cannot be reached
     */
    public function getItems(array $selection): array
    {
        $boundaries = $this->getDueBoundaries();
        $body = [
            'size' => self::MAX_ITEMS,
            'sort' => [[SpiceFTSActivityBuilder::INDEX_OBJECT . '.date_end' => ['order' => 'asc', 'missing' => '_last', 'unmapped_type' => 'date']]],
            'aggs' => $this->getAggregations($boundaries, $selection),
        ];

        $postFilters = $this->getSelectionFilters($selection, $boundaries);
        if (!empty($postFilters)) $body['post_filter'] = ['bool' => ['must' => $postFilters]];

        $modules = SpiceFTSActivityQuery::getModules(self::VIEW);
        $filters = [SpiceFTSActivityQuery::getViewFilter(self::VIEW), SpiceFTSActivityQuery::getEmployeeFilter($this->user->id)];
        $results = SpiceFTSActivityQuery::search($modules, $filters, $body);

        return [
            'total' => (int) ($results['hits']['total']['value'] ?? 0),
            'items' => $this->mapHits($results['hits']['hits'] ?? [], $boundaries),
            'aggregations' => $this->mapAggregations($results['aggregations'] ?? [], $modules),
        ];
    }

    /**
     * the weekly load of the current user from Monday to Friday of the week of the given date: per day the hours booked by activities with a start and an end, the hours of the service calendar and the absence
     * @param string $date a date of the week as Y-m-d, today when empty
     * @return array{week: int, days: array[], booked: int, capacity: int, scheduled: int, absent: int}
     * @throws Exception when the date is not valid or elastic cannot be reached
     */
    public function getWeeklyLoad(string $date = ''): array
    {
        $monday = new DateTime($date ?: 'now', $this->timeZone);
        $monday->setTime(0, 0)->modify('-' . ($monday->format('N') - 1) . ' days');
        $saturday = (clone $monday)->modify('+5 days');

        $employee = $this->getEmployee();
        $calendar = $this->getServiceCalendar($employee);
        $absences = $this->getAbsences($employee, $monday, $saturday);
        $bookings = $this->getBookings($monday, $saturday);

        $days = [];
        for ($day = clone $monday; $day < $saturday; $day->modify('+1 day')) {
            $days[] = $this->buildDay($day, $calendar, $absences, $bookings);
        }

        $week = ['week' => (int) $monday->format('W'), 'days' => $days];
        foreach (['booked', 'capacity', 'scheduled', 'absent'] as $total) {
            $week[$total] = array_sum(array_column($days, $total));
        }

        return $week;
    }

    /**
     * the start of today, tomorrow and the day after tomorrow in the user's time zone, as UTC ISO dates
     * @return array{today: string, tomorrow: string, later: string}
     * @throws Exception when the time zone is not valid
     */
    private function getDueBoundaries(): array
    {
        $today = (new DateTime('now', $this->timeZone))->setTime(0, 0);

        return [
            'today' => $this->toUtcIso($today),
            'tomorrow' => $this->toUtcIso((clone $today)->modify('+1 day')),
            'later' => $this->toUtcIso((clone $today)->modify('+2 days')),
        ];
    }

    /**
     * the elastic filter of a due bucket
     * @param string $bucket overdue, today, tomorrow, later or none
     * @param array{today: string, tomorrow: string, later: string} $boundaries
     * @return array
     */
    private function getDueFilter(string $bucket, array $boundaries): array
    {
        $field = SpiceFTSActivityBuilder::INDEX_OBJECT . '.date_end';

        return match ($bucket) {
            'overdue' => ['range' => [$field => ['lt' => $boundaries['today']]]],
            'today' => ['range' => [$field => ['gte' => $boundaries['today'], 'lt' => $boundaries['tomorrow']]]],
            'tomorrow' => ['range' => [$field => ['gte' => $boundaries['tomorrow'], 'lt' => $boundaries['later']]]],
            'later' => ['range' => [$field => ['gte' => $boundaries['later']]]],
            default => ['bool' => ['must_not' => [['exists' => ['field' => $field]]]]],
        };
    }

    /**
     * the filters of the selection in the filter panel; the values within one facet are combined with or, the facets with and
     * @param array{modules?: string[], due?: string[], parents?: string[], roles?: string[]} $selection
     * @param array{today: string, tomorrow: string, later: string} $boundaries
     * @return array
     */
    private function getSelectionFilters(array $selection, array $boundaries): array
    {
        $filters = [];

        if (!empty($selection['modules'])) {
            $filters[] = ['terms' => ['_index' => array_map(fn($module) => SpiceFTSUtils::getIndexNameForModule($module), $selection['modules'])]];
        }

        if (!empty($selection['due'])) {
            $filters[] = ['bool' => ['should' => array_map(fn($bucket) => $this->getDueFilter($bucket, $boundaries), $selection['due']), 'minimum_should_match' => 1]];
        }

        if (!empty($selection['parents'])) {
            $parentFilters = [];
            foreach ($selection['parents'] as $parentModule) {
                $parentFilters[] = $parentModule == 'none' ? SpiceFTSActivityQuery::getNoParentFilter() : SpiceFTSActivityQuery::getParentModuleFilter($parentModule);
            }
            $filters[] = ['bool' => ['should' => $parentFilters, 'minimum_should_match' => 1]];
        }

        if (!empty($selection['roles'])) {
            $filters[] = SpiceFTSActivityQuery::getEmployeeFilter($this->user->id, $selection['roles']);
        }

        return $filters;
    }

    /**
     * the aggregations of the aggregates panel by module, due bucket, module of the parent records and role of the user, each filtered by the selection of the other aggregates
     * @param array{today: string, tomorrow: string, later: string} $boundaries
     * @param array{modules?: string[], due?: string[], parents?: string[], roles?: string[]} $selection
     * @return array
     */
    private function getAggregations(array $boundaries, array $selection): array
    {
        $activity = SpiceFTSActivityBuilder::INDEX_OBJECT;
        $dueFilters = [];
        foreach (self::DUE_BUCKETS as $bucket) {
            $dueFilters[$bucket] = $this->getDueFilter($bucket, $boundaries);
        }

        $facets = [
            'roles' => ['role' => [
                'nested' => ['path' => "$activity.employees"],
                'aggs' => ['mine' => [
                    'filter' => ['term' => ["$activity.employees.user_id" => $this->user->id]],
                    'aggs' => ['role' => [
                        'terms' => ['field' => "$activity.employees.role"],
                        'aggs' => ['records' => ['reverse_nested' => (object) []]]
                    ]]
                ]]
            ]],
            'modules' => ['module' => ['terms' => ['field' => '_index', 'size' => 100]]],
            'due' => ['due' => ['filters' => ['filters' => $dueFilters]]],
            'parents' => [
                'parent' => [
                    'nested' => ['path' => "$activity.parents"],
                    'aggs' => ['module' => [
                        'terms' => ['field' => "$activity.parents.module", 'size' => 100],
                        'aggs' => ['records' => ['reverse_nested' => (object) []]]
                    ]]
                ],
                'noparent' => ['filter' => SpiceFTSActivityQuery::getNoParentFilter()],
            ],
        ];

        $aggregations = [];
        foreach ($facets as $facet => $aggs) {
            $otherFilters = $this->getSelectionFilters(array_diff_key($selection, [$facet => true]), $boundaries);
            $aggregations[$facet] = [
                'filter' => empty($otherFilters) ? ['match_all' => (object) []] : ['bool' => ['must' => $otherFilters]],
                'aggs' => $aggs
            ];
        }

        return $aggregations;
    }

    /**
     * maps the aggregations of elastic to the buckets of the aggregates panel, values without items left out
     * @param array $aggregations
     * @param string[] $modules
     * @return array<string, array{buckets: array[]}>
     */
    private function mapAggregations(array $aggregations, array $modules): array
    {
        $moduleByIndex = [];
        foreach ($modules as $module) {
            $moduleByIndex[SpiceFTSUtils::getIndexNameForModule($module)] = $module;
        }

        $counts = ['roles' => [], 'modules' => [], 'due' => [], 'parents' => []];

        foreach ($aggregations['roles']['role']['mine']['role']['buckets'] ?? [] as $bucket) {
            $counts['roles'][$bucket['key']] = $bucket['records']['doc_count'];
        }

        foreach ($aggregations['modules']['module']['buckets'] ?? [] as $bucket) {
            if (isset($moduleByIndex[$bucket['key']])) $counts['modules'][$moduleByIndex[$bucket['key']]] = $bucket['doc_count'];
        }

        foreach (self::DUE_BUCKETS as $dueBucket) {
            $counts['due'][$dueBucket] = (int) ($aggregations['due']['due']['buckets'][$dueBucket]['doc_count'] ?? 0);
        }

        foreach ($aggregations['parents']['parent']['module']['buckets'] ?? [] as $bucket) {
            $counts['parents'][$bucket['key']] = $bucket['records']['doc_count'];
        }
        $counts['parents']['none'] = (int) ($aggregations['parents']['noparent']['doc_count'] ?? 0);

        $mapped = [];
        foreach ($counts as $facet => $facetCounts) {
            # the due buckets keep their order, the other values are sorted by their count
            if ($facet != 'due') arsort($facetCounts);
            $mapped[$facet] = ['buckets' => $this->buildBuckets($facetCounts)];
        }

        return $mapped;
    }

    /**
     * the buckets of an aggregate as the aggregates panel reads them: the key, the count and the key encoded as the value the panel sends back when it is selected
     * @param array<string, int> $counts the count per key
     * @return array{key: string, doc_count: int, displayName: string, aggdata: string}[]
     */
    private function buildBuckets(array $counts): array
    {
        $buckets = [];
        foreach ($counts as $key => $count) {
            if ($count == 0) continue;
            $buckets[] = ['key' => (string) $key, 'doc_count' => $count, 'displayName' => (string) $key, 'aggdata' => base64_encode(json_encode(['key' => (string) $key]))];
        }

        return $buckets;
    }

    /**
     * maps the hits to the items of the list with the record data, the due bucket, the role of the user, the participants and the modules of the parents
     * @param array $hits
     * @param array{today: string, tomorrow: string, later: string} $boundaries
     * @return array[]
     * @throws Exception when a record cannot be mapped
     */
    private function mapHits(array $hits, array $boundaries): array
    {
        $beanHandler = new SpiceBeanHandler();

        $items = [];
        foreach ($hits as $hit) {
            $module = SpiceFTSActivityQuery::getHitModule($hit);
            $bean = BeanFactory::getBean($module, $hit['_id']);
            if (!$bean) continue;

            $activity = $hit['_source'][SpiceFTSActivityBuilder::INDEX_OBJECT] ?? [];
            $role = $this->getUserRole($activity['employees'] ?? []);

            $items[] = [
                'id' => $bean->id,
                'module' => $module,
                'date_start' => $activity['date_start'] ?? null,
                'date_end' => $activity['date_end'] ?? null,
                'due' => $this->getDueBucket($activity['date_end'] ?? null, $boundaries),
                'role' => $role,
                'participants' => $this->getParticipants($activity['employees'] ?? []),
                'parentmodules' => array_values(array_unique(array_column($activity['parents'] ?? [], 'module'))),
                'data' => $beanHandler->mapBeanToArray($module, $bean, false),
            ];
        }

        return $items;
    }

    /**
     * the participants of an activity with the id and the name of their user, each user once
     * @param array{user_id: string, role: string}[] $employees
     * @return array{user_id: string, name: string}[]
     */
    private function getParticipants(array $employees): array
    {
        $participants = [];
        foreach ($employees as $employee) {
            if ($employee['role'] != 'participant' || isset($participants[$employee['user_id']])) continue;
            $participants[$employee['user_id']] = ['user_id' => $employee['user_id'], 'name' => $this->getUserName($employee['user_id'])];
        }

        return array_values($participants);
    }

    /**
     * the name of a user, loaded once per request
     * @param string $userId
     * @return string empty when the user does not exist
     */
    private function getUserName(string $userId): string
    {
        if (!array_key_exists($userId, $this->userNames)) {
            /** @var User|null $user */
            $user = BeanFactory::getBean('Users', $userId);
            $this->userNames[$userId] = $user ? (string) ($user->full_name ?: $user->get_summary_text()) : '';
        }

        return $this->userNames[$userId];
    }

    /**
     * the due bucket of an end date
     * @param string|null $dateEnd UTC ISO date
     * @param array{today: string, tomorrow: string, later: string} $boundaries
     * @return string
     */
    private function getDueBucket(?string $dateEnd, array $boundaries): string
    {
        if (empty($dateEnd)) return 'none';

        $timestamp = strtotime($dateEnd);
        if ($timestamp < strtotime($boundaries['today'])) return 'overdue';
        if ($timestamp < strtotime($boundaries['tomorrow'])) return 'today';
        if ($timestamp < strtotime($boundaries['later'])) return 'tomorrow';

        return 'later';
    }

    /**
     * the role of the current user in the employees of an activity, owner when the user is both owner and participant
     * @param array{user_id: string, role: string}[] $employees
     * @return string
     */
    private function getUserRole(array $employees): string
    {
        $roles = array_column(array_filter($employees, fn($employee) => $employee['user_id'] == $this->user->id), 'role');

        return in_array('owner', $roles) || empty($roles) ? 'owner' : 'participant';
    }

    /**
     * the employee record of the current user, null when the user has none
     * @return SpiceBean|null
     */
    private function getEmployee(): ?SpiceBean
    {
        if (empty($this->user->parent_type) || empty($this->user->parent_id)) return null;

        return BeanFactory::getBean($this->user->parent_type, $this->user->parent_id) ?: null;
    }

    /**
     * the service calendar of the employee, otherwise the one of the company code; null when there is none
     * @param SpiceBean|null $employee
     * @return ServiceCalendar|null
     */
    private function getServiceCalendar(?SpiceBean $employee): ?ServiceCalendar
    {
        if (!$employee) return null;

        $calendarId = (string) $employee->servicecalendar_id;
        if (empty($calendarId)) {
            $companyCode = $this->getRelatedBean($employee, 'companycode_id');
            $calendarId = $companyCode ? (string) $companyCode->servicecalendar_id : '';
        }
        if (empty($calendarId)) return null;

        /** @var ServiceCalendar $calendar */
        $calendar = $this->getRelatedBean($employee, 'servicecalendar_id', $calendarId);

        return $calendar instanceof ServiceCalendar ? $calendar : null;
    }

    /**
     * the record an id field of the bean points to, the module taken from the relate field of the id field
     * @param SpiceBean $bean
     * @param string $idField
     * @param string|null $id the id to load instead of the value of the field
     * @return SpiceBean|null
     */
    private function getRelatedBean(SpiceBean $bean, string $idField, ?string $id = null): ?SpiceBean
    {
        $id ??= (string) $bean->$idField;
        if (empty($id)) return null;

        foreach ($bean->field_defs as $fieldDef) {
            if (($fieldDef['id_name'] ?? '') == $idField && !empty($fieldDef['module'])) {
                return BeanFactory::getBean($fieldDef['module'], $id) ?: null;
            }
        }

        return null;
    }

    /**
     * the absences of the employee overlapping the period that reduce the capacity, as the configured module filter selects them
     * @param SpiceBean|null $employee
     * @param DateTime $from the first day
     * @param DateTime $to the day after the last day
     * @return array{date_start: string, date_end: string, type: string}[]
     */
    private function getAbsences(?SpiceBean $employee, DateTime $from, DateTime $to): array
    {
        if (!$employee) return [];

        $seed = BeanFactory::getBean('EmployeeAbsences');
        $db = $seed->db;
        $table = $seed->_tablename;

        $where = "$table.employee_id = {$db->quoted($employee->id)} AND $table.date_start < {$db->quoted($to->format('Y-m-d'))} AND $table.date_end >= {$db->quoted($from->format('Y-m-d'))}";

        $filterId = SpiceConfig::getInstance()->config['activities']['capacityabsencefilter'] ?? '';
        if (!empty($filterId)) {
            $filterWhere = (new SysModuleFilters())->generateWhereClauseForFilterId($filterId, $table);
            if (!empty($filterWhere)) $where .= " AND ($filterWhere)";
        }

        $absences = [];
        foreach ($seed->get_full_list('', $where) ?: [] as $absence) {
            $absences[] = ['date_start' => $absence->date_start, 'date_end' => $absence->date_end, 'type' => (string) $absence->type];
        }

        return $absences;
    }

    /**
     * the activities of the current user with a start and an end overlapping the period, in any view and role
     * @param DateTime $from
     * @param DateTime $to
     * @return array{start: int, end: int}[] timestamps
     * @throws Exception when elastic cannot be reached
     */
    private function getBookings(DateTime $from, DateTime $to): array
    {
        $activity = SpiceFTSActivityBuilder::INDEX_OBJECT;
        $filters = [
            SpiceFTSActivityQuery::getEmployeeFilter($this->user->id),
            ['range' => ["$activity.date_start" => ['lt' => $this->toUtcIso($to)]]],
            ['range' => ["$activity.date_end" => ['gt' => $this->toUtcIso($from)]]],
        ];
        $results = SpiceFTSActivityQuery::search(SpiceFTSActivityQuery::getModules(), $filters, ['size' => self::MAX_BOOKINGS, '_source' => ["$activity.date_start", "$activity.date_end"]]);

        $bookings = [];
        foreach ($results['hits']['hits'] ?? [] as $hit) {
            $start = strtotime($hit['_source'][$activity]['date_start']);
            $end = strtotime($hit['_source'][$activity]['date_end']);

            # records spanning more than a day (e.g. a task running for a week) are no appointments and do not book hours
            if ($end > $start && $end - $start <= self::DAY_SECONDS) $bookings[] = ['start' => $start, 'end' => $end];
        }

        return $bookings;
    }

    /**
     * the load of one day: the seconds booked and their appointments, the seconds of the service calendar and, on a day of absence, the absence type with no capacity
     * @param DateTime $day midnight in the user's time zone
     * @param ServiceCalendar|null $calendar
     * @param array{date_start: string, date_end: string, type: string}[] $absences
     * @param array{start: int, end: int}[] $bookings
     * @return array{date: string, booked: int, appointments: int, scheduled: int, absent: int, capacity: int, absence: string|null}
     * @throws Exception when the calendar times cannot be read
     */
    private function buildDay(DateTime $day, ?ServiceCalendar $calendar, array $absences, array $bookings): array
    {
        $dayStart = $day->getTimestamp();
        $dayEnd = (clone $day)->modify('+1 day')->getTimestamp();

        $booked = 0;
        $appointments = 0;
        foreach ($bookings as $booking) {
            $overlap = min($booking['end'], $dayEnd) - max($booking['start'], $dayStart);
            if ($overlap <= 0) continue;
            $booked += $overlap;
            $appointments++;
        }

        $date = $day->format('Y-m-d');
        $scheduled = $this->getScheduledSeconds($day, $calendar);
        $absence = null;
        foreach ($absences as $candidate) {
            if ($candidate['date_start'] <= $date && $candidate['date_end'] >= $date) $absence = $candidate['type'];
        }

        return [
            'date' => $date,
            'booked' => $booked,
            'appointments' => $appointments,
            'scheduled' => $scheduled,
            'absent' => $absence !== null ? $scheduled : 0,
            'capacity' => $absence !== null ? 0 : $scheduled,
            'absence' => $absence,
        ];
    }

    /**
     * the working seconds of the service calendar on the day, none on a holiday or without calendar
     * @param DateTime $day
     * @param ServiceCalendar|null $calendar
     * @return int
     * @throws Exception when the calendar times cannot be read
     */
    private function getScheduledSeconds(DateTime $day, ?ServiceCalendar $calendar): int
    {
        if (!$calendar || $calendar->isHoliday($day)) return 0;

        $seconds = 0;
        foreach ($calendar->getWorkingTimes($day) as $slot) {
            $start = $this->timeToSeconds($slot['start']);
            $end = $slot['end'] == '00:00' ? self::DAY_SECONDS : $this->timeToSeconds($slot['end']);
            $seconds += max(0, $end - $start);
        }

        return $seconds;
    }

    /**
     * the seconds since midnight of a time H:i
     * @param string $time
     * @return int
     */
    private function timeToSeconds(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 3600 + $minutes * 60;
    }

    /**
     * a date as UTC ISO string
     * @param DateTime $date
     * @return string
     */
    private function toUtcIso(DateTime $date): string
    {
        return (clone $date)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
