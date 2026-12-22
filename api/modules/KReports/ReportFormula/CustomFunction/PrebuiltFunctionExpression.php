<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFormula\CustomFunction;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * builds the SQL of a prebuilt custom function for a field: {t} the table alias, {f} the field, {p} the parameter as a quoted JSON path
 */
class PrebuiltFunctionExpression
{
    /**
     * the SQL of the function for the field, in brackets; NULL when the function needs a parameter and the given one is no valid JSON path
     * @param array{sqlexpression: string, hasparameter: bool} $function
     * @param string $alias the table alias, or {t} to leave it for a later replacement
     * @param string $field
     * @param string $parameter the JSON path the user entered, e.g. reason, address.city or items[0].name, with or without the leading $.
     * @return string
     */
    public static function build(array $function, string $alias, string $field, string $parameter = ''): string
    {
        $jsonPath = '';
        if ($function['hasparameter']) {
            $jsonPath = self::toJsonPath($parameter);
            if ($jsonPath === null) return '(NULL)';
        }
        $quotedPath = $jsonPath === '' ? '' : DBManagerFactory::getInstance()->quoted($jsonPath);
        return '(' . str_replace(['{t}', '{f}', '{p}'], [$alias, $field, $quotedPath], $function['sqlexpression']) . ')';
    }

    /**
     * the JSON path starting with $. for the path the user entered; null when it is empty or holds anything but names, dots and array indexes
     * @param string $parameter
     * @return string|null
     */
    public static function toJsonPath(string $parameter): ?string
    {
        $path = preg_replace('/^\$\.?/', '', trim($parameter));
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\[\d+\])*(\.[A-Za-z_][A-Za-z0-9_]*(\[\d+\])*)*$/', $path)) return null;
        return '$.' . $path;
    }
}
