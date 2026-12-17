<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\EmailTemplates\emailtemplatecontentmethods;

use Exception;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\modules\EmailTemplates\EmailTemplate;
use SpiceCRM\modules\EmailTemplates\interfaces\EmailTemplateContentMethodsI;

/**
 * email template content methods that add files to the email
 */
class AttachmentContentMethods implements EmailTemplateContentMethodsI
{
    /**
     * add the files attached to the bean the template is parsed for to the attachments of the email, skipping folders, files whose name is attached already and files missing in the storage
     * @param EmailTemplate $template
     * @param array{attachments?: array} $parsedTemplate
     * @param SpiceBean|null $bean
     * @return array the parsed template with the files of the bean added to its attachments
     * @throws Exception when the attachments of the bean cannot be read
     */
    public function attachParentAttachments(EmailTemplate $template, array $parsedTemplate, ?SpiceBean $bean): array
    {
        if (!$bean || empty($bean->id)) return $parsedTemplate;

        $attachments = $parsedTemplate['attachments'] ?? [];
        $attachedFilenames = array_column($attachments, 'filename');

        $beanAttachments = SpiceAttachments::getAttachmentsForBean($bean->_module, $bean->id, 100, false);

        foreach ($beanAttachments as $beanAttachment) {
            if ($beanAttachment['file_mime_type'] == 'folder' || in_array($beanAttachment['filename'], $attachedFilenames)) continue;

            try {
                $attachmentWithFile = SpiceAttachments::getAttachment($beanAttachment['id'], false);
            } catch (NotFoundException) {
                # a record entry whose file is gone must not keep the email from being sent
                continue;
            }

            $attachments[] = [
                'filename' => $attachmentWithFile['filename'],
                'file_mime_type' => $attachmentWithFile['file_mime_type'],
                'filesize' => $attachmentWithFile['filesize'],
                'file' => $attachmentWithFile['file'],
            ];
            $attachedFilenames[] = $attachmentWithFile['filename'];
        }

        $parsedTemplate['attachments'] = $attachments;

        return $parsedTemplate;
    }

    /**
     * add the files held in the file and multifile fields of the bean the template is parsed for to the attachments of the email, e.g. the scanned receipt of a travel receipt, skipping files whose name is attached already and files missing in the storage
     * @param EmailTemplate $template
     * @param array{attachments?: array} $parsedTemplate
     * @param SpiceBean|null $bean
     * @return array the parsed template with the files of the fields added to its attachments
     */
    public function attachFileFields(EmailTemplate $template, array $parsedTemplate, ?SpiceBean $bean): array
    {
        if (!$bean || empty($bean->id)) return $parsedTemplate;

        $attachments = $parsedTemplate['attachments'] ?? [];
        $attachedFilenames = array_column($attachments, 'filename');
        $uploadPath = StreamFactory::getPathPrefix('upload');

        foreach ($this->getFieldFiles($bean) as $fieldFile) {
            $filename = $fieldFile['filename'] ?: $fieldFile['filemd5'];
            if (in_array($filename, $attachedFilenames) || !file_exists($uploadPath . $fieldFile['filemd5'])) continue;

            $content = file_get_contents($uploadPath . $fieldFile['filemd5']);
            $attachments[] = [
                'filename' => $filename,
                'file_mime_type' => $fieldFile['file_mime_type'],
                'filesize' => strlen($content),
                'file' => base64_encode($content),
            ];
            $attachedFilenames[] = $filename;
        }

        $parsedTemplate['attachments'] = $attachments;

        return $parsedTemplate;
    }

    /**
     * the files held in the fields of a bean: the file of every file field that stores its md5, and every file listed in a multifile field
     * @param SpiceBean $bean
     * @return array<int, array{filename: string|null, filemd5: string, file_mime_type: string|null}>
     */
    private function getFieldFiles(SpiceBean $bean): array
    {
        $files = [];

        foreach ($bean->field_defs as $fieldName => $fieldDef) {
            $type = $fieldDef['type'] ?? '';

            if ($type == 'multifile') {
                array_push($files, ...SpiceAttachments::getFieldFiles($bean, $fieldName));
            } elseif ($type == 'file' && isset($bean->field_defs[$fieldName . '_md5']) && !empty($bean->{$fieldName . '_md5'})) {
                $files[] = SpiceAttachments::findFieldFile($bean, $fieldName, $bean->{$fieldName . '_md5'});
            }
        }

        return $files;
    }
}
