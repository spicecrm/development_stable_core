<?php

namespace SpiceCRM\modules\OutputRevisions\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\OutputRevisions\api\handlers\OutputRevisionsHandler;

class OutputRevisionsController
{

    /**
     * renders the output of the record with one of the templates its bean offers, an output template or a template document, without storing it
     * @param Request $req
     * @param Response $res
     * @param array $args parenttype, parentid and template
     * @return Response the pdf as base64 file with its name, md5, size and mime type
     * @throws NotFoundException when the record or the template does not exist or the record does not offer the template
     * @throws BadRequestException when a template document has no released office file
     * @throws ServiceUnavailableException when the office template service cannot be reached or fails
     * @throws \Exception when the output cannot be rendered
     */
    public function previewOutput(Request $req, Response $res, array $args): Response
    {
        $output = (new OutputRevisionsHandler())->renderOutput($args['parenttype'], $args['parentid'], $args['template']);

        return $res->withJson([
            'filename' => $output['filename'],
            'filemd5' => md5($output['file']),
            'filesize' => strlen($output['file']),
            'file_mime_type' => "application/pdf",
            'file' => base64_encode($output['file'])
        ]);
    }

    /**
     * renders the output of the record with one of the templates its bean offers and stores it as output revision of the record
     * @param Request $req
     * @param Response $res
     * @param array $args parenttype, parentid and template
     * @return Response the output revision
     * @throws NotFoundException when the record or the template does not exist or the record does not offer the template
     * @throws BadRequestException when a template document has no released office file
     * @throws ServiceUnavailableException when the office template service cannot be reached or fails
     * @throws \Exception when the output cannot be rendered or saved
     */
    public function createOutput(Request $req, Response $res, array $args): Response
    {
        $body = $req->getParsedBody();
        $revision = (new OutputRevisionsHandler())->createOutput($args['parenttype'], $args['parentid'], $args['template'], $body['description'] ?? null);

        return $res->withJson((new SpiceBeanHandler())->mapBean($revision));
    }
}