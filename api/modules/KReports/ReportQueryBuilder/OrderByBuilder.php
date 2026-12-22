<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;

/**
 * builds the ORDER BY clause of a report query from the sort settings of its list fields or a requested sort
 */
class OrderByBuilder
{
    /**
     * the query this builder works on
     */
    private ReportQuery $query;

    /**
     * keeps the query to build
     * @param ReportQuery $query
     */
    public function __construct(ReportQuery $query)
    {
        $this->query = $query;
    }

    /**
     * whether the requested sort names a field of the report and a direction
     * @return bool
     */
    private function isValidSortOverride(): bool
    {
        if (empty($this->query->sortOverride) || !is_scalar($this->query->sortOverride['sortid']) || !is_string($this->query->sortOverride['sortseq'])) {
            return false;
        }
        if (!in_array(strtoupper($this->query->sortOverride['sortseq']), ['ASC', 'DESC'], true)) return false;
        return in_array((string)$this->query->sortOverride['sortid'], array_map('strval', array_column($this->query->listArray, 'fieldid')), true);
    }

    /**
     * builds the ORDER BY clause: a requested sort comes first, then the sorts set on the list fields by their sort sequence; an enum field with a domain validation is sorted by the sequence of its values in the validation instead of the values themselves
     * @return void
     */
    public function build(): void
    {
        $this->query->orderbyString = '';
        if (!is_array($this->query->listArray)) return;

        if ($this->query->sortList !== null) {
            $sorts = $this->getRequestedSorts();
            if (count($sorts) > 0) $this->query->orderbyString = 'ORDER BY ' . implode(', ', $sorts);
            return;
        }

        $overrideFieldId = $this->isValidSortOverride() ? (string)$this->query->sortOverride['sortid'] : null;
        $sortArray = $this->getListFieldSorts($overrideFieldId);

        # the sort priority orders the fields
        ksort($sortArray);
        $sorts = count($sortArray) > 0 ? array_merge(...array_values($sortArray)) : [];
        if ($overrideFieldId !== null) array_unshift($sorts, $this->getOverrideSort($overrideFieldId));

        if (count($sorts) > 0) $this->query->orderbyString = 'ORDER BY ' . implode(', ', $sorts);
    }

    /**
     * the sorts the user set in the list in their sequence; entries naming no field of the report or no direction are skipped
     * @return string[]
     */
    private function getRequestedSorts(): array
    {
        $fieldIds = array_map('strval', array_column($this->query->listArray, 'fieldid'));
        $sorts = [];
        foreach ($this->query->sortList as $sort) {
            $direction = strtoupper((string)($sort['sortseq'] ?? ''));
            $fieldId = (string)($sort['sortid'] ?? '');
            if (!in_array($direction, ['ASC', 'DESC'], true) || !in_array($fieldId, $fieldIds, true)) continue;
            $sorts[] = $this->getOverrideSort($fieldId, $direction);
        }
        return array_values(array_unique($sorts));
    }

    /**
     * the sort the request asks for on one column of the list
     * @param string $fieldId
     * @param string|null $direction ASC or DESC, the direction of the single requested sort when not given
     * @return string
     */
    private function getOverrideSort(string $fieldId, ?string $direction = null): string
    {
        $direction = $direction ?? strtoupper($this->query->sortOverride['sortseq']);
        if ($this->query->orderByFieldID) return $this->getSortExpression($fieldId, $fieldId) . ' ' . $direction;

        $sqlFunction = $this->query->fieldNameMap[$fieldId]['sqlFunction'];
        $expression = $this->query->getFieldExpression($this->query->getFieldPathByFieldId($fieldId), $this->query->getFieldNameByFieldId($fieldId), $fieldId);
        if ($sqlFunction == '-' || $sqlFunction == '' || !$this->query->evalSQLFunctions) return $this->getSortExpression($expression, $fieldId) . ' ' . $direction;
        if ($sqlFunction == 'COUNT_DISTINCT') return 'COUNT(DISTINCT ' . $expression . ') ' . $direction;
        return $sqlFunction . '(' . $expression . ') ' . $direction;
    }

    /**
     * the sorts set on the list fields of the report, by their sort sequence; fields without one sort last
     * @param string|null $excludedFieldId the field a requested sort already orders by
     * @return array<string, string[]>
     */
    private function getListFieldSorts(?string $excludedFieldId = null): array
    {
        $sortArray = [];
        foreach ($this->query->listArray as $listField) {
            if ($listField['sort'] != 'asc' && $listField['sort'] != 'desc') continue;
            if ((string)$listField['fieldid'] === $excludedFieldId) continue;

            $direction = strtoupper($listField['sort']);
            $priority = $listField['sortpriority'] != '' ? $listField['sortpriority'] : '100';
            $fieldId = $listField['fieldid'];

            if ($this->query->orderByFieldID) {
                # the union is sorted by the columns of its outer select
                $sortArray[$priority][] = $this->getSortExpression($fieldId, $fieldId) . ' ' . $direction;
                continue;
            }

            $pathName = substr($listField['path'], 0, strrpos($listField['path'], '::'));
            $fieldName = explode(':', substr($listField['path'], strrpos($listField['path'], '::') + 2))[1];
            $expression = $this->query->getFieldExpression($pathName, $fieldName, $fieldId);

            if ($listField['sqlfunction'] == '-' || !$this->query->evalSQLFunctions) {
                $sortArray[$priority][] = $this->getSortExpression($expression, $fieldId) . ' ' . $direction;
            } elseif ($listField['sqlfunction'] == 'COUNT_DISTINCT') {
                $sortArray['100'][] = 'COUNT(DISTINCT ' . $expression . ') ' . $direction;
            } else {
                # a field with a priority is aliased by its field name inside the function
                $alias = $listField['sortpriority'] != '' ? explode(':', substr($listField['path'], strrpos($listField['path'], '::') + 2))[0] : $fieldId;
                $sortArray[$priority][] = $listField['sqlfunction'] . '(' . $this->query->getFieldExpression($pathName, $fieldName, $alias) . ') ' . $direction;
            }
        }
        return $sortArray;
    }

    /**
     * the expression a field is sorted by: for an enum field with a domain validation the position of its value in the validation (unknown values last), the expression itself otherwise
     * @param string $expression the expression of the field in the query
     * @param string $fieldId the id of the list field
     * @return string
     */
    private function getSortExpression(string $expression, string $fieldId): string
    {
        $fieldMap = $this->query->fieldNameMap[$fieldId] ?? [];
        if (!in_array($fieldMap['type'] ?? '', ['enum', 'radioenum', 'dynamicenum'], true)) return $expression;

        $options = $fieldMap['fields_name_map_entry']['options'] ?? '';
        $enumValues = empty($options) ? [] : array_keys(SpiceLanguageManager::getDomainValidationValues($options));
        if (count($enumValues) == 0) return $expression;

        $db = DBManagerFactory::getInstance();
        $cases = '';
        foreach ($enumValues as $position => $enumValue) {
            $cases .= ' WHEN ' . $db->quoted((string)$enumValue) . ' THEN ' . $position;
        }
        return 'CASE ' . $expression . $cases . ' ELSE ' . count($enumValues) . ' END';
    }
}
