<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\MaintenanceTasks;

use Exception;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\OutputTemplates\OutputTemplate;

/**
 * the maintenance protocol of a task: a PDF from the output template set in the config maintenance.protocol_template_id, attached to the task
 */
class MaintenanceProtocol
{
    /**
     * the task the protocol is for
     */
    private MaintenanceTask $task;

    /**
     * @param MaintenanceTask $task
     */
    public function __construct(MaintenanceTask $task)
    {
        $this->task = $task;
    }

    /**
     * renders the protocol and attaches it to the task; does nothing when no protocol template is configured, and only logs when rendering fails, so a completion never fails for its protocol
     * @return bool whether a protocol was attached
     */
    public function attach(): bool
    {
        $template = $this->getTemplate();
        if (!$template) return false;

        try {
            $content = $template->getPdfContent();
            if (empty($content)) {
                throw new Exception('the PDF is empty');
            }
            SpiceAttachments::saveAttachmentHashFiles($this->task->module_dir, $this->task->id, [
                'filename' => $template->getFileName(),
                'file' => base64_encode($content),
                'filemimetype' => 'application/pdf',
            ]);
            return true;
        } catch (Exception $exception) {
            LoggerManager::getLogger()->error("maintenance protocol of task {$this->task->id} could not be attached: {$exception->getMessage()}");
            return false;
        }
    }

    /**
     * the id of the latest PDF attached to the task, which is its protocol unless a PDF was uploaded later, null when there is none
     * @return string|null
     * @throws Exception when the attachments cannot be read
     */
    public function getAttachmentId(): ?string
    {
        foreach (SpiceAttachments::getAttachmentsForBean($this->task->module_dir, $this->task->id, 25, false) ?: [] as $attachment) {
            if ($attachment['file_mime_type'] === 'application/pdf') return $attachment['id'];
        }
        return null;
    }

    /**
     * the configured protocol template, set up to render the task, null when none is configured or it does not exist
     * @return OutputTemplate|null
     */
    private function getTemplate(): ?OutputTemplate
    {
        $templateId = SpiceConfig::getInstance()->config['maintenance']['protocol_template_id'] ?? '';
        if (empty($templateId)) return null;

        /** @var OutputTemplate|false $template */
        $template = BeanFactory::getBean('OutputTemplates', $templateId);
        if (!$template) return null;

        $template->bean_id = $this->task->id;
        $template->bean = $this->task;
        return $template;
    }
}
