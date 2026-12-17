<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceCounters;

use Exception;
use InvalidArgumentException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\MaintenanceCounterReadings\MaintenanceCounterReading;
use SpiceCRM\modules\MaintenancePlans\MaintenancePlanAssignment;
use SpiceCRM\modules\MaintenancePlans\MaintenanceTaskGenerator;

/**
 * a counter of an asset or a service equipment (operating hours, cycles, kilometres), its value kept from its readings
 */
class MaintenanceCounter extends SpiceBean
{
    /**
     * how many days of readings the average usage per day is calculated from, unless the config maintenance.usage_window_days says otherwise
     */
    private const DEFAULT_USAGE_WINDOW_DAYS = 90;

    public $current_value;
    public $date_last_reading;
    public $avg_usage_per_day;

    /**
     * stores a new reading of the counter, which updates the counter and the counter-based plans on it
     * @param array{reading_value: float|string, date_reading?: string|null, source?: string|null, is_reset?: bool|int|string|null} $readingData date_reading in database format, now when left out
     * @return MaintenanceCounterReading
     * @throws UnprocessableContentException when the value is lower than the previous reading and no counter reset, or higher than the following reading and that one is no counter reset
     * @throws InvalidArgumentException when the cron expression of a plan is invalid
     * @throws Exception when a schedule date cannot be read or a calendar timezone is invalid
     */
    public function addReading(array $readingData): MaintenanceCounterReading
    {
        /** @var MaintenanceCounterReading $reading */
        $reading = BeanFactory::newBean('MaintenanceCounterReadings');
        $reading->maintenancecounter_id = $this->id;
        $reading->reading_value = $readingData['reading_value'];
        $reading->date_reading = $readingData['date_reading'] ?? '' ?: TimeDate::getInstance()->nowDb();
        $reading->source = $readingData['source'] ?? '' ?: 'api';
        $reading->is_reset = !empty($readingData['is_reset']) ? 1 : 0;
        $reading->save();
        return $reading;
    }

    /**
     * takes the latest reading as current value, recalculates the average usage per day and the schedule of every plan assignment on the counter, saves all of them and creates the task of every assignment that became due
     * @param float $resetOffset how far a counter reset moved the counter: added to the last counter value of every plan assignment on the counter, so the usage counted before the reset is kept
     * @throws InvalidArgumentException when the cron expression of a plan is invalid
     * @throws Exception when a schedule date cannot be read or a calendar timezone is invalid
     */
    public function updateFromReadings(float $resetOffset = 0): void
    {
        $readings = $this->getReadings();
        $latest = end($readings) ?: null;

        $this->current_value = $latest ? $latest['reading_value'] : 0;
        $this->date_last_reading = $latest ? $latest['date_reading'] : '';
        $this->avg_usage_per_day = $this->calculateAverageUsage($readings);
        $this->save();

        $generator = new MaintenanceTaskGenerator();
        foreach (MaintenancePlanAssignment::forCounter((string) $this->id) as $assignment) {
            if ($resetOffset != 0 && $assignment->last_counter_value !== null && $assignment->last_counter_value !== '') {
                $assignment->last_counter_value = (float) $assignment->last_counter_value + $resetOffset;
            }
            $assignment->updateSchedule();
            $assignment->save();
            $generator->generateIfDue($assignment);
        }
    }

    /**
     * the value of the latest reading at or before a date, other than the given reading; null when there is none
     * @param string $dateReading in database format
     * @param string|null $exceptReadingId
     * @return float|null
     */
    public function getValueAt(string $dateReading, ?string $exceptReadingId = null): ?float
    {
        $row = $this->getAdjacentReading($dateReading, $exceptReadingId, '<=', 'DESC');
        return $row ? (float) $row['reading_value'] : null;
    }

    /**
     * the first reading after a date, other than the given reading; null when there is none
     * @param string $dateReading in database format
     * @param string|null $exceptReadingId
     * @return array{reading_value: float, is_reset: bool}|null
     */
    public function getNextReading(string $dateReading, ?string $exceptReadingId = null): ?array
    {
        $row = $this->getAdjacentReading($dateReading, $exceptReadingId, '>', 'ASC');
        return $row ? ['reading_value' => (float) $row['reading_value'], 'is_reset' => !empty($row['is_reset'])] : null;
    }

    /**
     * the reading next to a date in one direction, other than the given reading
     * @param string $dateReading in database format
     * @param string|null $exceptReadingId
     * @param string $operator <= for the reading at or before the date, > for the one after it
     * @param string $direction DESC with <=, ASC with >
     * @return array{reading_value: string, is_reset: string}|null
     */
    private function getAdjacentReading(string $dateReading, ?string $exceptReadingId, string $operator, string $direction): ?array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->limitQuery("SELECT reading_value, is_reset FROM maintenancecounterreadings WHERE deleted = 0 "
            . "AND maintenancecounter_id = '{$db->quote($this->id)}' AND id != '{$db->quote((string) $exceptReadingId)}' "
            . "AND date_reading $operator '{$db->quote($dateReading)}' ORDER BY date_reading $direction", 0, 1);
        return $db->fetchByAssoc($result) ?: null;
    }

    /**
     * the readings of the counter, oldest first
     * @return array<array{reading_value: float, date_reading: string, is_reset: bool}>
     */
    private function getReadings(): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT reading_value, date_reading, is_reset FROM maintenancecounterreadings WHERE deleted = 0 "
            . "AND maintenancecounter_id = '{$db->quote($this->id)}' ORDER BY date_reading");
        $readings = [];
        while ($row = $db->fetchByAssoc($result)) {
            $readings[] = ['reading_value' => (float) $row['reading_value'], 'date_reading' => $row['date_reading'], 'is_reset' => !empty($row['is_reset'])];
        }
        return $readings;
    }

    /**
     * the usage per day between the first and the last reading of the usage window before the latest reading, counted from the last counter reset; at least the last two readings are used, 0 when there are fewer
     * @param array<array{reading_value: float, date_reading: string, is_reset: bool}> $readings oldest first
     * @return float
     */
    private function calculateAverageUsage(array $readings): float
    {
        $lastReset = 0;
        foreach ($readings as $index => $reading) {
            if ($reading['is_reset']) $lastReset = $index;
        }
        $readings = array_slice($readings, $lastReset);
        if (count($readings) < 2) return 0;

        $latest = end($readings);
        $windowDays = (int) (SpiceConfig::getInstance()->config['maintenance']['usage_window_days'] ?? self::DEFAULT_USAGE_WINDOW_DAYS);
        $windowStart = strtotime($latest['date_reading']) - $windowDays * 86400;
        $windowReadings = array_values(array_filter($readings, fn(array $reading) => strtotime($reading['date_reading']) >= $windowStart));
        $first = count($windowReadings) >= 2 ? $windowReadings[0] : $readings[count($readings) - 2];

        $days = (strtotime($latest['date_reading']) - strtotime($first['date_reading'])) / 86400;
        return $days > 0 ? round(($latest['reading_value'] - $first['reading_value']) / $days, 4) : 0;
    }
}
