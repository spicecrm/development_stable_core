<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\OutputRevisions\api\handlers;

use SpiceCRM\extensions\modules\Documents\Document;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\modules\OutputTemplates\OutputTemplate;

/**
 * renders the output of a record from one of the templates its bean offers, an output template or a template document, and stores it as output revision
 */
class OutputRevisionsHandler
{
    /**
     * the type of a template entry that is a Document rendered in its released revision instead of an output template
     */
    public const TYPE_DOCUMENT = 'document';

    /**
     * renders the output of the record with one of the templates its bean offers
     * @param string $parentType the module of the record
     * @param string $parentId the id of the record
     * @param string $templateId the id of the output template or template document
     * @return array{file: string, filename: string, outputtemplate_id: string|null, document_id: string|null}
     * @throws NotFoundException when the record, the template or the document does not exist or the record does not offer the template
     * @throws BadRequestException when a template document has no released office file
     * @throws ServiceUnavailableException when the office template service cannot be reached or fails
     * @throws \Exception when the record or the template cannot be loaded or rendered
     */
    public function renderOutput(string $parentType, string $parentId, string $templateId): array
    {
        $parent = BeanFactory::getBean($parentType, $parentId);
        if (!$parent) {
            throw new NotFoundException("Bean $parentType with id $parentId not found");
        }

        $template = $this->getOfferedTemplate($parent, $templateId);

        return ($template['type'] ?? '') === self::TYPE_DOCUMENT
            ? $this->renderDocument($parent, $templateId)
            : $this->renderOutputTemplate($parent, $templateId);
    }

    /**
     * renders the output of the record and stores it as output revision of the record
     * @param string $parentType the module of the record
     * @param string $parentId the id of the record
     * @param string $templateId the id of the output template or template document
     * @param string|null $description
     * @return SpiceBean the output revision
     * @throws NotFoundException when the record, the template or the document does not exist or the record does not offer the template
     * @throws BadRequestException when a template document has no released office file
     * @throws ServiceUnavailableException when the office template service cannot be reached or fails
     * @throws \Exception when the output cannot be rendered or saved
     */
    public function createOutput(string $parentType, string $parentId, string $templateId, ?string $description): SpiceBean
    {
        $output = $this->renderOutput($parentType, $parentId, $templateId);

        $md5 = md5($output['file']);
        file_put_contents(StreamFactory::getPathPrefix('upload') . $md5, $output['file']);

        $revision = BeanFactory::getBean('OutputRevisions');
        $revision->parent_id = $parentId;
        $revision->parent_type = $parentType;
        $revision->outputtemplate_id = $output['outputtemplate_id'];
        $revision->document_id = $output['document_id'];
        $revision->file_md5 = $md5;
        $revision->file_name = $output['filename'];
        $revision->file_mime_type = 'application/pdf';
        $revision->description = $description;
        $revision->save();

        return $revision;
    }

    /**
     * the entry of the template among the templates the bean offers
     * @param SpiceBean $parent
     * @param string $templateId
     * @return array{id: string, name: string, type?: string}
     * @throws NotFoundException when the bean does not offer the template
     */
    private function getOfferedTemplate(SpiceBean $parent, string $templateId): array
    {
        foreach ($parent->getOutputTemplates() as $template) {
            if ($template['id'] == $templateId) return $template;
        }

        throw new NotFoundException("Template $templateId not allowed");
    }

    /**
     * the output of the record rendered from an output template
     * @param SpiceBean $parent
     * @param string $templateId
     * @return array{file: string, filename: string, outputtemplate_id: string, document_id: null}
     * @throws NotFoundException when the output template does not exist
     */
    private function renderOutputTemplate(SpiceBean $parent, string $templateId): array
    {
        /** @var OutputTemplate $template */
        $template = BeanFactory::getBean('OutputTemplates', $templateId);
        if (!$template) {
            throw new NotFoundException("Template $templateId not found");
        }

        $template->bean = $parent;

        return ['file' => $template->getPdfContent(), 'filename' => $template->getFileName(), 'outputtemplate_id' => $templateId, 'document_id' => null];
    }

    /**
     * the output of the record rendered from the released revision of a template document
     * @param SpiceBean $parent
     * @param string $documentId
     * @return array{file: string, filename: string, outputtemplate_id: null, document_id: string}
     * @throws NotFoundException when the document does not exist
     * @throws BadRequestException when the document has no released office file
     * @throws ServiceUnavailableException when the office template service cannot be reached or fails
     * @throws \Exception when the document cannot be rendered
     */
    private function renderDocument(SpiceBean $parent, string $documentId): array
    {
        /** @var Document $document */
        $document = BeanFactory::getBean('Documents', $documentId);
        if (!$document) {
            throw new NotFoundException("Document $documentId not found");
        }

        return ['file' => $document->renderPdfForBean($parent), 'filename' => $document->getOutputFileName($parent), 'outputtemplate_id' => null, 'document_id' => $documentId];
    }
}
