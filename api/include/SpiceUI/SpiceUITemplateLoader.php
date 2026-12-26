<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceUI;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlRequest;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

/**
 * lists the templates and stylesheets of a package provider compared with this system and loads the selected ones
 */
class SpiceUITemplateLoader
{
    /**
     * the number of records requested from the provider at once, their ids are part of the url
     */
    private const RECORDS_PER_REQUEST = 20;

    /**
     * the catalog of this system
     * @var SpiceUITemplateCatalog
     */
    private SpiceUITemplateCatalog $catalog;

    /**
     * @param string $repositoryUrl the api url of the package provider, ending with a slash
     */
    public function __construct(private string $repositoryUrl)
    {
        $this->catalog = new SpiceUITemplateCatalog();
    }

    /**
     * the templates and stylesheets of the provider with their status on this system: new, identical or changed, or unavailable when this
     * system has no table for the type; localName is the name of the identical or changed entry here. Templates for a module this system
     * does not have are left out
     * @return array<array{type: string, id: string, name: string, module: string, templateType: string, language: string, status: string, localName: string}>
     * @throws NotFoundException when the provider does not offer templates
     * @throws Exception when the provider cannot be reached or answers with an error
     * @throws \Exception when a local table cannot be read
     */
    public function getEntries(): array
    {
        $localEntries = $this->catalog->getEntries(false);
        $entries = [];

        foreach ($this->request('config/templates') as $type => $providerEntries) {
            if (!isset(SpiceUITemplateCatalog::TYPES[$type])) continue;

            $localById = array_column($localEntries[$type] ?? [], null, 'id');
            $localByHash = array_column(array_filter($localEntries[$type] ?? [], fn(array $entry) => !$entry['isEmpty']), null, 'hash');

            foreach ($providerEntries as $entry) {
                if (!$this->isModuleLoaded($entry['module'])) continue;

                $localEntry = $localById[$entry['id']] ?? $localByHash[$entry['hash']] ?? null;
                $status = match (true) {
                    !isset($localEntries[$type]) => 'unavailable',
                    !$localEntry => 'new',
                    $localEntry['hash'] === $entry['hash'] => 'identical',
                    default => 'changed'
                };

                $entries[] = [
                    'type' => $type,
                    'id' => $entry['id'],
                    'name' => $entry['name'],
                    'module' => $entry['module'],
                    'templateType' => $entry['templateType'],
                    'language' => $entry['language'],
                    'status' => $status,
                    'localName' => $localEntry['name'] ?? ''
                ];
            }
        }

        return $entries;
    }

    /**
     * true if this system has the module of an entry, or the entry is not made for a certain module
     * @param string $module empty or * for all modules
     * @return bool
     */
    private function isModuleLoaded(string $module): bool
    {
        return $module === '' || $module === '*' || SpiceModules::getInstance()->moduleExists($module);
    }

    /**
     * loads the selected entries and overwrites the ones that exist with the same id; stylesheets the templates use are loaded along when
     * they are missing on this system
     * @param array<array{type: string, id: string}> $selection
     * @return array{templates: int, stylesheets: int} the number of loaded entries
     * @throws BadRequestException when the selection is empty or holds an unknown type
     * @throws NotFoundException when the provider does not offer templates, or not all of the selected ones any more
     * @throws Exception when the provider cannot be reached or answers with an error
     * @throws \Exception when a row cannot be written
     */
    public function load(array $selection): array
    {
        $records = $this->fetchSelection($selection);

        $stylesheets = $records[SpiceUITemplateCatalog::TYPE_STYLESHEETS] ?? [];
        unset($records[SpiceUITemplateCatalog::TYPE_STYLESHEETS]);
        $stylesheets = [...$stylesheets, ...$this->fetchMissingStylesheets($records, array_column($stylesheets, 'id'))];

        foreach ($stylesheets as $stylesheet) {
            $this->writeRecord('sysuihtmlstylesheets', $stylesheet);
            foreach ($stylesheet['formats'] ?? [] as $format) {
                $this->writeRecord('sysuihtmlformats', $format);
            }
        }

        $templateCount = 0;
        foreach ($records as $type => $templates) {
            foreach ($templates as $template) {
                $this->saveTemplate(SpiceUITemplateCatalog::TYPES[$type]['module'], $template);
                $templateCount++;
            }
        }

        if ($stylesheets) SpiceCache::instance()->resetFull();

        return ['templates' => $templateCount, 'stylesheets' => count($stylesheets)];
    }

    /**
     * the records of the selected entries, all fetched before anything is written
     * @param array<array{type: string, id: string}> $selection
     * @return array<string, array[]> keyed by type
     * @throws BadRequestException when the selection is empty or holds an unknown type
     * @throws NotFoundException when the provider does not offer templates, or not all of the selected ones any more
     * @throws Exception when the provider cannot be reached or answers with an error
     * @throws \Exception when the database cannot be read
     */
    private function fetchSelection(array $selection): array
    {
        $idsByType = [];
        foreach ($selection as $entry) {
            $entry = (array)$entry;
            if (empty($entry['id']) || !isset(SpiceUITemplateCatalog::TYPES[$entry['type'] ?? ''])) {
                throw new BadRequestException('Every selected template needs an id and a known type');
            }
            $idsByType[$entry['type']][$entry['id']] = $entry['id'];
        }

        if (!$idsByType) {
            throw new BadRequestException('No templates selected');
        }

        $records = [];
        foreach ($idsByType as $type => $ids) {
            if (!DBManagerFactory::getInstance()->tableExists(SpiceUITemplateCatalog::TYPES[$type]['table'])) {
                throw new BadRequestException("This system has no table for the type $type");
            }

            $records[$type] = $this->fetchRecords($type, array_values($ids));
            $missingIds = array_diff($ids, array_column($records[$type], 'id'));

            if ($missingIds) {
                throw new NotFoundException('The repository does not provide these templates any more: ' . implode(', ', $missingIds));
            }
        }

        return $records;
    }

