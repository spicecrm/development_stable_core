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

namespace SpiceCRM\modules\KReports\Plugins\prototypes;

use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\modules\KReports\interfaces\VisualizationInterface;

/**
 * base of the visualizations: renders no placeholder by default and resolves the colors of dimension values
 */
abstract class KReportVisualizationPlugin implements VisualizationInterface
{
    /**
     * the item renders no placeholder while its data is loading
     * @param ReportRunner $reportRunner
     * @param array $thisParams
     * @return array|null
     */
    public function getItemSettings($reportRunner, $thisParams): ?array
    {
        return null;
    }

    /**
     * returns the color each value of the main dimension is given by its category tree node or by the value of the field's
     * domain validation, keyed by the dimension value as the chart data delivers it; empty when no value has a color of its own
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $dimensions the dimensions of the chart, the first one is the main dimension
     * @param array $dimensionIds the values of the main dimension as the chart data delivers them
     * @return array<string, string|null>
     * @throws Exception
     */
    protected function getDimensionValueColors($reportRunner, array $dimensions, array $dimensionIds): array
    {
        $fieldId = $dimensions[0]['fieldid'] ?? null;
        $module = $fieldId ? $reportRunner->getFieldModuleById($fieldId) : null;
        $fieldName = $fieldId ? $reportRunner->getFieldNameById($fieldId) : null;
        if (empty($module) || empty($fieldName)) return [];

        $validationColors = $this->getValidationValueColors($module, $fieldName);

        $colors = [];
        foreach ($dimensionIds as $dimensionId) {
            $colors[$dimensionId] = \SpiceCRM\includes\utils\SpiceUtils::getCategoryTreeNodeColor($dimensionId, $module, $fieldName) ?: ($validationColors[$dimensionId] ?? null);
        }

        return array_filter($colors) ? $colors : [];
    }

    /**
     * returns the color of each series of a chart with a second dimension, whose values become the series; null for a chart with a single dimension
     * @param ReportRunner $reportRunner the run of the report the chart belongs to
     * @param array $dimensions the dimensions of the chart as configured
     * @param array $seriesIds the series as the chart data delivers them, the values of the second dimension
     * @return array<string, string|null>|null
     * @throws Exception
     */
    protected function getSecondDimensionColors($reportRunner, array $dimensions, array $seriesIds): ?array
    {
        if (count($dimensions) < 2) return null;

        return $this->getDimensionValueColors($reportRunner, [$dimensions[1]], $seriesIds);
    }

    /**
     * sorts the series of a chart with a second dimension, which arrive in the order the report meets their values, into
     * the natural order of these values with the empty value last
     * @param array<string|int, array> $dataSeries the series as the chart data delivers them, keyed by the value of the second dimension
     * @return array<string|int, array>
     */
    protected function sortSecondDimensionSeries(array $dataSeries): array
    {
        uksort($dataSeries, fn($one, $other) => ((string)$one === '') <=> ((string)$other === '') ?: strnatcasecmp((string)$one, (string)$other));

        return $dataSeries;
    }

    /**
     * returns the colors the domain validation of a field defines, keyed by value and by the label the report shows for it,
     * empty when the field has no domain validation or it defines no colors; this covers enums as well as e.g. a heat score
     * @param string $module
     * @param string $fieldName
     * @return array<string, string>
     * @throws Exception
     */
    protected function getValidationValueColors(string $module, string $fieldName): array
    {
        $seed = \SpiceCRM\includes\SpiceBeans\BeanFactory::newBean($module);
        $fieldDef = $seed->field_defs[$fieldName] ?? [];
        if (empty($fieldDef['options'])) return [];

        $validation = \SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomainValidations::getInstance()->domainValidationsWithValues[$fieldDef['options']] ?? [];

        $colors = [];
        foreach ($validation['validationvalues'] ?? [] as $value => $validationValue) {
            if (empty($validationValue['color'])) continue;

            $colors[$value] = $validationValue['color'];

            # the report delivers an enum dimension already translated, so the value is also found under its label
            $label = SpiceLanguageManager::getDomainValidationValues($fieldDef['options'])[$value] ?? null;
            if (!empty($label)) $colors[$label] = $validationValue['color'];
        }

        return $colors;
    }

    /**
     * gives the entries without a color the colors of the scheme, in order and before the ones already taken; a list without
     * any color is returned as it is so the chart keeps coloring it by the scheme
     * @param array<int|string, string|null> $colors
     * @param string[] $schemeColors
     * @return array<int|string, string|null>
     */
    protected function fillMissingColors(array $colors, array $schemeColors): array
    {
        $usedColors = array_map('strtolower', array_filter($colors));
        if (empty($usedColors) || empty($schemeColors)) return $colors;

        $freeColors = array_values(array_filter($schemeColors, fn($color) => !in_array(strtolower($color), $usedColors)));
        $fillColors = $freeColors ?: array_values($schemeColors);

        $fillIndex = 0;
        foreach ($colors as &$color) {
            if (empty($color)) $color = $fillColors[$fillIndex++ % count($fillColors)];
        }
        unset($color);

        return $colors;
    }
}

