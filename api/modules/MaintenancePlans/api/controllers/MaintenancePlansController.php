<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenancePlans\api\controllers;

use Exception;
use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\MaintenancePlans\MaintenancePlan;
use SpiceCRM\modules\MaintenancePlans\MaintenanceTaskGenerator;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the endpoints of maintenance plans
 */
class MaintenancePlansController
{
    /**
     * schedules a plan on the asset or equipment of the path: creates its task on the given date, apart from the schedule of the plan, and returns the task
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not create maintenance tasks, view the plan or view the asset or equipment
     * @throws NotFoundException when the plan or the asset or equipment does not exist
     * @throws UnprocessableContentException when the plan is not active or not assigned to the asset or equipment, or the asset or equipment no longer gets maintenance tasks
     * @throws Exception when a calendar timezone is invalid or a notification cannot be saved
     */
    public function scheduleTask(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('MaintenanceTasks', 'create', true)) {
            throw new ForbiddenException('No access to create maintenance tasks.');
        }

        $body = $req->getParsedBody() ?? [];
        /** @var MaintenancePlan|false $plan */
        $plan = BeanFactory::getBean('MaintenancePlans', $args['id']);
        $parent = BeanFactory::getBean($args['parentType'], $args['parentId']);
        if (!$plan || !$parent) {
            throw new NotFoundException('Maintenance plan or asset not found.');
        }
        if (!$plan->ACLAccess('view') || !$parent->ACLAccess('view')) {
            throw new ForbiddenException('No access to the maintenance plan or the asset.');
        }

        try {
            $task = (new MaintenanceTaskGenerator())->scheduleTask($plan, $parent, $body['date_planned']);
        } catch (InvalidArgumentException $e) {
            throw new UnprocessableContentException($e->getMessage());
        }
        return $res->withJson((new SpiceBeanHandler())->mapBeanToArray('MaintenanceTasks', $task));
    }
}
