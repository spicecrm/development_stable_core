<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\ManagementObjectives\api\controllers;

use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\ManagementObjectives\ManagementObjective;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the objectives of objective plans beyond the standard module routes
 */
class ManagementObjectivesController
{
    /**
     * derives a company objective to the plans of the given employees
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the current user may not create objectives or plan the company plan
     * @throws NotFoundException when the objective or its plan does not exist
     * @throws BadRequestException when the objective is no company objective
     * @throws UnprocessableContentException when the company plan is closed
     * @throws Exception when a plan or an objective cannot be saved
     */
    public function derive(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('ManagementObjectives', 'create')) {
            throw new ForbiddenException('no access to create objectives');
        }

        /** @var ManagementObjective|false $objective */
        $objective = BeanFactory::getBean('ManagementObjectives', $args['id'], ['encode' => false]);
        if (!$objective) {
            throw new NotFoundException('the objective does not exist');
        }

        return $res->withJson($objective->deriveToEmployees($req->getParsedBody()['employeeIds']));
    }
}
