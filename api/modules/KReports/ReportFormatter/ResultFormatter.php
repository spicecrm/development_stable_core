<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFormatter;

use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * formats the raw result rows of a report run for the outputs without frontend (CSV, Excel, PDF tables, map legends); the frontend formats the rows it shows itself
 */
class ResultFormatter
{
    /**
     * @param ReportRunner $reportRunner the run whose rows are formatted
     */
    public function __construct(private readonly ReportRunner $reportRunner)
    {
    }

    /**
     * the rows formatted for an output without frontend, each value with the renderer of its field type; fields with custom SQL and the excluded ones keep their value
     * @param array<int, array<string, mixed>> $rows the raw rows of the run
     * @param array $excludeFields the ids of the fields not to format
     * @return array<int, array<string, mixed>>
     */
    public function formatRows(array $rows, array $excludeFields = []): array
    {
        return array_map(fn(array $row): array => $this->formatRow($row, $excludeFields), $rows);
    }

    /**
     * the rows with only their enum and multienum values translated, for an output without frontend that keeps the other values raw; the raw value is kept as <fieldid>_val
     * @param array<int, array<string, mixed>> $rows the raw rows of the run
     * @return array<int, array<string, mixed>>
     */
    public function translateEnums(array $rows): array
    {
        return array_map(fn(array $row): array => $this->translateRowEnums($row), $rows);
    }

    /**
     * formats the values of a row with the renderer of their field type; fields with custom SQL and the excluded ones keep their value
     * @param array $fieldArray the row by field id
     * @param array $excludeFields the ids of the fields not to format
     * @return array
     */
    private function formatRow(array $fieldArray, array $excludeFields): array
    {

        // 2012-03-29 memorize the complete fields ... has issues with the currencies
        $completeFieldArray = $fieldArray;

        $thisRenderer = new FieldRenderer($this->reportRunner, true);

        foreach ($fieldArray as $fieldID => $fieldValue) {
            // get the FieldDetails from the Query
            $fieldDetails = $this->reportRunner->queryBuilder->queryArray['root']['kQuery']->getListFieldEntryByFieldId($fieldID);
            if ($fieldDetails !== false && isset($this->reportRunner->fieldNameMap [$fieldID]) && !in_array($fieldID, $excludeFields) && (!isset($fieldDetails ['customsqlfunction']) || (isset($fieldDetails ['customsqlfunction']) && $fieldDetails ['customsqlfunction'] == ''))) {

                // 2013-05-18 individual rendering removed - handled by the Renderer Object
                $thisFieldRenderer = 'k' . (!empty($fieldDetails['overridetype']) ? $fieldDetails['overridetype'] : $this->reportRunner->fieldNameMap [$fieldID] ['type']) . 'Renderer';
                if (method_exists($thisRenderer, $thisFieldRenderer)) {
                    $fieldValue = $thisRenderer->$thisFieldRenderer($fieldID, $completeFieldArray);
                }
            }

            $returnArray [$fieldID] = $fieldValue;
        }

        return $returnArray;
    }

