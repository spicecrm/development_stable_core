<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceCounters\api\controllers;

use Exception;
use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\MaintenanceCounters\MaintenanceCounter;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the endpoints of maintenance counters
 */
class MaintenanceCountersController
{
    /**
     * stores a reading of a counter, e.g. from machine data, and returns the updated counter
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not create readings
     * @throws NotFoundException when the counter does not exist
     * @throws UnprocessableContentException when the value is lower than the previous reading and no counter reset, higher than the following reading and that one is no counter reset, or a cron expression of a plan is invalid
     * @throws Exception when a schedule date cannot be read or a calendar timezone is invalid
     */
    public function addReading(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('MaintenanceCounterReadings', 'create', true)) {
            throw new ForbiddenException('No access to create counter readings.');
        }

        /** @var MaintenanceCounter|false $counter */
        $counter = BeanFactory::getBean('MaintenanceCounters', $args['id']);
        if (!$counter) {
            throw new NotFoundException('Maintenance counter not found.');
        }

        try {
            $reading = $counter->addReading($req->getParsedBody());
        } catch (InvalidArgumentException $e) {
            throw new UnprocessableContentException($e->getMessage());
        }

        return $res->withJson([
            'id' => $reading->id,
            'current_value' => (float) $counter->current_value,
            'date_last_reading' => $counter->date_last_reading,
            'avg_usage_per_day' => (float) $counter->avg_usage_per_day,
        ]);
    }
}
