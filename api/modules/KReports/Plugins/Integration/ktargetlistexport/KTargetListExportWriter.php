<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Plugins\Integration\ktargetlistexport;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;
use SpiceCRM\modules\ProspectLists\ProspectList;

/**
 * fills target lists with the records of a report: the members are written straight from the report query into the database; a list
 * allowing several emails per target is filled from the results, one entry per valid email address of each target
 */
class KTargetListExportWriter
{
    /**
     * the table holding the members of the target lists
     */
    private const MEMBER_TABLE = 'prospect_lists_prospects';

    /**
     * prepares the export of the records of the run
     * @param ReportRunner $reportRunner the run of the report whose records are exported
     */
    public function __construct(private readonly ReportRunner $reportRunner)
    {
    }

    /**
     * creates a target list with the records of the report, linked to the campaign when one is given
     * @param string $name the name of the new target list
     * @param string $campaignId the campaign the list is added to, empty for none
     * @param bool $allowMultipleEmails whether the list holds one entry per valid email address of each target
     * @return array{prospectlist_id: string}
     * @throws \Exception when the report query cannot be built or run
     */
    public function create(string $name, string $campaignId = '', bool $allowMultipleEmails = false): array
    {
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();

        /** @var ProspectList $targetList */
        $targetList = BeanFactory::getBean('ProspectLists');
        $targetList->name = $name;
        $targetList->list_type = 'default';
        $targetList->assigned_user_id = $currentUser->id;
        $targetList->allow_multiple_emails_per_target = $allowMultipleEmails ? 1 : 0;
        $targetList->save();

        if (!empty($campaignId)) {
            $targetList->load_relationships();
            foreach ($targetList->get_linked_fields() as $linkName => $linkDefinition) {
                if ($targetList->$linkName->_relationship->rhs_module == 'Campaigns') $targetList->$linkName->add($campaignId);
            }
        }

        $this->addTargets($targetList);
        return ['prospectlist_id' => $targetList->id];
    }

    /**
     * changes the members of a target list by the records of the report: add adds them, rep replaces the members by them, sub removes them
     * @param string $action add, rep or sub
     * @param string $targetListId
     * @return array{prospectlist_id: string}
     * @throws NotFoundException when the target list does not exist
     * @throws \Exception when the report query cannot be built or run
     */
    public function update(string $action, string $targetListId): array
    {
        /** @var ProspectList|false $targetList */
        $targetList = BeanFactory::getBean('ProspectLists', $targetListId);
        if (!$targetList) {
            throw new NotFoundException("The target list $targetListId does not exist.");
        }

        match ($action) {
            'add' => $this->addTargets($targetList),
            'rep' => $this->replaceTargets($targetList),
            'sub' => $this->removeTargets($targetList),
            default => null,
        };
        return ['prospectlist_id' => $targetList->id];
    }

    /**
     * adds the records of the report to the target list, a record already a member is not added again
     * @param ProspectList $targetList
     * @return void
     * @throws \Exception when the report query cannot be built or run
     */
    private function addTargets(ProspectList $targetList): void
    {
        $modules = $this->getTargetModules($targetList);
        if (empty($modules)) return;

        if ($targetList->allow_multiple_emails_per_target == 1) {
            $this->addTargetsByEmail($targetList, $modules);
            return;
        }

        $db = DBManagerFactory::getInstance();
        $db->relaxGroupByMode();
        $reportSql = $this->reportRunner->buildSql();
        $listId = $db->quoted($targetList->id);
        $now = $db->quoted(TimeDate::getInstance()->nowDb());

        foreach (array_keys($modules) as $module) {
            $quotedModule = $db->quoted($module);
            $db->query('INSERT INTO ' . self::MEMBER_TABLE . ' (id, prospect_list_id, related_id, related_type, date_modified, deleted)'
                . " SELECT {$db->getGuidSQL()}, $listId, reportrecords.spicerecordid, $quotedModule, $now, 0"
                . " FROM (SELECT DISTINCT reportselect.spicerecordid FROM ($reportSql) reportselect WHERE reportselect.spicerecordmodule = $quotedModule) reportrecords"
                . ' WHERE NOT EXISTS (SELECT id FROM ' . self::MEMBER_TABLE . " WHERE related_id = reportrecords.spicerecordid AND prospect_list_id = $listId AND deleted = 0)");
        }
    }