    /**
     * translates only the enum and multienum values of a row; the raw value is kept as <fieldid>_val
     * @param array $fieldArray the row by field id
     * @return array
     */
    private function translateRowEnums(array $fieldArray): array
    {

        foreach ($fieldArray as $fieldID => $fieldValue) {
            // get the FieldDetails from the Query
            $fieldDetails = $this->reportRunner->queryBuilder->queryArray ['root'] ['kQuery']->getListFieldEntryByFieldId($fieldID);

            if (isset($this->reportRunner->fieldNameMap [$fieldID]) && (!isset($fieldDetails ['customsqlfunction']) || (isset($fieldDetails ['customsqlfunction']) && $fieldDetails ['customsqlfunction'] == ''))) {
                switch ($this->reportRunner->fieldNameMap [$fieldID] ['kreporttype'] ?: $this->reportRunner->fieldNameMap [$fieldID] ['type']) {

                    case 'enum' :
                    case 'radioenum' :
                    case 'dynamicenum' :  //added 2019-02-13 contribution by fibrecrm for SuiteCRM dynamic dropdowns support
                        //2013-03-15 check if we have a group concat then translate the individual values
                        if (in_array($this->reportRunner->fieldNameMap [$fieldID]['sqlFunction'], ['GROUP_CONCAT', 'GROUP_CONASC', 'GROUP_CONDSC'])) {
                            $valArray = explode(',', $fieldValue);
                            $fieldValue = '';
                            foreach ($valArray as $thisValue) {
                                if ($fieldValue != '')
                                    $fieldValue .= ', ';
                                if (trim($thisValue) != '' && isset($this->reportRunner->queryBuilder->queryArray [(isset($fieldArray ['unionid']) ? $fieldArray ['unionid'] : 'root')] ['kQuery']->fieldNameMap [$fieldID] ['fields_name_map_entry'] ['options']))
                                    $fieldValue .= SpiceLanguageManager::getDomainValidationValues($this->reportRunner->queryBuilder->queryArray [(isset($fieldArray ['unionid']) ? $fieldArray ['unionid'] : 'root')] ['kQuery']->fieldNameMap [$fieldID] ['fields_name_map_entry'] ['options']) [trim($thisValue)];
                            }
                        } else {
                            // 2011-03-07 add the orig value for the treeid
                            $returnArray [$fieldID . '_val'] = $fieldValue;
                            // chek if we have a function set
                            if (is_array($this->reportRunner->fieldNameMap[$fieldID]['fields_name_map_entry']['function']) && isset($this->reportRunner->fieldNameMap[$fieldID]['fields_name_map_entry']['function']['include'])) {
                                $fielName = $this->reportRunner->fieldNameMap[$fieldID]['fields_name_map_entry']['function']['include'];
                                require_once ($fielName);
                                $functionName = $this->reportRunner->fieldNameMap[$fieldID]['fields_name_map_entry']['function']['name'];
                                $fieldValue = $functionName(null, $this->reportRunner->fieldNameMap[$fieldID]['fieldname'], $fieldValue);
                            } else {
                                if ($fieldValue != '' && isset($this->reportRunner->queryBuilder->queryArray [(isset($fieldArray ['unionid']) ? $fieldArray ['unionid'] : 'root')] ['kQuery']->fieldNameMap [$fieldID] ['fields_name_map_entry'] ['options']))
                                    $fieldValue = SpiceLanguageManager::getDomainValidationValues($this->reportRunner->queryBuilder->queryArray [(isset($fieldArray ['unionid']) ? $fieldArray ['unionid'] : 'root')] ['kQuery']->fieldNameMap [$fieldID] ['fields_name_map_entry'] ['options']) [$fieldValue];
                            }
                        }

                        if ($fieldValue == '')
                            $fieldValue = $returnArray [$fieldID . '_val'];
                        break;
                    case 'multienum' :

                        $returnArray[$fieldID . '_val'] = $fieldValue;

                        // do not format if we have a function (Count ... etc ... )
                        if (str_contains($fieldValue, '^')) {
                            $fieldArray = preg_split('/\^,\^/', $fieldValue);
                            //bugfix 2010-09-22 if only one value is selected
                            if (is_array($fieldArray) && count($fieldArray) > 1) {
                                $fieldValue = '';
                                foreach ($fieldArray as $thisFieldValue) {
                                    if ($fieldValue != '')
                                        $fieldValue .= ', ';

                                    //bugfix 2010-09-22 trim the prefix since this is starting and ending with
                                    // bug 2011-03-07 fields might have different options if in a join
                                    $fieldValue .= SpiceLanguageManager::getDomainValidationValues($this->reportRunner->queryBuilder->queryArray [(isset($fieldArray ['unionid']) ? $fieldArray ['unionid'] : 'root')] ['kQuery']->fieldNameMap [$fieldID] ['fields_name_map_entry'] ['options']) [trim($thisFieldValue, '^')];
                                }
                            } else {
                                $fieldValue = SpiceLanguageManager::getDomainValidationValues($this->reportRunner->queryBuilder->queryArray [(isset($fieldArray ['unionid']) ? $fieldArray ['unionid'] : 'root')] ['kQuery']->fieldNameMap [$fieldID] ['fields_name_map_entry'] ['options']) [trim($fieldValue, '^')];
                            }
                        }

                        break;
                }
            }

            $returnArray [$fieldID] = $fieldValue;
        }

        return $returnArray;
    }
}
