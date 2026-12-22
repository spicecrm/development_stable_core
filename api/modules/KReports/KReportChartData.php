<?php
/***** SPICE-KREPORTER-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports;

use SpiceCRM\modules\KReports\ReportFormatter\ResultFormat;
use Exception;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * aggregates the rows of a report into the values of a chart: per data series, per value of one dimension or per pair of values of two dimensions
 */
class KReportChartData
{
    /**
     * runs the report and aggregates its rows by the dimensions of the chart; a third dimension is ignored
     * @param ReportRunner $reportRunner the run of the report
     * @param string|int $snapshotId the snapshot the rows are read from, 0 for the current rows
     * @param array{context?: string, parentBean?: string, showEmptyValues?: bool} $chartParams the selection context, the parent record and whether all enum values of the first dimension are shown
     * @param array<int, array{fieldid: string}> $dimensions the fields the rows are grouped by
     * @param array<string, array{fieldid: string, chartfunction?: string}> $dataSeries the fields whose values are aggregated, by field id
     * @param array $addReportParams additional parameters the report is run with
     * @return array{dimensions: array, dataseries: array, chartData: array}
     * @throws Exception
     */
    public function getChartData(ReportRunner $reportRunner, $snapshotId = '0', array $chartParams = [], array $dimensions = [], array $dataSeries = [], array $addReportParams = []): array
    {
        # the chart labels its categories and series on the backend, with the labels of enum values
        $records = $reportRunner->report->getResults($this->getReportParams($chartParams, $addReportParams), (string)$snapshotId, ResultFormat::Translated, $reportRunner);
        $firstDimensionValues = count($dimensions) > 0 && !empty($chartParams['showEmptyValues']) ? $this->getEnumDimensionValues($reportRunner, $dimensions[0]['fieldid']) : [];

        return match (count($dimensions)) {
            0 => $this->aggregateBySeries($reportRunner, $records, $dataSeries),
            1 => $this->aggregateByDimension($records, $dimensions[0], $firstDimensionValues, $dataSeries),
            default => $this->aggregateByTwoDimensions($records, $dimensions[0], $dimensions[1], $firstDimensionValues, $dataSeries)
        };
    }

    /**
     * the parameters the report is run with for a chart: unformatted and without links
     * @param array $chartParams
     * @param array $addReportParams
     * @return array
     */
    private function getReportParams(array $chartParams, array $addReportParams): array
    {
        $reportParams = $addReportParams;
        if (!empty($chartParams['context'])) $reportParams['context'] = $chartParams['context'];
        if (!empty($chartParams['parentBean'])) $reportParams['parentbean'] = $chartParams['parentBean'];
        return $reportParams;
    }

    /**
     * all values of an enum field as dimension values, so values without rows are shown too; empty for other fields
     * @param ReportRunner $reportRunner
     * @param string $fieldId
     * @return array<string, string>
     */
    private function getEnumDimensionValues(ReportRunner $reportRunner, string $fieldId): array
    {
        $enumValues = $reportRunner->getEnumValues($fieldId);
        return is_array($enumValues) ? array_combine($enumValues, $enumValues) : [];
    }

    /**
     * without a dimension: one value per data series, the data series becoming the values of a dimension of their own
     * @param ReportRunner $reportRunner
     * @param array $records
     * @param array $dataSeries
     * @return array{dimensions: array, dataseries: array, chartData: array}
     */
    private function aggregateBySeries(ReportRunner $reportRunner, array $records, array $dataSeries): array
    {
        $seriesNames = [];
        $chartData = [];
        foreach ($dataSeries as $series) {
            $fieldId = $series['fieldid'];
            $seriesNames[$fieldId] = $reportRunner->report->getListFieldsById()[$fieldId]['name'] ?? $fieldId;

            $value = null;
            foreach ($records as $record) {
                $value = $this->aggregate($value, $record[$fieldId] ?? null, $series['chartfunction'] ?? '-');
            }
            $chartData[$fieldId] = ['value' => $this->finalize($value ?? 0, $series['chartfunction'] ?? '-', count($records))];
        }

        return [
            'dimensions' => [['values' => $seriesNames, 'fieldid' => 'multivalues']],
            'dataseries' => ['value' => ['fieldid' => 'value', 'name' => 'value']],
            'chartData' => $chartData
        ];
    }

