<?php
namespace SpiceCRM\modules\EmailTemplates\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\EmailTemplates\EmailTemplate;
use SpiceCRM\modules\EmailTemplates\EmailTemplateContentMethodsRegistry;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class EmailTemplatesController{

    /**
     * loads an email template
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function loadEmailTemplate(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $template_list = [];

        $res = $db->query("SELECT id, name FROM email_templates
                WHERE deleted=0 AND type = 'bean2mail' AND (for_bean = '{$args['parentmodule']}' OR for_bean = '*' ) AND is_inactive = '0'");
        while($row = $db->fetchByAssoc($res)) $template_list[] = $row;

        return $res->withJson($template_list);
    }

    /**
     * formats the email
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function formatEmail(Request $req, Response $res, array $args): Response {
        global $app_list_strings, $current_language;
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $app_list_strings = SpiceUtils::returnAppListStringsLanguage($current_language);

        $return = [
            'name' => '',
            'description_html' => ''
        ];
        $tpl = BeanFactory::getBean("EmailTemplates",$args['id']);
        $bean = BeanFactory::getBean($args['parentmodule'], $args['parentid']);
        $parsedTpl = $tpl->parse($bean);

        return $res->withJson([
            'subject' => $parsedTpl['subject'],
            'body_html' => $parsedTpl['body_html'],
            'body' => $parsedTpl['body'],
            'reply_to_addr' => $parsedTpl['reply_to_addr'],
        ]);
    }

    /**
     * the content methods an email template can name in its content_method field
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the current user may not edit email templates
     */
    public function getContentMethods(Request $req, Response $res, array $args): Response {
        if (!SpiceACL::getInstance()->checkAccess('EmailTemplates', 'edit', true)) {
            throw new ForbiddenException('Forbidden to edit EmailTemplates');
        }

        return $res->withJson(EmailTemplateContentMethodsRegistry::getAvailableMethods());
    }

    /**
     * the files an email from the template carries for the record, each with its base64 encoded content
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the current user may not view the record
     * @throws NotFoundException when the template or the record does not exist, or an attachment of the template has no file
     */
    public function getTemplateAttachments(Request $req, Response $res, array $args): Response {
        if (!SpiceACL::getInstance()->checkAccess($args['parentmodule'], 'view', true)) {
            throw new ForbiddenException("Forbidden to view {$args['parentmodule']}");
        }

        /** @var EmailTemplate $template */
        $template = BeanFactory::getBean('EmailTemplates', $args['id']);
        $bean = BeanFactory::getBean($args['parentmodule'], $args['parentid']);
        if (!$template || !$bean) {
            throw new NotFoundException('email template or record not found');
        }

        return $res->withJson($template->getAttachmentsForBean($bean));
    }

    /**
     * gets the body of an email
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getEmailBody(Request $req, Response $res, array $args): Response {
        $params = $req->getParsedBody();
        /** @var EmailTemplate $emailTemplate */
        $emailTemplate = BeanFactory::getBean("EmailTemplates", $args['id']);
        $emailTemplate->body_html = $params['html'];
        $bean = BeanFactory::getBean($args['parentmodule'], $args['parentid']);
        $styles = !$params['stylesheet_id'] ? [] : [$params['stylesheet_id']];

        $parsedTpl = $emailTemplate->parse($bean, null, [], $styles);

        return $res->withJson(['html' => $parsedTpl['body_html']]);
    }

}