<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\interfaces;

/**
 * a feature of the reporter the AI report agent may use: where in the report definition it is configured, how, and what is available for it on this system;
 * the agent only uses what the installed features describe
 */
interface AiCapabilityInterface
{
    /**
     * the id of the feature, e.g. kpdrilldown; a class of more or custom with the id of a core class replaces it
     * @return string
     */
    public static function getId(): string;

    /**
     * the description of the feature for the agent: area names the key of the definition it configures, instructions how to fill it, available the values this system offers for it
     * @return array{area: string, instructions: string, available?: mixed}
     */
    public function getAiCapability(): array;
}
