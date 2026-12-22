<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Ai;

use SpiceCRM\modules\KReports\ReportFormula\CustomFunction\KReportSqlGuard;
use SpiceCRM\modules\KReports\KReport;
use SpiceCRM\modules\KReports\Plugins\Visualization\spicecharts\KSpiceChart;
use SpiceCRM\includes\ErrorHandlers\Exception;

/**
 * converts a report between its bean and the definition shape the report agents generate
 */
class DefinitionMapper
{
    /**
     * applies an AI-generated report definition onto a (new or existing) KReports bean
     * @param $bean
     * @param object $result
     * @return void
     */
    public function applyToBean($bean, object $result): void
    {
        $bean->name = $result->name ?: 'AI generated report';
        $bean->description = $result->description ?? null;
        if (isset($result->category_id)) $bean->category_id = $result->category_id ?: null;
        $bean->report_module = $result->report_module;
        $bean->report_status = '1';
        $bean->report_type = $result->report_type ?: 'standard';
        $bean->listtype = $result->listtype ?: 'standard';
        $bean->listfields = json_encode(array_map(fn($listField): object => $this->encodeFormula((object)$listField), (array)($result->listfields ?? [])));
        $bean->union_modules = json_encode($result->union_modules ?? []);
        $bean->unionlistfields = json_encode($result->unionlistfields ?? []);
        $bean->wheregroups = json_encode($result->wheregroups ?? []);
        $bean->whereconditions = json_encode($result->whereconditions ?? []);
        $bean->integration_params = json_encode($result->integration_params ?? (object)[]);
        $bean->presentation_params = json_encode($result->presentation_params ?? (object)[]);
        $bean->visualization_params = json_encode($this->visualizationParamsFromPromptShape($result->visualization_params ?? null));
    }

    /**
     * extracts the current report definition from a KReports bean, in the same shape the AI
     * is asked to return, to use as context for a modification request
     * @param $bean
     * @return object
     */
    public function extractFromBean($bean): object
    {
        return (object)[
            'name' => $bean->name,
            'description' => $bean->description,
            'category_id' => $bean->category_id ?: '',
            'report_module' => $bean->report_module,
            'report_type' => $bean->report_type,
            'listtype' => $bean->listtype,
            'listfields' => array_map(fn($listField): object => $this->decodeFormula((object)$listField), (array)(json_decode($bean->listfields ?: '[]') ?: [])),
            'union_modules' => json_decode($bean->union_modules ?: '[]') ?: [],
            'unionlistfields' => json_decode($bean->unionlistfields ?: '[]') ?: [],
            'wheregroups' => json_decode($bean->wheregroups ?: '[]'),
            'whereconditions' => json_decode($bean->whereconditions ?: '[]'),
            'integration_params' => json_decode($bean->integration_params ?: '{}'),
            'presentation_params' => json_decode($bean->presentation_params ?: '{}'),
            'visualization_params' => $this->visualizationParamsToPromptShape(json_decode($bean->visualization_params ?: '{}')),
        ];
    }

    /**
     * serializes a KReports bean for an API response, decoding its JSON-stored fields so the
     * frontend receives real objects/arrays rather than JSON-encoded strings - needed so the
     * response can be used directly to refresh an open report view
     * @param $bean
     * @return array
     */
    public function serialize($bean): array
    {
        $data = $bean->getBeanDataArray();

        foreach (['union_modules', 'reportoptions', 'presentation_params', 'visualization_params', 'integration_params', 'wheregroups', 'whereconditions', 'listfields', 'unionlistfields'] as $jsonField) {
            if (isset($data[$jsonField]) && is_string($data[$jsonField])) {
                $data[$jsonField] = json_decode($data[$jsonField]);
            }
        }

        return $data;
    }

    /**
     * decodes a report definition written by a report agent, tolerating a code fence or commentary around the json
     * @param string $definition
     * @return object
     * @throws Exception when the text holds no json object
     */
    public function decode(string $definition): object
    {
        # agents like to wrap the json in a code fence or a sentence of commentary
        $start = strpos($definition, '{');
        $end = strrpos($definition, '}');
        $result = $start === false || $end === false ? null : json_decode(substr($definition, $start, $end - $start + 1));

        if (!is_object($result)) {
            throw new Exception('The report definition of the agent could not be read: ' . json_last_error_msg());
        }

        return $result;
    }

