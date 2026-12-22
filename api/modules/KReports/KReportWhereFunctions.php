<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports;

use SpiceCRM\includes\authentication\AuthenticationController;

/**
 * the where functions the reporter ships, registered in syskreportwherefunctions
 */
class KReportWhereFunctions
{
    /**
     * restricts the condition to the current user
     * @param array $whereCondition the where condition the function is set on
     * @return array{operator: string, value: string}
     */
    public static function getCurrentUserId(array $whereCondition): array
    {
        return [
            'operator' => 'oneof',
            'value' => AuthenticationController::getInstance()->getCurrentUser()->id
        ];
    }

    /**
     * restricts the condition to the time from yesterday 16:30 to today 16:30
     * @param array $whereCondition the where condition the function is set on
     * @return array{operator: string, value: string, valuekey: string, valueto: string, valuetokey: string}
     */
    public static function interval1630(array $whereCondition): array
    {
        return [
            'operator' => 'between',
            'value' => '',
            'valuekey' => date('Y-m-d', time() - 86400) . ' 16:30:01',
            'valueto' => '',
            'valuetokey' => date('Y-m-d') . ' 16:30:00',
        ];
    }
}
