<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceTemplateCompiler\plugins;

use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * the name of the system from the general settings, e.g. to tell in a login email which system it is about
 * @return string
 */
function system_name(): string
{
    return (string)SpiceConfig::getInstance()->get('system.name', '');
}
