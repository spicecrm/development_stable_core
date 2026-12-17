<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceCounterReadings;

use Exception;
use InvalidArgumentException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\modules\MaintenanceCounters\MaintenanceCounter;

/**
 * a reading of a maintenance counter, entered manually, recorded in a task step or sent through the API
 */
class MaintenanceCounterReading extends SpiceBean
{
    public $maintenancecounter_id;
    public $reading_value;
    public $date_reading;
    public $is_reset;

    /**
     * saves the reading and updates its counter and the plans on it; a new counter reset moves the last counter value of the plans by the same amount, so the usage counted before the reset is kept
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the reading
     * @throws UnprocessableContentException when the value is lower than the previous reading and the reading is no counter reset, or higher than the following reading and that one is no counter reset
     * @throws InvalidArgumentException when the cron expression of a plan is invalid
     * @throws Exception when a schedule date cannot be read or a calendar timezone is invalid
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        $counter = $this->getCounter();
        $previousValue = $counter?->getValueAt((string) $this->date_reading, $this->id);
        if ($previousValue !== null && empty($this->is_reset) && (float) $this->reading_value < $previousValue) {
            $exception = new UnprocessableContentException("The reading {$this->reading_value} is lower than the previous reading {$previousValue}.");
            $exception->setLbl('MSG_MAINTENANCE_READING_LOWER');
            throw $exception;
        }
        $nextReading = $counter?->getNextReading((string) $this->date_reading, $this->id);
        if ($nextReading && !$nextReading['is_reset'] && (float) $this->reading_value > $nextReading['reading_value']) {
            $exception = new UnprocessableContentException("The reading {$this->reading_value} is higher than the following reading {$nextReading['reading_value']}.");
            $exception->setLbl('MSG_MAINTENANCE_READING_HIGHER');
            throw $exception;
        }

        $isNewReset = !empty($this->is_reset) && empty($this->fetched_row);
        $id = parent::save($check_notify, $fts_index_bean);
        $counter?->updateFromReadings($isNewReset && $previousValue !== null ? (float) $this->reading_value - $previousValue : 0);
        return $id;
    }

    /**
     * deletes the reading and updates its counter and the plans on it, undoing the move of the last counter values a counter reset made
     * @param string $id
     * @throws InvalidArgumentException when the cron expression of a plan is invalid
     * @throws Exception when a schedule date cannot be read or a calendar timezone is invalid
     */
    public function mark_deleted($id)
    {
        # read before the parent call: the delete clears the fields of the bean
        $counter = $this->getCounter();
        $previousValue = !empty($this->is_reset) ? $counter?->getValueAt((string) $this->date_reading, $this->id) : null;
        $resetOffset = $previousValue !== null ? $previousValue - (float) $this->reading_value : 0;

        parent::mark_deleted($id);
        $counter?->updateFromReadings($resetOffset);
    }

    /**
     * the counter of the reading, null when it has none or it cannot be found
     * @return MaintenanceCounter|null
     */
    private function getCounter(): ?MaintenanceCounter
    {
        if (empty($this->maintenancecounter_id)) return null;

        /** @var MaintenanceCounter|false $counter */
        $counter = BeanFactory::getBean('MaintenanceCounters', $this->maintenancecounter_id);
        return $counter ?: null;
    }
}
