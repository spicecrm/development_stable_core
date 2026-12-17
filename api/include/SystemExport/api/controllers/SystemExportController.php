<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SystemExport\api\controllers;

use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Stream;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SystemExport\SystemExportHandler;
use SpiceCRM\modules\Administration\AdministrationAccess;

/**
 * the routes another system reads the complete content of this one with, e.g. to import it into a tenant
 */
class SystemExportController
{
    /**
     * what the system consists of: version, packages, languages, tables, streams and its encryption passphrase
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user is no administrator
     * @throws Exception when the database can not be read or the system has no encryption passphrase
     */
    public function getManifest(Request $req, Response $res, array $args): Response
    {
        AdministrationAccess::checkAdministrator($req);

        return $res->withJson(SystemExportHandler::getManifest());
    }

    /**
     * a page of the rows of a table
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user is no administrator
     * @throws NotFoundException when the table does not exist
     * @throws Exception when the table can not be read
     */
    public function getTableRows(Request $req, Response $res, array $args): Response
    {
        AdministrationAccess::checkAdministrator($req);

        $params = $req->getQueryParams();

        return $res->withJson(SystemExportHandler::getTableRows($args['table'], (string) ($params['after'] ?? ''), (int) ($params['limit'] ?? SystemExportHandler::MAX_ROWS)));
    }

    /**
     * a page of the files of a stream
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user is no administrator
     * @throws NotFoundException when the stream does not exist
     */
    public function listFiles(Request $req, Response $res, array $args): Response
    {
        AdministrationAccess::checkAdministrator($req);

        return $res->withJson(SystemExportHandler::listFiles($args['stream'], (string) ($req->getQueryParams()['after'] ?? '')));
    }

    /**
     * the content of a file of a stream
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user is no administrator
     * @throws NotFoundException when the stream or the file does not exist
     * @throws BadRequestException when the path is not valid
     */
    public function getFile(Request $req, Response $res, array $args): Response
    {
        AdministrationAccess::checkAdministrator($req);

        $filePath = SystemExportHandler::getFilePath($args['stream'], (string) ($req->getQueryParams()['path'] ?? ''));

        return $res->withBody(new Stream(fopen($filePath, 'rb')))
            ->withHeader('Content-Type', 'application/octet-stream')
            ->withHeader('Content-Length', (string) filesize($filePath))
            ->withHeader('Cache-Control', 'no-store');
    }
}
