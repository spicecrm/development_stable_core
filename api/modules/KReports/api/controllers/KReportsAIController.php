<?php
/***** SPICE-KREPORTER-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\modules\KReports\Ai\DefinitionMapper;
use SpiceCRM\modules\KReports\Ai\DefinitionPreview;
use SpiceCRM\modules\KReports\Ai\DictionaryProvider;
use SpiceCRM\modules\KReports\Ai\ReportGenerator;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\KReports\KReport;
use SpiceCRM\modules\KReports\KReportFeatureRegistry;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the routes of the report agents: generating and modifying reports from a description, the reportable dictionary, the preview of a definition and the definition of a report
 */
class KReportsAIController
{
    /**
     * the seconds a generation or modification may run: it waits for the module selection and the generation answer of the model
     */
    private const GENERATION_TIME_LIMIT = 300;

    /**
     * creates a report from a free text description, or saves the definition a report agent already generated
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not create reports
     * @throws Exception when the description is empty, the generated definition cannot be read or the agent returns no valid module or a definition that still has errors after one correction
     * @throws BadRequestException when a definition passed as generated has errors
     */
    public function generateFromDescription(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('KReports', 'create', true)) {
            throw (new ForbiddenException("Forbidden to create in module KReports."))->setErrorCode('noModuleCreate');
        }

        set_time_limit(self::GENERATION_TIME_LIMIT);

        $generator = new ReportGenerator();
        $generated = $this->getGeneratedFromBody($req);
        if ($generated !== null) {
            return $res->withJson($generator->saveGenerated(BeanFactory::newBean('KReports'), $generated));
        }

        return $res->withJson($generator->generate($this->getDescriptionFromBody($req)));
    }

    /**
     * changes a report as a free text description asks, or saves the definition a report agent already generated for it
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit reports
     * @throws Exception when the report does not exist, the description is empty, the generated definition cannot be read or the agent returns no valid module or a definition that still has errors after one correction
     * @throws BadRequestException when a definition passed as generated has errors
     */
    public function modifyFromDescription(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('KReports', 'edit', true)) {
            throw (new ForbiddenException("Forbidden to edit in module KReports."))->setErrorCode('noModuleEdit');
        }

        set_time_limit(self::GENERATION_TIME_LIMIT);

        $report = $this->getReport($args['id']);
        $generator = new ReportGenerator();
        $generated = $this->getGeneratedFromBody($req);
        if ($generated !== null) {
            return $res->withJson($generator->saveGenerated($report, $generated));
        }

        return $res->withJson($generator->modify($report, $this->getDescriptionFromBody($req)));
    }

    /**
     * the reportable dictionary for report agents: the names of the available modules and the report categories, or the reportable fields of the requested modules
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view reports
     */
    public function getReportDictionary(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('KReports', 'view', true)) {
            throw (new ForbiddenException("Forbidden to view module KReports."))->setErrorCode('noModuleView');
        }

        $dictionary = new DictionaryProvider();
        $moduleNames = array_values(array_filter(array_map('trim', explode(',', (string)($req->getQueryParams()['modules'] ?? '')))));
        if (empty($moduleNames)) {
            return $res->withJson(['available_modules' => $dictionary->getModuleNames(), 'report_categories' => $dictionary->getReportCategories()]);
        }

        return $res->withJson((object)$dictionary->export($moduleNames));
    }

    /**
     * the capabilities of the installed reporter features for report agents, each described by the feature itself
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view reports
     */
    public function getReportCapabilities(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('KReports', 'view', true)) {
            throw (new ForbiddenException("Forbidden to view module KReports."))->setErrorCode('noModuleView');
        }

        return $res->withJson((object)KReportFeatureRegistry::getInstance()->getAiCapabilities());
    }

    /**
     * runs a report definition generated by a report agent without saving it and returns the first rows, the row count and the totals, or the errors of its paths and of the presentation and chart settings the installed features do not offer
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view reports
     * @throws Exception when the definition cannot be read or names no valid report_module
     */
    public function previewReport(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('KReports', 'view', true)) {
            throw (new ForbiddenException("Forbidden to view module KReports."))->setErrorCode('noModuleView');
        }

        $definition = (new DefinitionMapper())->decode((string)($req->getParsedBody()['definition'] ?? ''));
        if (empty($definition->report_module) || empty((new DictionaryProvider())->export([$definition->report_module]))) {
            throw new Exception('The definition does not name a valid report_module for this instance.');
        }

        $preview = new DefinitionPreview();
        $pathErrors = $preview->checkDefinition($definition);
        if (!empty($pathErrors)) {
            return $res->withJson(['error' => 'The definition has errors, see path_errors.', 'path_errors' => $pathErrors]);
        }

        return $res->withJson($preview->run($definition));
    }

    /**
     * the current definition of a report for report agents, in the shape they generate
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view reports
     * @throws Exception when the report does not exist
     */
    public function getReportDefinition(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('KReports', 'view', true)) {
            throw (new ForbiddenException("Forbidden to view module KReports."))->setErrorCode('noModuleView');
        }

        return $res->withJson((new DefinitionMapper())->extractFromBean($this->getReport($args['id'])));
    }

    /**
     * the report with the given id
     * @param string $id
     * @return KReport
     * @throws Exception when the report does not exist
     */
    private function getReport(string $id): KReport
    {
        $report = BeanFactory::getBean('KReports', $id);
        if (empty($report->id)) {
            throw new Exception('Report not found.');
        }
        return $report;
    }

    /**
     * the definition a report agent already generated, from the request body; null when the body carries none
     * @param Request $req
     * @return object|null
     * @throws Exception when the definition cannot be read
     */
    private function getGeneratedFromBody(Request $req): ?object
    {
        $generated = trim((string)($req->getParsedBody()['generated'] ?? ''));
        return $generated === '' ? null : (new DefinitionMapper())->decode($generated);
    }

    /**
     * the free text description of the request body
     * @param Request $req
     * @return string
     * @throws Exception when the description is empty
     */
    private function getDescriptionFromBody(Request $req): string
    {
        $description = trim((string)($req->getParsedBody()['description'] ?? ''));
        if ($description === '') {
            throw new Exception('The description must not be empty.');
        }
        return $description;
    }
}
