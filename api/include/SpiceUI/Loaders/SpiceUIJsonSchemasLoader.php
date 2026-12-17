<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceUI\Loaders;

use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

class SpiceUIJsonSchemasLoader
{

    /**
     * get all JSON schemas merged from sysjsonschemas (scope g) and syscustomjsonschemas (scope c)
     */
    public static function getSchemas(): array
    {
        $db = DBManagerFactory::getInstance();
        $schemas = [];

        $res = $db->query("SELECT sysjsonschemas.*, 'g' AS scope FROM sysjsonschemas");
        while ($row = $db->fetchByAssoc($res)) {
            $schemas[] = $row;
        }

        $res = $db->query("SELECT syscustomjsonschemas.*, 'c' AS scope FROM syscustomjsonschemas");
        while ($row = $db->fetchByAssoc($res)) {
            $schemas[] = $row;
        }

        return $schemas;
    }

    /**
     * the parsed definition of a JSON schema defined in the system, a custom schema wins over a global one with the same id
     * @param string $schemaId
     * @return object|null null when the schema does not exist or is not valid JSON
     * @throws \Exception when the schema cannot be read from the database
     */
    public static function getSchemaDefinition(string $schemaId): ?object
    {
        $db = DBManagerFactory::getInstance();
        $quotedId = $db->quote($schemaId);
        $definition = $db->getOne("SELECT schema_definition FROM syscustomjsonschemas WHERE id = '$quotedId'")
            ?: $db->getOne("SELECT schema_definition FROM sysjsonschemas WHERE id = '$quotedId'");

        $schema = !empty($definition) ? json_decode($definition) ?? json_decode(html_entity_decode($definition)) : null;
        return is_object($schema) ? $schema : null;
    }

}
