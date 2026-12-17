<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\includes\SpiceFTSManager\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSActivityConfig;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

/**
 * endpoints of the Activity Setup: read, save and delete the activity configuration of the modules
 */
class FTSActivityConfigController
{
    /**
     * returns the activity configurations of all modules
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception when the configuration tables cannot be read
     */
    public function getActivityConfigs(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(array_values(SpiceFTSActivityConfig::getConfigs()));
    }

    /**
     * returns the activity configuration of one module
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the module has no activity configuration
     * @throws \Exception when the configuration tables cannot be read
     */
    public function getActivityConfig(Request $req, Response $res, array $args): Response
    {
        $config = SpiceFTSActivityConfig::getConfig($args['module']);
        if (!$config) {
            throw new NotFoundException("No activity configuration for {$args['module']}.");
        }

        return $res->withJson($config);
    }

    /**
     * saves the activity configuration of one module and returns it as stored
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException when the module, a field, a filter or a path is not valid
     * @throws \Exception when the configuration cannot be written
     */
    public function saveActivityConfig(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(SpiceFTSActivityConfig::saveConfig($args['module'], $req->getParsedBody()));
    }

    /**
     * deletes the activity configuration of one module in one layer
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the module has no configuration in that layer
     * @throws \Exception when the configuration cannot be deleted
     */
    public function deleteActivityConfig(Request $req, Response $res, array $args): Response
    {
        SpiceFTSActivityConfig::deleteConfig($args['module'], $args['scope']);

        return $res->withStatus(204);
    }
}
