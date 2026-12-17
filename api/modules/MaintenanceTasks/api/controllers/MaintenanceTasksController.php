<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceTasks\api\controllers;

use Exception;
use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\Administration\AdministrationAccess;
use SpiceCRM\modules\MaintenanceTasks\MaintenanceParentOverview;
use SpiceCRM\modules\MaintenanceTasks\MaintenancePlanner;
use SpiceCRM\modules\MaintenanceTasks\MaintenanceTask;
use SpiceCRM\modules\MaintenanceTasks\MaintenanceTaskCompletion;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the endpoints of maintenance tasks
 */
class MaintenanceTasksController
{
    /**
     * runs a lifecycle action on a maintenance task and returns the updated task
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit the task, reopen without being an administrator, or the task is completed
     * @throws NotFoundException when the task does not exist
     * @throws UnprocessableContentException when the action is not possible in the status of the task, a reason, date, valid signature or completion rule is missing, or the cron expression of its plan is invalid
     * @throws Exception when a date cannot be read or a calendar timezone is invalid
     */
    public function runAction(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('MaintenanceTasks', 'edit', true)) {
            throw new ForbiddenException('No access to edit maintenance tasks.');
        }
        if ($args['action'] === 'reopen') AdministrationAccess::checkAdministrator($req);

        /** @var MaintenanceTask|false $task */
        $task = BeanFactory::getBean('MaintenanceTasks', $args['id']);
        if (!$task) {
            throw new NotFoundException('Maintenance task not found.');
        }

        $body = $req->getParsedBody() ?? [];
        try {
            match ($args['action']) {
                'schedule' => $task->schedule((string) ($body['date_scheduled_start'] ?? ''), $body['date_scheduled_end'] ?? null),
                'unschedule' => $task->unschedule(),
                'release' => $task->release(),
                'start' => $task->start(),
                'pause' => $task->pause($body['reason'] ?? null),
                'resume' => $task->resume(),
                'defer' => $task->defer($body['date_planned'] ?? null, $body['reason'] ?? null),
                'skipplan' => $task->skipPlan($body['reason'] ?? null),
                'sign' => $task->sign($body['signature'] ?? null),
                'complete' => $task->complete($body),
                'cancel' => $task->cancel($body['reason'] ?? null),
                'reopen' => $task->reopen($body['reason'] ?? null),
            };
        } catch (InvalidArgumentException $e) {
            throw new UnprocessableContentException($e->getMessage());
        }

