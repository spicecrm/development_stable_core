<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Plugins\Integration\kcsvexport;

use SpiceCRM\modules\KReports\ReportFormatter\ResultFormat;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguagesRESTHandler;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;


/**
 * exports the rows of a report as CSV
 */
class KCsvExportWriter
{
    /**
     * runs the report and builds its CSV: the where conditions, the header with the translated field labels and the rows, with the delimiter and charset of the user
     * @param ReportRunner $reportRunner
     * @param array|string $dynamicolsOverride the columns as the user arranged them in the viewer (hidden, width, sequence, sort)
     * @param SpiceBean|null $parentbean the record the report runs for
     * @return string
     * @throws \Exception when a date interval condition cannot be built
     */
    public static function build(ReportRunner $reportRunner, $dynamicolsOverride = '', $parentbean = null): string
    {
        $current_language = SpiceLanguageManager::getCurrentLanguage();

        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $header = '';
        $rows = '';

        // SPICEUI-325 fallback delimiter when user pref is not set
        $export_delimiter = (!empty($current_user->getPreference('export_delimiter')) ? $current_user->getPreference('export_delimiter') : (SpiceConfig::getInstance()->config['export_delimiter'] ?: ";"));

        $reportParams = [];
        if ($dynamicolsOverride != '') {
            if(!is_array($dynamicolsOverride))
                $dynamicolsOverride = json_decode(html_entity_decode($dynamicolsOverride), true);
            foreach ($dynamicolsOverride as $thisOverrideKey => $thisOverrideEntry) {
                if (!empty($thisOverrideEntry['sortState'])) {
                    $reportParams['sortseq'] = $thisOverrideEntry['sortState'];
                    $reportParams['sortid'] = $thisOverrideEntry['dataIndex'];
                }
            }
        }

        // set a parentbean if we have one
        if($parentbean) $reportParams['parentbean'] = $parentbean;

        # a CSV file has no frontend, its values are formatted here
        $results = $reportRunner->report->getResults($reportParams, '0', ResultFormat::Formatted, reportRunner: $reportRunner);
        //handel the selection parameters for Excel
        $selParam = '';
        $whereSelectionArray = $reportRunner->queryBuilder->getWhereArray();
        foreach ($whereSelectionArray as $thisArrayEntry) {
            $selParam .= $thisArrayEntry['name'] . '/' . $thisArrayEntry['operator'] . '/' . $thisArrayEntry['value'];
            $selParam .= "\n";
        }

        $arrayList = $reportRunner->report->getListFields();

        //see if we have dynamic cols in the Request ...
        $dynamicolsOverrid = [];
        if ($dynamicolsOverride != '') {
            $dynamicolsOverride = json_decode(html_entity_decode($dynamicolsOverride, ENT_QUOTES, 'UTF-8'), true);
            $overrideMap = [];
            foreach ($dynamicolsOverride as $thisOverrideKey => $thisOverrideEntry) {
                $overrideMap[$thisOverrideEntry['dataIndex']] = $thisOverrideKey;
            }

            //loop over the listfields
            for ($i = 0; $i < count($arrayList); $i++) {
                if (isset($overrideMap[$arrayList[$i]['fieldid']])) {
                    // set the display flag
                    if ($dynamicolsOverride[$overrideMap[$arrayList[$i]['fieldid']]]['isHidden'] == 'true')
                        $arrayList[$i]['display'] = 'no';
                    else
                        $arrayList[$i]['display'] = 'yes';

                    // set the width
                    $arrayList[$i]['width'] = $dynamicolsOverride[$overrideMap[$arrayList[$i]['fieldid']]]['width'];

                    // set the sequence
                    $arrayList[$i]['sequence'] = $dynamicolsOverride[$overrideMap[$arrayList[$i]['fieldid']]]['sequence'];
                }
            }

            // resort the array
            usort($arrayList, fn(array $first, array $second): int => (int)$first['sequence'] - (int)$second['sequence']);
        }

        $fieldArray = [];
        $fieldIdArray = [];
        foreach ($arrayList as $thisList) {
            if ($thisList['display'] == 'yes') {
                $fieldArray[] = ['label' => mb_convert_encoding($thisList['name'], 'ISO-8859-1', 'UTF-8') , 'width' => (isset($thisList['width']) && $thisList ['width']!= '' && $thisList['width'] != '0') ? $thisList['width'] : '100', 'display' => $thisList['display']];
                $fieldIdArray[] = $thisList['fieldid'];
            }
        }

        $spiceLanguageHandler = new SpiceLanguagesRESTHandler();
        if (count($results) > 0) {
            foreach ($results as $record) {
                $getHeader = ($header == '') ? true : false;
                foreach ($record as $key => $value) {

                    $arrayIndex = array_search($key, $fieldIdArray);
                    if (array_search($key, $fieldIdArray) !== false) {
                        if ($getHeader) {
                            foreach ($arrayList as $fieldId => $fieldArray)
                                if ($fieldArray['fieldid'] == $key){
                                    $translation = $spiceLanguageHandler->getTranslationLabelDataByName($fieldArray['name'], $current_language);
                                    # $header .= '"' .iconv("UTF-8", $current_user->getPreference('default_export_charset'), $translation) . '"' . $export_delimiter;
                                    if($current_user->getPreference('export_charset')) {
                                        $header .= '"' . iconv("UTF-8", $current_user->getPreference('export_charset'), $translation) . '"' . $export_delimiter;
                                    } else {
                                        $header .= '"' .  $translation . '"' . $export_delimiter;
                                    }
                                }
                        }

                        # $rows .= '"' . iconv("UTF-8", $current_user->getPreference('default_export_charset') . '//IGNORE', preg_replace(['/"/'], ['""'], strip_tags(html_entity_decode($value, ENT_QUOTES)))) . '"' . $export_delimiter;
                        $rows .= '"' . iconv("UTF-8", $current_user->getPreference('export_charset') . '//IGNORE', preg_replace(['/"/'], ['""'], strip_tags(html_entity_decode($value, ENT_QUOTES)))) . '"' . $export_delimiter;
                    }
                }
                if ($getHeader)
                    $header .= "\n";
                $rows .= "\n";
            }
        }

        return $selParam . $header . $rows;
    }
}
