<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFormula\CustomFunction;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\KReports\interfaces\AiCapabilityInterface;
use SpiceCRM\modules\KReports\KReportConfiguration;

/**
 * describes the custom functions of a report to the AI report agent: prebuilt or own SQL expressions that replace the value of a column in the query, and the filling of empty date periods, in contrast to the formulas that calculate in PHP after the query
 */
class CustomFunctionAiCapability implements AiCapabilityInterface
{
    /**
     * customfunctions: the custom SQL functions of the columns
     * @return string
     */
    public static function getId(): string
    {
        return 'customfunctions';
    }

    /**
     * how a column or condition uses a prebuilt custom function or its own SQL, the JSON path of a JSON field, and how a date period fills its empty periods
     * @return array{area: string, instructions: string, available: array{functions: array<int, array{name: string, fieldtypes: string[], isperiod: bool, hasparameter: bool}>}}
     */
    public function getAiCapability(): array
    {
        $dbName = DBManagerFactory::getInstance()->dbName;
        $functions = array_map(fn(array $function): array => ['name' => $function['name'], 'fieldtypes' => $function['fieldtypes'], 'isperiod' => $function['phpformat'] !== '', 'hasparameter' => $function['hasparameter']], array_values(KReportConfiguration::getCustomFunctions()));
        return [
            'area' => 'listfields[].customfunction, customfunctionparameter, customfunctionschemaid, customsqlfunction, fillemptyperiods, fillrange; whereconditions[].customfunction, customfunctionparameter, customfunctionschemaid',
            'instructions' => 'A custom function replaces the value of a column in the query by an SQL expression, for what the database calculates per row. A column uses either a prebuilt one or its own SQL, never both. Use it only when a field, a sqlfunction or a formula cannot express the value; a calculation from other columns of the same row is a formula (see formulas). '
                . 'Prebuilt: set customfunction to the name of one of available.functions offered for the field type of the column (fieldtypes, empty for all). The functions with isperiod group a date or datetime field by a period (day, week, month, quarter, year): to count or sum per period set customfunction on the column of the date field with groupby "yes" and sort "asc", e.g. 2026-03 for month, 2026-Q1 for quarter; never group by the raw date and never write own SQL or an overridetype for it. '
                . 'JSON fields: a field holding JSON (e.g. a jsonschema field with its data) is read with the function jsonvalue, which takes the JSON path in customfunctionparameter, e.g. "reason", "address.city" or "items[0].name" (names, dots and array indexes only; the value is text). On a column it shows that value; on a where condition it filters on it, e.g. customfunction "jsonvalue", customfunctionparameter "employment_extent", operator "equals", value "fulltime". Functions with hasparameter need customfunctionparameter. When the records hold the JSON of one JSON schema (its id is in the field {field}_schema_id next to the JSON field), set customfunctionschemaid to that id: the value then gets the type of the property in the schema (a number, a date, or an enum shown with the labels of its domain validation) and a condition compares and offers values by that type. '
                . 'Filling empty periods: to show the periods without data as well, e.g. all twelve months of a year, set fillemptyperiods "yes" on such a period column (only with groupby "yes"); such a row has the period and null in every other column. fillrange decides which periods are filled: "" from the first to the last period found, or the reference of a where condition on a date, whose range then is filled as the run applies the condition (e.g. a thisyear condition fills January to December, also when the user changes the filter); give that condition a reference, e.g. "period", and set the same text in fillrange. '
                . 'Own SQL: write the SQL expression as plain text into customsqlfunction of a column that keeps the path of a field, never base64 or url encoded: the server encodes it. {t} stands for the table alias of the path of the column and {f} for its field name. The sqlfunction of the column wraps the expression, so set sqlfunction "-" unless the expression is to be aggregated. Write native SQL of the database of this installation, ' . $dbName . ', e.g. CASE WHEN {t}.amount > 100000 THEN \'large\' ELSE \'small\' END; one that turns a date or datetime field into text sets overridetype "text". '
                . 'The expression has no comments, no semicolons and no schema-qualified tables, reads only business tables the dictionary knows (no system, config or log tables) and no field flagged sensitive. A report that breaks these rules is refused when it is saved. '
                . 'Leave customfunction, customfunctionparameter, customfunctionschemaid, customsqlfunction, fillemptyperiods and fillrange empty on every column and condition that uses none of them.',
            'available' => ['functions' => $functions],
        ];
    }
}
