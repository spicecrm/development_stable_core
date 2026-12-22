<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportRunner;

use DateInterval;
use DateTime;
use SpiceCRM\modules\KReports\ReportQueryBuilder\ReportQuery;
use SpiceCRM\modules\KReports\ReportQueryBuilder\WhereBuilder;

/**
 * adds a row for every period without data to the rows of a report whose column groups a date by a prebuilt date period and has fillemptyperiods set; all other values of such a row stay null
 */
class EmptyPeriodFiller
{
    /**
     * the most days a fill range may span, so a wrong condition cannot build millions of periods
     */
    private const MAX_DAYS = 36600;

    /**
     * @param ReportQuery $query the built query of the report, with its list fields, conditions and prebuilt functions
     */
    public function __construct(private readonly ReportQuery $query)
    {
    }

    /**
     * the list field whose empty periods are filled: grouped by and by a prebuilt date period (a custom function with a phpformat), with fillemptyperiods set; null when the report has none
     * @return array|null
     */
    public function getFillField(): ?array
    {
        foreach ($this->query->listArray ?? [] as $listField) {
            if (($listField['fillemptyperiods'] ?? '') !== 'yes' || ($listField['groupby'] ?? '') !== 'yes') continue;
            if (($this->query->getPrebuiltFunction($listField)['phpformat'] ?? '') !== '') return $listField;
        }
        return null;
    }

    /**
     * the rows with a row for each missing period of the fill range of the field added, sorted by the period in the sort direction of the field
     * @param array<int, array<string, mixed>> $rows the rows as the query returned them
     * @param array $listField the list field from getFillField
     * @return array<int, array<string, mixed>>
     * @throws \Exception when a DateInterval for a month, quarter or year operator cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function fill(array $rows, array $listField): array
    {
        $fieldId = $listField['fieldid'];
        $format = $this->query->getPrebuiltFunction($listField)['phpformat'];
        $foundKeys = array_filter(array_unique(array_column($rows, $fieldId)), fn($key): bool => $key !== null && $key !== '');

        $emptyRow = array_fill_keys(array_keys($rows[0] ?? array_flip(array_column($this->query->listArray, 'fieldid'))), null);
        foreach (array_diff($this->getPeriodKeys($listField, $format, $foundKeys), $foundKeys) as $missingKey) {
            $rows[] = array_merge($emptyRow, [$fieldId => $missingKey]);
        }
        return $this->sortByPeriod($rows, $fieldId, strtolower((string)($listField['sort'] ?? '')) === 'desc');
    }

    /**
     * the keys of all periods of the fill range: the range of the referenced where condition, or from the first to the last found period for a bound it does not set
     * @param array $listField
     * @param string $format the PHP date format of the period key
     * @param string[] $foundKeys the period keys the query returned
     * @return string[]
     * @throws \Exception when a DateInterval for a month, quarter or year operator cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    private function getPeriodKeys(array $listField, string $format, array $foundKeys): array
    {
        [$from, $to] = $this->getRangeFromConditions($listField);
        if ($from !== null && $to !== null) return $this->formatPeriods($from, $to, $format);
        if (empty($foundKeys) && ($from === null || $to === null)) return [];

        # the keys start with the four digit year and sort as text, so the found range is taken by year with a year of margin for week keys and kept between the first and last key
        $years = array_map(fn(string $key): int => (int)substr($key, 0, 4), $foundKeys);
        $candidateFrom = $from ?? new DateTime((min($years) - 1) . '-01-01');
        $candidateTo = $to ?? new DateTime((max($years) + 1) . '-12-31');
        $firstKey = $from === null ? min($foundKeys) : '';
        $lastKey = $to === null ? max($foundKeys) : "\u{10FFFF}";
        return array_values(array_filter($this->formatPeriods($candidateFrom, $candidateTo, $format), fn(string $key): bool => $key >= $firstKey && $key <= $lastKey));
    }

    /**
     * the first and last day of the fill range: of the where condition whose reference the fillrange of the field names, as the run applies it; null for a bound it does not set or without a reference
     * @param array $listField
     * @return array{0: DateTime|null, 1: DateTime|null}
     * @throws \Exception when a DateInterval for a month, quarter or year operator cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    private function getRangeFromConditions(array $listField): array
    {
        $reference = (string)($listField['fillrange'] ?? '');
        if ($reference === '') return [null, null];

        $whereBuilder = new WhereBuilder($this->query);
        $conditionSql = '';
        foreach ($this->query->whereArray ?? [] as $condition) {
            if (($condition['reference'] ?? '') !== $reference || !is_string($condition['operator'] ?? null)) continue;
            $conditionSql .= ' ' . $whereBuilder->buildCondition($condition + ['value' => '', 'valuekey' => '', 'valueto' => '']);
        }
        return $this->getDateBounds($conditionSql);
    }

    /**
     * the lowest and highest date the condition compares with; an exclusive upper bound at midnight, as the date operators build it, ends the day before
     * @param string $conditionSql
     * @return array{0: DateTime|null, 1: DateTime|null}
     * @throws \Exception when a date in the condition is no valid date
     */
    private function getDateBounds(string $conditionSql): array
    {
        preg_match_all("/(<=|>=|<|>|=|BETWEEN|AND)\s*'(\d{4}-\d{2}-\d{2})(?: (\d{2}:\d{2}:\d{2}))?/i", $conditionSql, $matches, PREG_SET_ORDER);
        $from = $to = null;
        foreach ($matches as $match) {
            [, $comparison, $date] = $match;
            $day = new DateTime($date);
            if ($comparison === '<' && ($match[3] ?? '') <= '00:00:00') $day->sub(new DateInterval('P1D'));
            if (!in_array($comparison, ['<', '<='], true) && ($from === null || $day < $from)) $from = clone $day;
            if (!in_array($comparison, ['>', '>='], true) && ($to === null || $day > $to)) $to = $day;
        }
        return [$from, $to];
    }

    /**
     * the distinct period keys of every day from the first to the last day, in their order
     * @param DateTime $from
     * @param DateTime $to
     * @param string $format the PHP date format of the period key, {q} stands for the quarter
     * @return string[]
     */
    private function formatPeriods(DateTime $from, DateTime $to, string $format): array
    {
        $keys = [];
        $day = clone $from;
        for ($count = 0; $day <= $to && $count < self::MAX_DAYS; $count++) {
            $keys[str_replace('{q}', (string)(intdiv((int)$day->format('n') - 1, 3) + 1), $day->format($format))] = true;
            $day->modify('+1 day');
        }
        return array_keys($keys);
    }

    /**
     * the rows sorted by their period key, keeping the order of rows within a period; rows without a period come last
     * @param array<int, array<string, mixed>> $rows
     * @param string $fieldId
     * @param bool $isDescending
     * @return array<int, array<string, mixed>>
     */
    private function sortByPeriod(array $rows, string $fieldId, bool $isDescending): array
    {
        usort($rows, function (array $a, array $b) use ($fieldId, $isDescending): int {
            $keyA = (string)($a[$fieldId] ?? '');
            $keyB = (string)($b[$fieldId] ?? '');
            if ($keyA === '' || $keyB === '') return ($keyA === '') <=> ($keyB === '');
            return $isDescending ? strcmp($keyB, $keyA) : strcmp($keyA, $keyB);
        });
        return $rows;
    }
}