    /**
     * converts the stored visualization_params shape (keyed "1".."N" per chart panel, plus
     * top-level "layout"/"chartheight") into the flat {layout, chartheight, charts:[]} shape
     * the AI is given/asked for, so a modification request has a clean chart list to work from
     * @param mixed $decoded
     * @return object
     */
    private function visualizationParamsToPromptShape($decoded): object
    {
        $decoded = (array)($decoded ?: []);
        $charts = [];

        foreach ($decoded as $key => $entry) {
            if (!is_numeric($key)) continue;

            $entry = (object)$entry;
            $chart = $this->spiceChartParams($entry);
            if ($chart === null) continue;

            $dimensions = (object)($chart->dimensions ?? []);

            $charts[] = (object)[
                'panel' => (int)$key,
                'title' => $chart->title ?? '',
                'type' => $chart->type ?? '',
                'dataseries' => array_map(fn($d) => (object)[
                    'fieldid' => $d->fieldid ?? '',
                    'name' => $d->name ?? '',
                    'chartfunction' => $d->chartfunction ?: '-',
                    'meaning' => $d->meaning ?: 'value',
                    'axis' => $d->axis ?? '',
                    'renderer' => $d->renderer ?? '',
                ], (array)($chart->dataseries ?? [])),
                'options' => (object)($chart->options ?? []),
                'context' => $chart->context ?? '',
                'legend' => $chart->legend ?? 'bottom',
                'funnelshare' => $chart->funnelshare ?? 'first',
                'waterfall' => $chart->waterfall ?? 'none',
                'dimensions' => (object)[
                    'dimension1' => $dimensions->dimension1 ?? null,
                    'dimension2' => $dimensions->dimension2 ?? null,
                    'dimension3' => $dimensions->dimension3 ?? null,
                ],
            ];
        }

        usort($charts, fn($a, $b) => $a->panel <=> $b->panel);

        return (object)[
            'layout' => $decoded['layout'] ?? '1x1',
            'chartheight' => $decoded['chartheight'] ?? 400,
            'charts' => $charts,
        ];
    }

    /**
     * returns the spice chart of a chart panel; null for a panel of another plugin
     * @param object $entry the chart panel as stored in the visualization params
     * @return object|null
     */
    private function spiceChartParams(object $entry): ?object
    {
        return ($entry->plugin ?? '') == 'spicecharts' ? (object)($entry->spicecharts ?? []) : null;
    }

    /**
     * converts the AI's {layout, chartheight, charts:[]} shape back into the real
     * visualization_params storage shape (keyed "1".."N" per chart panel, plus top-level
     * "layout"/"chartheight"), auto-generating the internal uid/dims/plugin bookkeeping the
     * AI isn't asked to invent; returns an empty object when no charts are wanted
     * @param mixed $promptShape
     * @return object
     */
    private function visualizationParamsFromPromptShape($promptShape): object
    {
        $promptShape = (object)($promptShape ?: []);
        $charts = $promptShape->charts ?? [];

        if (empty($charts)) {
            return (object)[];
        }

        $result = [
            'layout' => $promptShape->layout ?: '1x1',
            'chartheight' => $promptShape->chartheight ?: 400,
        ];

        foreach ($charts as $index => $chart) {
            $chart = (object)$chart;
            $panel = (string)($chart->panel ?? ($index + 1));
            $dimensions = (object)($chart->dimensions ?? []);
            $dataSeries = (array)($chart->dataseries ?? []);

            $result[$panel] = [
                'plugin' => 'spicecharts',
                'spicecharts' => [
                    'uid' => 'k' . bin2hex(random_bytes(16)),
                    'title' => $chart->title ?? '',
                    'dims' => KSpiceChart::dimensionSetting(['dimension1' => $dimensions->dimension1 ?? null, 'dimension2' => $dimensions->dimension2 ?? null, 'dimension3' => $dimensions->dimension3 ?? null], count($dataSeries)),
                    'type' => $chart->type ?: 'Column',
                    'dataseries' => array_map(fn($d) => [
                        'fieldid' => $d->fieldid ?? '',
                        'name' => $d->name ?? '',
                        'chartfunction' => $d->chartfunction ?: '-',
                        'meaning' => $d->meaning ?: 'value',
                        'axis' => $d->axis ?? '',
                        'renderer' => $d->renderer ?? '',
                    ], $dataSeries),
                    'options' => (object)($chart->options ?? []),
                    'context' => $chart->context ?? '',
                    'legend' => $chart->legend ?: 'bottom',
                    'funnelshare' => $chart->funnelshare ?? 'first',
                    'waterfall' => $chart->waterfall ?? 'none',
                    'dimensions' => [
                        'dimension1' => $dimensions->dimension1 ?? null,
                        'dimension2' => $dimensions->dimension2 ?? null,
                        'dimension3' => $dimensions->dimension3 ?? null,
                    ],
                ],
            ];
        }

        return (object)$result;
    }

    /**
     * stores the plain formula and custom function the AI wrote the way the report designer does, base64 of the url encoded text, and the sort in lower case
     * @param object $listField
     * @return object
     */
    private function encodeFormula(object $listField): object
    {
        # a copy, the caller's definition is mapped more than once (preview, then save)
        $listField = clone $listField;
        if (!empty($listField->formulavalue)) $listField->formulavalue = base64_encode(rawurlencode((string)$listField->formulavalue));
        if (!empty($listField->customsqlfunction)) $listField->customsqlfunction = base64_encode(rawurlencode((string)$listField->customsqlfunction));
        if (is_string($listField->sort ?? null)) $listField->sort = strtolower($listField->sort);
        return $listField;
    }

    /**
     * the formula and custom function of a stored list field as plain text for the AI
     * @param object $listField
     * @return object
     */
    private function decodeFormula(object $listField): object
    {
        # a copy, the caller's definition is mapped more than once (preview, then save)
        $listField = clone $listField;
        if (!empty($listField->formulavalue)) $listField->formulavalue = KReport::decodeFormula(['formulavalue' => (string)$listField->formulavalue]) ?? '';
        if (!empty($listField->customsqlfunction)) $listField->customsqlfunction = KReportSqlGuard::decodeCustomSql((string)$listField->customsqlfunction);
        return $listField;
    }
}
