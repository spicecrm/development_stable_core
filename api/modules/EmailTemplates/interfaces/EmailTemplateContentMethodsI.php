<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\EmailTemplates\interfaces;

/**
 * marks a class whose public methods an email template can name in its content_method field
 *
 * the class lives in an emailtemplatecontentmethods directory of a module (modules, extensions/modules,
 * custom/modules or their include counterparts) so it can be found, and each of its public methods has the signature
 * (EmailTemplate $template, array $parsedTemplate, ?SpiceBean $bean): array, gets the parsed template
 * (subject, body, body_html, reply_to_addr, to_addr, attachments - only the attachments when the composer
 * loads the files of a template) and returns it changed; a key it does not find it must leave out
 */
interface EmailTemplateContentMethodsI
{
}
