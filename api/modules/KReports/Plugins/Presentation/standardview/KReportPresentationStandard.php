<?php
/* * *******************************************************************************
* This file is part of KReporter. KReporter is an enhancement developed
* by SpiceCRM Flexco. All rights are (c) 2016 by SpiceCRM Flexco.
*
* This Version of the KReporter is licensed software and may only be used in
* alignment with the License Agreement received with this Software.
* This Software is copyrighted and may not be further distributed without
* witten consent of SpiceCRM Flexco.
*
* You can contact us at info@kreporter.org
******************************************************************************* */

namespace SpiceCRM\modules\KReports\Plugins\Presentation\standardview;

use SpiceCRM\modules\KReports\Plugins\prototypes\KReportPresentationPlugin;
use SpiceCRM\modules\KReports\interfaces\AiCapabilityInterface;


class KReportPresentationStandard extends KReportPresentationPlugin implements AiCapabilityInterface {
    /**
     * standard: the standard list
     * @return string
     */
    public static function getId(): string
    {
        return 'standard';
    }

    /**
     * tells the report agent when to use the presentation and how to configure it
     * @return array{area: string, instructions: string, available?: array}
     */
    public function getAiCapability(): array
    {
        return [
            'area' => 'listtype, presentation_params',
            'instructions' => 'A plain list of the records, the default when the request asks for no other presentation. Set listtype "standard" and presentation_params {"plugin": "standard", "pluginData": {"standardViewProperties": {"processCount": "Synchronous", "listEntries": 25}}}; listEntries is the page size.',
        ];
    }


   public function buildFieldArray($reportRunner) {

      // build the Field List for the JSON Reader
      $arrayList = $reportRunner->report->getListFields();
      $fieldArray = '[';

      foreach ($arrayList as $thisList) {
         if ($fieldArray != '[')
            $fieldArray .= ',';
         $fieldArray .= '{name : \'' . trim($thisList['fieldid'], ':') . '\'}';
         
         // see if we nee to add a field for the currency_id to the store 2010-12-25 
         // change to check if set to avoid php notice
         if ((isset($reportRunner->fieldNameMap[$thisList['fieldid']]['fields_name_map_entry']['type']) && $reportRunner->fieldNameMap[$thisList['fieldid']]['fields_name_map_entry']['type'] == 'currency') || (isset($reportRunner->fieldNameMap[$thisList['fieldid']]['fields_name_map_entry']['kreporttype']) && $reportRunner->fieldNameMap[$thisList['fieldid']]['fields_name_map_entry']['kreporttype'] == 'currency'))
            $fieldArray .= ',{name : \'' . trim($thisList['fieldid'], ':') . '_curid\'}';
      }

      $fieldArray .= "]";

      return $fieldArray;
   }

   public function buildColumnArray($reportRunner) {
      $arrayList = $reportRunner->report->getListFields();
      $columnArray = [];
      foreach ($arrayList as $thisList) {
         if ($thisList['display'] != 'hid') {
            $thisFieldType = ($thisList['overridetype'] == '' ? $reportRunner->getFieldTypeById($thisList['fieldid']) : $thisList['overridetype']);
            $thisColumn = [
                //2013-03-05 html entities to support special chars in Text
                //2013-04-19 added UTF-8 support
                'text' => htmlentities($thisList['name'], ENT_QUOTES, 'UTF-8'),
                'width' => ((isset($thisList['width']) && $thisList['width'] != '' && $thisList['width'] != '0') ? $thisList['width'] : '150'),
                'sortable' => ($thisList['sort'] != '' && $thisList['sort'] != '-' ? true : false),
                'dataIndex' => trim($thisList['fieldid'], ':') ,
                'hidden' => ($thisList['display'] != 'yes' ? true : false),
                'renderer' => 'renderField',
                'align' => $reportRunner->fieldTypes()->getAlignment($thisFieldType, $thisList['fieldid'])
            ];

            // see if we have renderer we need to process
            
            $renderer = $reportRunner->fieldTypes()->getRenderer($reportRunner->getFieldTypeById($thisList['fieldid']), $thisList['fieldid']);            
            if ($renderer != '')
               $thisColumn['fieldrenderer'] = $renderer;
            //2012-12-01 add default renderer for buuilding links
            else
               $thisColumn['fieldrenderer'] = "fieldRenderer";

            // see if we have alignment we need to process
            $alignment = $reportRunner->fieldTypes()->getAlignment($reportRunner->getFieldTypeById($thisList['fieldid']), $thisList['fieldid']);
            if ($alignment != '')
               $thisColumn['align'] = $alignment;

            // pass back the column Array
            $columnArray[] = $thisColumn;
         }
      }
      return $columnArray;
   }

   public function getPresentationMetaData($reportRunner){
       return [
           'gridColumns' => $this->buildColumnArray($reportRunner)
       ];
   }
}
