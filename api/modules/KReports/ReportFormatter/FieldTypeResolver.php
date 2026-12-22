<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFormatter;

use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * decides the renderer and the alignment of a report field from its type and the settings of its list field
 */
class FieldTypeResolver
{
    /**
     * @param ReportRunner $reportRunner the run whose list fields are read
     */
    public function __construct(private readonly ReportRunner $reportRunner)
    {
    }

    /**
     * the name of the FieldRenderer method for a field: the type is replaced by int for a count, by percentage for a share of the total and by the override type; empty for custom SQL, false for a field the report does not list
     * @param string|null $fieldType the type of the field
     * @param string $fieldID
     * @return string|false
     */
    public function getRenderer(?string $fieldType, string $fieldID = ''): string|false
    {
        // check if we have a custom SQL function -- then reset the value .. we do  not know how to format
        if($this->reportRunner->queryBuilder->queryArray['root']['kQuery']){
            $listFieldArray = $this->reportRunner->queryBuilder->queryArray['root']['kQuery']->getListFieldEntryByFieldId($fieldID);
        }

        // 2013-05-16 ... bug #480 since we might query for fields that are not in the report
        // those fields are created dynamically in the pivot for the grid ...
        // there the formatter set in the Pivot Parameters is then used
        // if we do not find the field return false
        if ($listFieldArray === false)
            return false;

        // manage switching of Fieldtypes
        // TODO: this is ugly here but currently required - no better solution available
        if (isset($listFieldArray['sqlfunction']) && $listFieldArray ['sqlfunction'] == 'COUNT')
            $fieldType = 'int';
        if (isset($listFieldArray ['customsqlfunction']) && $listFieldArray ['customsqlfunction'] != '')
            $fieldType = '';
        if (isset($listFieldArray ['valuetype']) && $listFieldArray ['valuetype'] != '-' && $listFieldArray ['valuetype'] != '' && substr($listFieldArray ['valuetype'], 0, 1) == 'P')
            $fieldType = 'percentage';

        // 2012-12-30 properly hande ovverride type
        if (!empty($listFieldArray ['overridetype']) && $listFieldArray ['overridetype'] != "-")
            $fieldType = $listFieldArray ['overridetype'];

        // process thee fieldtypes
        switch ($fieldType) {
            case 'currencyint':
                return 'kcurrencyintRenderer';
            case 'currency':
                return 'kcurrencyRenderer';
            case 'percentage':
                return 'kpercentageRenderer';
            // bug 2011-03-25 format double & float properly
            case 'double' :
            case 'float' :
                // 2013-03-01 add number
            case 'number':
                //2013-04-06 type decimal
            case 'decimal':
                return 'knumberRenderer';
            case 'int' :
                return 'kintRenderer';
            case 'date' :
                return 'kdateRenderer';
            case 'datetime' :
            case 'datetimecombo' :
                return 'kdatetimeRenderer';
            case 'datetutc':
                return 'kdatetutcRenderer';
            case 'bool' :
                return 'kboolRenderer';
            case 'text' :
                return 'ktextRenderer';
            default :
                return '';
        }

        return '';
    }

    /**
     * the alignment of a field: the override alignment of the list field, otherwise by type, with the configured alignment of the type first
     * @param string|null $fieldType the type of the field
     * @param string $fieldID
     * @return string left, center or right
     */
    public function getAlignment(?string $fieldType, string $fieldID): string
    {

        // check if we have a custom SQL function -- then reset the value .. we do  not know how to format
		if($this->reportRunner->queryBuilder->queryArray['root']['kQuery']) //fix 20171128 check if object!
			$listFieldArray = $this->reportRunner->queryBuilder->queryArray['root']['kQuery']->getListFieldEntryByFieldId($fieldID);

        //2013-03-01 maual alignmetn setting rules
        if (!empty($listFieldArray ['overridealignment']) && $listFieldArray ['overridealignment'] != "-")
            return $listFieldArray ['overridealignment'];

        // manage switching of Fieldtypes
        // TODO: this is ugly here but currently required - no better solution available
        if (isset($listFieldArray['sqlfunction']) && $listFieldArray ['sqlfunction'] == 'COUNT')
            $fieldType = 'int';
        if (isset($listFieldArray ['customsqlfunction']) && $listFieldArray ['customsqlfunction'] != '')
            $fieldType = '';
        if (isset($listFieldArray ['valuetype']) && $listFieldArray ['valuetype'] != '-' && $listFieldArray ['valuetype'] != '' && substr($listFieldArray ['valuetype'], 0, 1) == 'P')
            $fieldType = 'percentage';

        // 2012-12-30 properly hande ovverride type
        if (!empty($listFieldArray ['overridetype']) && $listFieldArray ['overridetype'] != "-")
            $fieldType = $listFieldArray ['overridetype'];

        // get XtypeAlignment config if available
        $configXtypeAlignment = "";
        if(isset(SpiceConfig::getInstance()->config['KReports']['getXtypeAlignment'][$fieldType])){
            $configXtypeAlignment = SpiceConfig::getInstance()->config['KReports']['getXtypeAlignment'][$fieldType];
        }

        // process the fieldtypes
        switch ($fieldType) {
            case 'currencyint':
            case 'currency':
            case 'number':
                return ((!empty($configXtypeAlignment) ) ? $configXtypeAlignment : 'right');
            case 'double' :
            case 'float' :
            case 'int' :
            case 'percentage':
                //2013-04-06 type decimal
            case 'decimal':
                return ((!empty($configXtypeAlignment) ) ? $configXtypeAlignment : 'center');
            default :
                return 'left';
        }
    }
}
