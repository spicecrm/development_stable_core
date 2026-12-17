<?php

namespace SpiceCRM\includes\SpiceUI\schedulerjobtasks;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryRepairHandler;
use SpiceCRM\includes\SpiceUI\SpiceUIConfHandler;
use SpiceCRM\includes\SpiceUI\SpiceUIConfLoader;
use Throwable;

class SpiceUIConfSchedulerJobTasks
{

    /**
     * creates a backup file of system tables
     * @return bool
     * @throws Exception
     */
    public function createConfigTransferBackup(): bool
    {
        ini_set('memory_limit', '512M');
        SpiceUIConfHandler::createBackupFile();
        return true;
    }

    /**
     * reloads every loaded package from the default repository, then repairs all tables and resets the cache, refused while open change requests exist since the reload would erase them
     * @return array{success: bool, message: string}
     * @throws Exception when the loaded packages can not be read
     */
    public function reloadPackagesAndRepair(): array
    {
        ini_set('memory_limit', '1024M');

        $confLoader = new SpiceUIConfLoader();

        if ($confLoader->loader->hasOpenChangeRequest()) {
            return ['success' => false, 'message' => 'open change requests found, the package reload would erase them'];
        }

        $packageErrors = $this->reloadLoadedPackages($confLoader);

        $repairResult = (new SpiceDictionaryRepairHandler())->repairAll();

        SpiceModules::getInstance()->loadModules(true);
        SpiceCache::instance()->resetFull();

        $errors = array_merge($packageErrors, $repairResult['errors']);
        $message = "packages reloaded, {$repairResult['repaired']} tables repaired, cache reset";

        if (!empty($errors)) $message .= "\nerrors:\n" . implode("\n", $errors);

        return ['success' => empty($errors), 'message' => $message];
    }

    /**
     * loads every package that is currently loaded again, a failing package does not stop the others
     * @param SpiceUIConfLoader $confLoader
     * @return string[] the error per failed package
     * @throws Exception when the loaded packages can not be read
     */
    private function reloadLoadedPackages(SpiceUIConfLoader $confLoader): array
    {
        $errors = [];

        foreach ($confLoader->getCurrentConf()['packages'] as $package) {
            try {
                $confLoader->loadPackage($package);
            } catch (Throwable $exception) {
                $details = $exception instanceof Exception ? $exception->getDetails() : null;
                $errors[] = "package $package: {$exception->getMessage()}" . ($details ? ' ' . json_encode($details) : '');
            }
        }

        return $errors;
    }

}