    /**
     * the records of the stylesheets the templates use that are neither on this system nor selected
     * @param array<string, array[]> $templates keyed by type
     * @param string[] $selectedIds the ids of the selected stylesheets
     * @return array[]
     * @throws NotFoundException when the provider does not offer templates
     * @throws Exception when the provider cannot be reached or answers with an error
     * @throws \Exception when the local stylesheets cannot be read
     */
    private function fetchMissingStylesheets(array $templates, array $selectedIds): array
    {
        $usedIds = [];
        foreach ($templates as $type => $records) {
            $stylesheetField = SpiceUITemplateCatalog::TYPES[$type]['stylesheetField'];
            if ($stylesheetField) $usedIds = [...$usedIds, ...array_column($records, $stylesheetField)];
        }

        $localStylesheets = DBManagerFactory::getInstance()->fetchAll('SELECT id FROM sysuihtmlstylesheets') ?: [];
        $missingIds = array_diff(array_unique(array_filter($usedIds)), $selectedIds, array_column($localStylesheets, 'id'));

        return $missingIds ? $this->fetchRecords(SpiceUITemplateCatalog::TYPE_STYLESHEETS, array_values($missingIds)) : [];
    }

    /**
     * the records of one type from the provider, limited to the requested ids
     * @param string $type
     * @param string[] $ids
     * @return array[]
     * @throws NotFoundException when the provider does not offer templates
     * @throws Exception when the provider cannot be reached or answers with an error
     */
    private function fetchRecords(string $type, array $ids): array
    {
        $records = [];
        foreach (array_chunk($ids, self::RECORDS_PER_REQUEST) as $chunk) {
            $records = [...$records, ...$this->request("config/templates/$type/" . implode(',', array_map('rawurlencode', $chunk)))];
        }

        return array_values(array_filter($records, fn($record) => in_array($record['id'] ?? null, $ids, true)));
    }

    /**
     * calls a route of the provider
     * @param string $route
     * @return array the decoded answer
     * @throws NotFoundException when the provider does not know the route, i.e. its release does not offer templates yet
     * @throws Exception when the provider cannot be reached or answers with an error
     */
    private function request(string $route): array
    {
        $response = SpiceCurlWrapper::getRequest($this->repositoryUrl . $route)
            ->setRouteAlias('packageloader_get_templates')
            ->setContentType(SpiceCurlRequest::CONTENT_TYPE_JSON)
            ->setSsl(false)
            ->setRawOption(CURLOPT_ENCODING, SpiceCurlRequest::ENCODING_UTF8)
            ->setConfiguredProxy()
            ->send();

        if ($response->getHttpCode() == 404) {
            throw (new NotFoundException('The repository does not provide templates'))->setErrorCode('templatesNotProvided');
        }

        $content = $response->getJsonResponse();

        if ($response->getHttpCode() != 200 || !is_array($content)) {
            throw new Exception('The repository could not be read: ' . ($response->getErrors() ?: "HTTP {$response->getHttpCode()}"), 'referenceCallFailed');
        }

        return $content;
    }

    /**
     * saves a template of the provider as a bean; an existing template keeps its id, owner and creation date, a deleted one is restored
     * @param string $module
     * @param array $record
     * @return void
     * @throws \Exception when the template cannot be saved
     */
    private function saveTemplate(string $module, array $record): void
    {
        $template = BeanFactory::getBean($module, $record['id'], ['encode' => false, 'deleted' => false, 'forceRetrieve' => true]);

        $isNew = !$template;

        if ($isNew) {
            $template = BeanFactory::newBean($module);
            $template->id = $record['id'];
            $template->new_with_id = true;
            $template->assigned_user_id = AuthenticationController::getInstance()->getCurrentUser()->id;
        } elseif ($template->deleted) {
            # the update of a bean skips deleted rows
            $template->mark_undeleted($template->id);
            $template->deleted = 0;
        }

        foreach (array_diff_key($record, ['id' => true, 'deleted' => true]) as $field => $value) {
            if (!isset($template->field_defs[$field])) continue;

            # an update only clears a field with an empty text and ignores null, an insert would turn the empty text of a number into 0
            $template->$field = $value ?? ($isNew ? null : '');
        }

        $template->save();
    }

    /**
     * writes a row of a stylesheet, which has no bean; an existing row keeps its id, owner and creation date
     * @param string $table
     * @param array $record
     * @return void
     * @throws \Exception when the row cannot be written
     */
    private function writeRecord(string $table, array $record): void
    {
        $db = DBManagerFactory::getInstance();
        $userId = AuthenticationController::getInstance()->getCurrentUser()->id;
        $now = TimeDate::getInstance()->nowDb();

        $existingRow = $db->fetchOne("SELECT * FROM $table WHERE id = " . $db->quoted($record['id']));
        $defaults = $existingRow ?: ['created_by' => $userId, 'assigned_user_id' => $userId, 'date_entered' => $now];

        # replaced instead of updated, because updateQuery() skips empty values and would keep the old ones
        if ($existingRow) $db->deleteQuery($table, ['id' => $record['id']]);

        $isWritten = $db->insertQuery($table, [...$defaults, ...$record, 'deleted' => 0, 'modified_user_id' => $userId, 'date_modified' => $now]);

        if (!$isWritten) {
            throw new Exception("Failed to write {$record['id']} to $table: " . $db->lastError());
        }
    }
}