        # read back from the database, so the related names (parent, signed by, responsible) are filled
        $updatedTask = BeanFactory::newBean('MaintenanceTasks');
        $updatedTask->retrieve($task->id);
        return $res->withJson((new SpiceBeanHandler())->mapBeanToArray('MaintenanceTasks', $updatedTask));
    }

    /**
     * the completion check of a task without changing it: the proposed result, the rules not met for the given result, the worked and paused hours and the step counts
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view maintenance tasks
     * @throws NotFoundException when the task does not exist
     * @throws Exception when a stored date cannot be read
     */
    public function getCompletionCheck(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('MaintenanceTasks', 'view', true)) {
            throw new ForbiddenException('No access to maintenance tasks.');
        }

        /** @var MaintenanceTask|false $task */
        $task = BeanFactory::getBean('MaintenanceTasks', $args['id']);
        if (!$task) {
            throw new NotFoundException('Maintenance task not found.');
        }

        $result = $req->getQueryParams()['result'] ?? null;
        return $res->withJson((new MaintenanceTaskCompletion($task))->check($result ?: null));
    }

    /**
     * the reference files of a task: released documents and attached files of its plans and, by task step, of their plan steps
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view maintenance tasks
     * @throws NotFoundException when the task does not exist
     * @throws Exception when the attachments cannot be read
     */
    public function getReferenceFiles(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('MaintenanceTasks', 'view', true)) {
            throw new ForbiddenException('No access to maintenance tasks.');
        }
        return $res->withJson($this->getTask($args['id'])->getReferenceFiles());
    }

    /**
     * the further plans a combined task covers besides its own, as plan assignments
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view maintenance tasks
     * @throws NotFoundException when the task does not exist
     */
    public function getCombinedPlans(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('MaintenanceTasks', 'view', true)) {
            throw new ForbiddenException('No access to maintenance tasks.');
        }
        $task = $this->getTask($args['id']);
        return $res->withJson(array_map(fn($assignment) => $assignment->toArray(), $task->getCombinedAssignments()));
    }

    /**
     * the plans of the asset or equipment of a task that can be added to it, as plan assignments; empty once the task is started
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view maintenance tasks
     * @throws NotFoundException when the task does not exist
     * @throws Exception when a schedule date cannot be read
     */
    public function getAddablePlans(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('MaintenanceTasks', 'view', true)) {
            throw new ForbiddenException('No access to maintenance tasks.');
        }
        $task = $this->getTask($args['id']);
        return $res->withJson(array_map(fn($assignment) => $assignment->toArray(), $task->getAddablePlanAssignments()));
    }

    /**
     * adds the plan of an assignment of the same asset or equipment to a task that is not started yet
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit maintenance tasks
     * @throws NotFoundException when the task does not exist
     * @throws UnprocessableContentException when the task is started or the plan cannot be added
     * @throws Exception when the task cannot be saved
     */
    public function addPlan(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('MaintenanceTasks', 'edit', true)) {
            throw new ForbiddenException('No access to edit maintenance tasks.');
        }
        $task = $this->getTask($args['id']);
        try {
            $task->addPlan($args['assignmentid']);
        } catch (InvalidArgumentException $e) {
            throw new UnprocessableContentException($e->getMessage());
        }
        return $res->withStatus(204);
    }

    /**
     * takes a combined plan out of a task that is not started yet and creates a task of its own for it
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not create and edit maintenance tasks
     * @throws NotFoundException when the task does not exist
     * @throws UnprocessableContentException when the task is started or the plan is not combined into it
     * @throws Exception when a task cannot be saved
     */
    public function splitPlan(Request $req, Response $res, array $args): Response
    {
        $acl = SpiceACL::getInstance();
        if (!$acl->checkAccess('MaintenanceTasks', 'edit', true) || !$acl->checkAccess('MaintenanceTasks', 'create', true)) {
            throw new ForbiddenException('No access to create and edit maintenance tasks.');
        }
        $task = $this->getTask($args['id']);
        try {
            $newTask = $task->splitPlan($args['assignmentid']);
        } catch (InvalidArgumentException $e) {
            throw new UnprocessableContentException($e->getMessage());
        }
        return $res->withJson(['id' => $newTask->id, 'name' => $newTask->name]);
    }

    /**
     * the maintenance overview of an asset or equipment: maintenance state and child records
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view the parent or maintenance tasks
     * @throws NotFoundException when the parent does not exist or has no maintenance tasks
     * @throws Exception when a stored date cannot be read
     */
    public function getParentOverview(Request $req, Response $res, array $args): Response
    {
        $acl = SpiceACL::getInstance();
        if (!$acl->checkAccess($args['parentType'], 'view', true) || !$acl->checkAccess('MaintenanceTasks', 'list', true)) {
            throw new ForbiddenException('No access to the maintenance of this record.');
        }

        $parent = BeanFactory::getBean($args['parentType'], $args['parentId']);
        if (!$parent || !$parent->load_relationship('maintenancetasks')) {
            throw new NotFoundException('Record with maintenance tasks not found.');
        }

        return $res->withJson((new MaintenanceParentOverview($parent))->getOverview());
    }

    /**
     * the task of a route
     * @param string $id
     * @return MaintenanceTask
     * @throws NotFoundException when the task does not exist
     */
    private function getTask(string $id): MaintenanceTask
    {
        /** @var MaintenanceTask|false $task */
        $task = BeanFactory::getBean('MaintenanceTasks', $id);
        if (!$task) {
            throw new NotFoundException('Maintenance task not found.');
        }
        return $task;
    }

    /**
     * the planner board of a period: the unscheduled backlog, the scheduled tasks with their conflicts, the lanes and the absences of their employees
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not list maintenance tasks
     * @throws Exception when a stored date cannot be read
     */
    public function getPlannerBoard(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('MaintenanceTasks', 'list', true)) {
            throw new ForbiddenException('No access to list maintenance tasks.');
        }

        $params = $req->getQueryParams();
        $extraLanes = [];
        foreach (array_filter(explode(',', $params['lanes'] ?? '')) as $lane) {
            [$module, $id] = array_pad(explode(':', $lane, 2), 2, '');
            if (!in_array($module, [MaintenancePlanner::EMPLOYEE_MODULE, 'Accounts']) || empty($id)) continue;
            $extraLanes[] = ['module' => $module, 'id' => $id];
        }
        $filter = ['parentType' => $params['parenttype'] ?? '', 'companyCodeId' => $params['companycode'] ?? '', 'locationId' => $params['location'] ?? ''];
        $planner = new MaintenancePlanner($params['start'], $params['end'], $filter, $extraLanes);
        return $res->withJson($planner->getBoard());
    }

    /**
     * schedules a maintenance task into a slot with a resource and its participating employees, and returns it with the conflicts of the slot
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit the task or the task is completed
     * @throws NotFoundException when the task does not exist
     * @throws UnprocessableContentException when the task is not planned or deferred, or the end of the slot is before its start
     * @throws Exception when a date cannot be read or a notification cannot be saved
     */
    public function scheduleOnPlanner(Request $req, Response $res, array $args): Response
    {
        $task = $this->getEditableTask($args['id']);
        $body = $req->getParsedBody() ?? [];
        $slot = [
            'start' => $body['date_scheduled_start'],
            'end' => $body['date_scheduled_end'] ?? null,
            'resourceType' => $body['resource_type'],
            'resourceId' => $body['resource_id'],
            'participants' => $body['participants'] ?? null,
        ];
        return $res->withJson((new MaintenancePlanner($body['period_start'], $body['period_end']))->schedule($task, $slot));
    }

    /**
     * the earliest free slots of the given employees for a maintenance task, from their service calendars, absences and other tasks
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit the task
     * @throws NotFoundException when the task does not exist
     * @throws Exception when a date cannot be read
     */
    public function getPlannerSuggestions(Request $req, Response $res, array $args): Response
    {
        $task = $this->getEditableTask($args['id']);
        $employeeIds = array_values(array_filter(explode(',', $req->getQueryParams()['employees'] ?? '')));
        return $res->withJson(MaintenancePlanner::suggestFor($task, $employeeIds, 5));
    }

    /**
     * takes a planned or deferred maintenance task out of its slot back into the backlog of the planner
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit the task or the task is completed
     * @throws NotFoundException when the task does not exist
     * @throws UnprocessableContentException when the task is not planned or deferred
     */
    public function unscheduleOnPlanner(Request $req, Response $res, array $args): Response
    {
        $this->getEditableTask($args['id'])->unschedule();
        return $res->withStatus(204);
    }

    /**
     * a maintenance task the current user may edit
     * @param string $id
     * @return MaintenanceTask
     * @throws ForbiddenException when the user may not edit maintenance tasks or this task
     * @throws NotFoundException when the task does not exist
     */
    private function getEditableTask(string $id): MaintenanceTask
    {
        if (!SpiceACL::getInstance()->checkAccess('MaintenanceTasks', 'edit', true)) {
            throw new ForbiddenException('No access to edit maintenance tasks.');
        }

        /** @var MaintenanceTask|false $task */
        $task = BeanFactory::getBean('MaintenanceTasks', $id);
        if (!$task) {
            throw new NotFoundException('Maintenance task not found.');
        }
        if (!$task->ACLAccess('edit')) {
            throw new ForbiddenException('No access to edit this maintenance task.');
        }
        return $task;
    }
}
