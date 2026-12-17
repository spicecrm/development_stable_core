<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceDictionary;

use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use Throwable;

/**
 * finds everything that builds a database table and repairs those tables in one run
 */
class SpiceDictionaryRepairHandler
{
    /**
     * the active dictionary definitions that build a table, modules only when they have a sysmodules entry, and the legacy vardef tables no definition builds
     * @return array{SpiceDictionaryDefinitions: array[], VardefDictionaryDefinitions: array{dictionaryname: string, table: string}[]}
     */
    public function getRepairableDefinitions(): array
    {
        $spiceDictionaryDefinitions = $this->getRepairableDictionaryDefinitions();

        return [
            'SpiceDictionaryDefinitions' => $spiceDictionaryDefinitions,
            'VardefDictionaryDefinitions' => $this->getRepairableVardefDefinitions($spiceDictionaryDefinitions),
        ];
    }

    /**
     * repairs and executes the table of every repairable definition, a failing table does not stop the others
     * @return array{repaired: int, errors: string[]}
     */
    public function repairAll(): array
    {
        $definitions = $this->getRepairableDefinitions();
        $errors = [];

        foreach ($definitions['SpiceDictionaryDefinitions'] as $definition) {
            try {
                SpiceDictionaryDefinitions::getInstance()->repair($definition['id']);
            } catch (Throwable $exception) {
                $errors[] = "{$definition['name']}: {$exception->getMessage()}";
            }
        }

        foreach ($definitions['VardefDictionaryDefinitions'] as $vardefDefinition) {
            try {
                $sql = SpiceDictionaryDefinitions::getInstance()->repairVardefDefinition($vardefDefinition['dictionaryname']);
                if (!empty($sql)) DBManagerFactory::getInstance()->query($sql, true);
            } catch (Throwable $exception) {
                $errors[] = "{$vardefDefinition['dictionaryname']}: {$exception->getMessage()}";
            }
        }

        SpiceDictionary::getInstance()->clearSessionCache();

        $total = count($definitions['SpiceDictionaryDefinitions']) + count($definitions['VardefDictionaryDefinitions']);

        return ['repaired' => $total - count($errors), 'errors' => $errors];
    }

    /**
     * the active dictionary definitions that are not templates, modules only when they have a sysmodules entry
     * @return array[]
     */
    private function getRepairableDictionaryDefinitions(): array
    {
        $activeDefinitions = SpiceDictionaryDefinitions::getInstance()->getDefinitions('a');

        return array_values(array_filter($activeDefinitions, fn(array $definition): bool => match ($definition['sysdictionary_type']) {
            'template' => false,
            'module' => (bool) SpiceModules::getInstance()->getModuleByDictionaryDefinitionId($definition['id']),
            default => true,
        }));
    }

    /**
     * the legacy vardef tables that none of the given dictionary definitions builds
     * @param array[] $spiceDictionaryDefinitions
     * @return array{dictionaryname: string, table: string}[]
     */
    private function getRepairableVardefDefinitions(array $spiceDictionaryDefinitions): array
    {
        if (!SpiceDictionaryHandler::isLegacyEnabled()) return [];

        $dictionaryTables = array_column($spiceDictionaryDefinitions, 'tablename');
        $vardefDefinitions = [];

        foreach (SpiceDictionaryHandler::getInstance()->dictionary as $vardefName => $vardefDefinition) {
            if (!$vardefDefinition['table'] || in_array($vardefDefinition['table'], $dictionaryTables)) continue;

            $vardefDefinitions[] = ['dictionaryname' => $vardefName, 'table' => $vardefDefinition['table']];
        }

        return $vardefDefinitions;
    }
}
