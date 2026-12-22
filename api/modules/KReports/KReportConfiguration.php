<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\KReports\interfaces\WhereOperatorInterface;

/**
 * the reporter configuration of the syskreport* tables
 */
class KReportConfiguration
{
    /**
     * the rows read in this request per table
     * @var array<string, array[]>
     */
    private static array $rows = [];

    /**
     * the number of values each where operator takes
     * @return array<string, int>
     */
    public static function getWhereOperatorCounts(): array
    {
        $counts = [];
        foreach (self::getRows('kreportwhereoperators') as $row) {
            $counts[$row['operator']] = (int)$row['valuecount'];
        }
        return $counts;
    }

    /**
     * the class that builds the condition of the where operator, named by the handlerclass of its row; null for an operator that is not maintained or has no handler class (e.g. ignore)
     * @param string $operator
     * @return WhereOperatorInterface|null
     * @throws Exception when the handler class of the operator cannot be loaded, so a report never runs without one of its conditions
     */
    public static function getWhereOperator(string $operator): ?WhereOperatorInterface
    {
        foreach (self::getRows('kreportwhereoperators') as $row) {
            if ($row['operator'] !== $operator) continue;
            $class = $row['handlerclass'] ?? '';
            if (empty($class)) return null;
            if (!class_exists($class) || !is_subclass_of($class, WhereOperatorInterface::class)) {
                LoggerManager::getLogger()->fatal('KReports', "The handler class $class of the where operator $operator cannot be loaded or does not implement WhereOperatorInterface, see syskreportwhereoperators.");
                throw new Exception("The condition operator $operator is misconfigured, the report cannot be run.");
            }
            return new $class();
        }
        return null;
    }

    /**
     * the operators offered per where type, in their sequence
     * @return array<string, string[]>
     */
    public static function getWhereOperatorTypes(): array
    {
        $sequences = [];
        foreach (self::getRows('kreportwhereoperatortypes') as $row) {
            $sequences[$row['wheretype']][$row['operator']] = (int)$row['sequence'];
        }

        $types = [];
        foreach ($sequences as $whereType => $operators) {
            asort($operators);
            $types[$whereType] = array_keys($operators);
        }
        return $types;
    }

    /**
     * the where type each field type is filtered with
     * @return array<string, string>
     */
    public static function getWhereTypeAssignments(): array
    {
        return array_column(self::getRows('kreportfieldtypes'), 'wheretype', 'fieldtype');
    }

    /**
     * the visualization layouts by name, each with the position of its chart items, in their sequence
     * @return array<string, array{items: array<int, array{top: string, left: string, width: string, height: string}>}>
     */
    public static function getLayouts(): array
    {
        $rows = self::getRows('kreportlayouts');
        usort($rows, fn(array $one, array $other) => (int)$one['sequence'] <=> (int)$other['sequence']);

        $layouts = [];
        foreach ($rows as $row) {
            $layouts[$row['name']] = ['items' => json_decode(html_entity_decode($row['items'] ?? ''), true) ?: []];
        }
        return $layouts;
    }

    /**
     * the functions a where condition can take its operator and value from, by name
     * @return array<string, array{label: string|null, method: string}>
     */
    public static function getWhereFunctions(): array
    {
        $functions = [];
        foreach (self::getRows('kreportwherefunctions') as $row) {
            $functions[$row['name']] = ['label' => $row['label'], 'method' => $row['method']];
        }
        return $functions;
    }

    /**
     * the prebuilt custom functions a column or condition can use, for the database type of the installation, by name in their order; a date period has a phpformat, a function with {p} in its SQL takes a parameter
     * @param string|null $dbType the database type, e.g. mysql, mssql or oci8; the one of the installation when null
     * @return array<string, array{name: string, fieldtypes: string[], sqlexpression: string, phpformat: string, label: string|null, hasparameter: bool}>
     */
    public static function getCustomFunctions(?string $dbType = null): array
    {
        $dbType ??= DBManagerFactory::getInstance()->dbType;
        $rows = array_filter(self::getRows('kreportcustomfunctions'), fn(array $row): bool => $row['dbtype'] === $dbType);
        usort($rows, fn(array $a, array $b): int => (int)$a['sequence'] <=> (int)$b['sequence']);

        $functions = [];
        foreach ($rows as $row) {
            $functions[$row['name']] = [
                'name' => $row['name'],
                'fieldtypes' => array_values(array_filter(array_map('trim', explode(',', (string)$row['fieldtypes'])))),
                'sqlexpression' => $row['sqlexpression'],
                'phpformat' => (string)$row['phpformat'],
                'label' => $row['label'],
                'hasparameter' => str_contains((string)$row['sqlexpression'], '{p}'),
            ];
        }
        return $functions;
    }

    /**
     * the modules the report designer does not offer
     * @return string[]
     */
    public static function getExcludedModules(): array
    {
        return array_values(array_unique(array_column(self::getRows('kreportexcludedmodules'), 'module')));
    }

    /**
     * the rows of the system table, read once per request
     * @param string $table the table name without the sys prefix
     * @return array[]
     */
    private static function getRows(string $table): array
    {
        if (isset(self::$rows[$table])) return self::$rows[$table];

        return self::$rows[$table] = DBManagerFactory::getInstance()->fetchAll("SELECT * FROM sys$table") ?: [];
    }
}