    /**
     * one dimension: one value per data series and dimension value
     * @param array $records
     * @param array{fieldid: string} $dimension
     * @param array<string, string> $dimensionValues the values shown even without rows
     * @param array $dataSeries
     * @return array{dimensions: array, dataseries: array, chartData: array}
     */
    private function aggregateByDimension(array $records, array $dimension, array $dimensionValues, array $dataSeries): array
    {
        $chartData = [];
        $recordCounts = [];
        foreach ($records as $record) {
            $key = $record[$dimension['fieldid']];
            $dimensionValues[$key] ??= $key;
            $recordCounts[$key] = ($recordCounts[$key] ?? 0) + 1;
            foreach ($dataSeries as $series) {
                $fieldId = $series['fieldid'];
                $chartData[$key][$fieldId] = $this->aggregate($chartData[$key][$fieldId] ?? null, $record[$fieldId] ?? null, $series['chartfunction'] ?? '-');
            }
        }

        $cumulatedSums = [];
        $result = [];
        foreach (array_keys($dimensionValues) as $key) {
            foreach ($dataSeries as $series) {
                $fieldId = $series['fieldid'];
                $result[$key][$fieldId] = $this->finalize($chartData[$key][$fieldId] ?? 0, $series['chartfunction'] ?? '-', $recordCounts[$key] ?? 0, $cumulatedSums[$fieldId]);
            }
        }

        return [
            'dimensions' => [$dimension + ['values' => $dimensionValues]],
            'dataseries' => $dataSeries,
            'chartData' => $result
        ];
    }

    /**
     * two dimensions: one value per pair of dimension values, the values of the second dimension becoming the data series; the data series are added up into that value
     * @param array $records
     * @param array{fieldid: string} $firstDimension
     * @param array{fieldid: string} $secondDimension
     * @param array<string, string> $firstValues the values of the first dimension shown even without rows
     * @param array $dataSeries
     * @return array{dimensions: array, dataseries: array, chartData: array}
     */
    private function aggregateByTwoDimensions(array $records, array $firstDimension, array $secondDimension, array $firstValues, array $dataSeries): array
    {
        $lastSeries = end($dataSeries);
        $chartFunction = $lastSeries ? ($lastSeries['chartfunction'] ?? '-') : '-';
        $secondValues = [];
        $chartData = [];
        $recordCounts = [];
        foreach ($records as $record) {
            $firstKey = $record[$firstDimension['fieldid']];
            $secondKey = $record[$secondDimension['fieldid']];
            $firstValues[$firstKey] ??= $firstKey;
            $secondValues[$secondKey] ??= $secondKey;
            $recordCounts[$firstKey][$secondKey] = ($recordCounts[$firstKey][$secondKey] ?? 0) + 1;

            # without a data series the rows are counted
            if (empty($dataSeries)) $chartData[$firstKey][$secondKey] = $this->aggregate($chartData[$firstKey][$secondKey] ?? null, 1, 'COUNT');
            foreach ($dataSeries as $series) {
                $chartData[$firstKey][$secondKey] = $this->aggregate($chartData[$firstKey][$secondKey] ?? null, $record[$series['fieldid']] ?? null, $series['chartfunction'] ?? '-');
            }
        }

        $cumulatedSums = [];
        $result = [];
        foreach (array_keys($firstValues) as $firstKey) {
            foreach (array_keys($secondValues) as $secondKey) {
                $result[$firstKey][$secondKey] = $this->finalize($chartData[$firstKey][$secondKey] ?? 0, $chartFunction, $recordCounts[$firstKey][$secondKey] ?? 0, $cumulatedSums[$secondKey]);
            }
        }

        $firstSeries = reset($dataSeries);
        $seriesFieldId = $firstSeries ? $firstSeries['fieldid'] : null;
        $seriesBySecondValue = [];
        foreach ($secondValues as $key => $value) {
            $seriesBySecondValue[$key] = ['fieldid' => $key, 'dimfieldid' => $seriesFieldId, 'name' => $value];
        }

        return [
            'dimensions' => [$firstDimension + ['values' => $firstValues]],
            'dataseries' => $seriesBySecondValue,
            'chartData' => $result
        ];
    }

    /**
     * adds the value of a row to an aggregated value: MAX and MIN keep the largest or smallest, COUNT counts and the other functions add up; a value that is not a number is counted, a null value, e.g. of a filled empty period, adds nothing
     * @param int|float|null $aggregated the value so far, null before the first row
     * @param mixed $value the value of the row
     * @param string $chartFunction
     * @return int|float|null
     */
    private function aggregate(int|float|null $aggregated, mixed $value, string $chartFunction): int|float|null
    {
        if ($value === null) return $aggregated;
        if (!is_numeric($value) || $chartFunction == 'COUNT') return ($aggregated ?? 0) + 1;

        return match ($chartFunction) {
            'MAX' => $aggregated === null ? (float)$value : max($aggregated, (float)$value),
            'MIN' => $aggregated === null ? (float)$value : min($aggregated, (float)$value),
            default => ($aggregated ?? 0) + $value
        };
    }

    /**
     * the value as the chart shows it: AVG divides the sum by the number of rows, CUMSUM adds the sums of the values before
     * @param int|float $value the aggregated value
     * @param string $chartFunction
     * @param int $recordCount the number of rows the value was aggregated from
     * @param int|float|null $cumulatedSum the running sum of a CUMSUM series, updated
     * @return int|float
     */
    private function finalize(int|float $value, string $chartFunction, int $recordCount, int|float|null &$cumulatedSum = null): int|float
    {
        return match ($chartFunction) {
            'AVG' => $recordCount > 0 ? $value / $recordCount : 0,
            'CUMSUM' => $cumulatedSum = ($cumulatedSum ?? 0) + $value,
            default => $value
        };
    }
}
