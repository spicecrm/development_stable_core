<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder\Operators;

use SpiceCRM\modules\KReports\interfaces\AiCapabilityInterface;
use SpiceCRM\modules\KReports\KReportConfiguration;

/**
 * describes the operators of the where conditions to the AI report agent: which field types offer which operators and how many values each needs, as maintained in the reporter configuration
 */
class WhereOperatorsAiCapability implements AiCapabilityInterface
{
    /**
     * whereoperators: the operators of the conditions
     * @return string
     */
    public static function getId(): string
    {
        return 'whereoperators';
    }

    /**
     * the operators per condition type, with the field types of each type and the number of values every operator needs
     * @return array{area: string, instructions: string, available: array<string, array{fieldtypes: string[], operators: array<string, int>}>}
     */
    public function getAiCapability(): array
    {
        return [
            'area' => 'whereconditions[].operator',
            'instructions' => 'Find the condition type of the field by its dictionary type in fieldtypes and use only an operator listed for that type. The number after the operator is how many values it needs: 0 leaves value and valueto empty, 1 fills value (for oneof, oneofnot and oneofnotornull a comma separated list of the enum keys, never the labels), 2 fills value with the lower and valueto with the upper bound. The relative date operators (e.g. thismonth, lastndays) keep the report current, prefer them to fixed dates when the request is relative to today.',
            'available' => $this->getOperatorsByType(),
        ];
    }

    /**
     * the field types and the operators with their value count of every condition type
     * @return array<string, array{fieldtypes: string[], operators: array<string, int>}>
     */
    private function getOperatorsByType(): array
    {
        $counts = KReportConfiguration::getWhereOperatorCounts();
        $fieldTypes = [];
        foreach (KReportConfiguration::getWhereTypeAssignments() as $fieldType => $whereType) $fieldTypes[$whereType][] = $fieldType;

        $types = [];
        foreach (KReportConfiguration::getWhereOperatorTypes() as $whereType => $operators) {
            $types[$whereType] = [
                'fieldtypes' => $fieldTypes[$whereType] ?? [],
                'operators' => array_combine($operators, array_map(fn(string $operator): int => (int)($counts[$operator] ?? 1), $operators)),
            ];
        }
        return $types;
    }
}