    /**
     * adds the records of the report to the target list record by record, one entry per valid email address of each target
     * @param ProspectList $targetList
     * @param array<string, string> $modules the link of the target list by the module of its members
     * @return void
     * @throws \Exception when the report cannot be run
     */
    private function addTargetsByEmail(ProspectList $targetList, array $modules): void
    {
        $results = $this->reportRunner->report->getResults(reportRunner: $this->reportRunner);
        foreach ($modules as $module => $linkName) {
            $recordIds = array_values(array_unique(array_column(array_filter($results, fn(array $record): bool => ($record['spicerecordmodule'] ?? '') == $module), 'spicerecordid')));
            foreach ($this->getEmailAddressRelIds($module, $recordIds) as $recordId => $relIds) {
                foreach ($relIds as $relId) {
                    $targetList->$linkName->add($recordId, ['email_addr_bean_rel_id' => $relId]);
                }
            }
        }
    }

    /**
     * removes the records of the report from the target list
     * @param ProspectList $targetList
     * @return void
     * @throws \Exception when the report query cannot be built or run
     */
    private function removeTargets(ProspectList $targetList): void
    {
        $db = DBManagerFactory::getInstance();
        $db->relaxGroupByMode();
        $reportSql = $this->reportRunner->buildSql();
        $listId = $db->quoted($targetList->id);

        foreach (array_keys($this->getTargetModules($targetList)) as $module) {
            $quotedModule = $db->quoted($module);
            $db->query('UPDATE ' . self::MEMBER_TABLE . " SET deleted = 1 WHERE prospect_list_id = $listId AND related_type = $quotedModule AND deleted = 0"
                . " AND related_id IN (SELECT reportselect.spicerecordid FROM ($reportSql) reportselect WHERE reportselect.spicerecordmodule = $quotedModule)");
        }
    }

    /**
     * replaces the members of the target list of the modules of the report by the records of the report
     * @param ProspectList $targetList
     * @return void
     * @throws \Exception when the report query cannot be built or run
     */
    private function replaceTargets(ProspectList $targetList): void
    {
        $db = DBManagerFactory::getInstance();
        foreach (array_keys($this->getTargetModules($targetList)) as $module) {
            $db->query('UPDATE ' . self::MEMBER_TABLE . ' SET deleted = 1 WHERE prospect_list_id = ' . $db->quoted($targetList->id) . ' AND related_type = ' . $db->quoted($module) . ' AND deleted = 0');
        }
        $this->addTargets($targetList);
    }

    /**
     * the modules of the report, its own and those of its unions, that a target list can hold, with the link of the target list to each
     * @param ProspectList $targetList
     * @return array<string, string>
     */
    private function getTargetModules(ProspectList $targetList): array
    {
        $reportModules = [$this->reportRunner->report->report_module];
        $unionModules = json_decode(html_entity_decode((string)$this->reportRunner->report->union_modules, ENT_QUOTES, 'UTF-8'), true);
        foreach (is_array($unionModules) ? $unionModules : [] as $unionModule) {
            if (!empty($unionModule['module'])) $reportModules[] = $unionModule['module'];
        }

        $targetList->load_relationships();
        $modules = [];
        foreach ($targetList->get_linked_fields() as $linkName => $linkDefinition) {
            $module = $targetList->$linkName->_relationship->rhs_module ?? '';
            if (in_array($module, $reportModules, true) && !isset($modules[$module])) $modules[$module] = $linkName;
        }
        return $modules;
    }

    /**
     * the relation ids of the valid email addresses of the given records of the module, keyed by record id, the primary address first; records without a valid email address are left out
     * @param string $module
     * @param string[] $recordIds
     * @return array<string, string[]>
     */
    private function getEmailAddressRelIds(string $module, array $recordIds): array
    {
        $db = DBManagerFactory::getInstance();
        $relIds = [];
        foreach (array_chunk($recordIds, 500) as $chunk) {
            $quotedIds = implode(', ', array_map(fn(string $recordId): string => $db->quoted($recordId), $chunk));
            $query = $db->query("SELECT rel.id, rel.bean_id FROM email_addr_bean_rel rel INNER JOIN email_addresses addr ON addr.id = rel.email_address_id WHERE rel.bean_id IN ($quotedIds) AND rel.bean_module = " . $db->quoted($module) . ' AND rel.deleted = 0 AND addr.deleted = 0 AND (addr.invalid_email IS NULL OR addr.invalid_email = 0) ORDER BY rel.primary_address DESC');
            while ($row = $db->fetchByAssoc($query)) {
                $relIds[$row['bean_id']][] = $row['id'];
            }
        }
        return $relIds;
    }
}
