<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportRunner;

use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * stores the result rows of a report as snapshot, lists and deletes the snapshots of a report and reads the rows of one back
 */
class SnapshotService
{
    /**
     * runs the report and stores its raw rows with the field map of its queries as a new snapshot
     * @param ReportRunner $reportRunner
     * @return string the id of the snapshot
     * @throws \Exception when a date interval condition cannot be built
     */
    public static function take(ReportRunner $reportRunner): string
    {
        $db = DBManagerFactory::getInstance();
        $snapshotId = SpiceUtils::createGuid();

        $results = $reportRunner->getRows();

        $i = 0;
        foreach ($results as $resultsrow) {
            # the row is stored base64 encoded, so unicode survives
            $query = 'INSERT INTO kreportsnapshotsdata (record_id, snapshot_id, data) VALUES (\'' . $i . '\', \'' . $snapshotId . '\', \'' . $db->quote(base64_encode(json_encode($resultsrow))) . '\')';
            $db->query($query);
            $i++;
        }

        # the field map of the queries at the time of the snapshot formats its rows when they are read back
        $queries = [];
        foreach ($reportRunner->queryBuilder->queryArray as $unionId => $unionQuery) {
            $queries[$unionId] = ['fieldNameMap' => $unionQuery['kQuery']->fieldNameMap, 'listArray' => $unionQuery['kQuery']->listArray];
        }
        $query = 'INSERT INTO kreportsnapshots (id, snapshotdate, report_id, data, snapshotquery) VALUES (\'' . $snapshotId . '\', \'' . gmdate('Y-m-d H:i:s') . '\', ' . $db->quoted($reportRunner->report->id) . ', \'' . $db->quote(base64_encode(json_encode(['queries' => $queries]))) . '\', ' . (!empty($reportRunner->whereOverride) ? '\'' . $db->quote(json_encode($reportRunner->whereOverride)) . '\'' : 'NULL') . ')';
        $db->query($query);

        return $snapshotId;
    }

    /**
     * the snapshots of a report, newest first, optionally led by the entry for the current data
     * @param string $reportId
     * @param bool $withCurrent whether the entry for the current data is added first
     * @return array<int, array{snapshot: string, description: string}>
     */
    public static function getList(string $reportId, bool $withCurrent = false): array
    {
        $db = DBManagerFactory::getInstance();
        $modStrings = LanguageManager::loadDatabaseLanguage(SpiceLanguageManager::getCurrentLanguage());

        $snapshots = [];
        if ($withCurrent) $snapshots[] = ['snapshot' => '0', 'description' => $modStrings['LBL_CURRENT_SNAPSHOT']['default']];

        $snapshotRows = $db->query('SELECT id, snapshotdate FROM kreportsnapshots WHERE report_id = ' . $db->quoted($reportId) . ' ORDER BY snapshotdate DESC');
        while ($snapshotRow = $db->fetchByAssoc($snapshotRows)) {
            $snapshots[] = ['snapshot' => $snapshotRow['id'], 'description' => $snapshotRow['snapshotdate']];
        }
        return $snapshots;
    }

    /**
     * deletes a snapshot and its data rows
     * @param string $snapshotId
     * @return array{success: bool, errors: array<int, string>}
     */
    public static function delete(string $snapshotId): array
    {
        $db = DBManagerFactory::getInstance();
        $errors = [];
        $success = true;
        if (!$db->query("DELETE FROM kreportsnapshotsdata WHERE snapshot_id = " . $db->quoted($snapshotId))) {
            $errors[] = $db->lastError();
            $success = false;
        }
        if (!$db->query("DELETE FROM kreportsnapshots WHERE id = " . $db->quoted($snapshotId))) {
            $errors[] = $db->lastError();
            $success = false;
        }
        return ['success' => $success, 'errors' => $errors];
    }

    /**
     * the number of rows of a snapshot
     * @param string $snapshotId
     * @return int
     */
    public static function getRowCount(string $snapshotId): int
    {
        $db = DBManagerFactory::getInstance();
        return (int)$db->getRowCount($db->query('SELECT data FROM kreportsnapshotsdata WHERE snapshot_id = ' . $db->quoted($snapshotId)));
    }

    /**
     * the raw rows of a snapshot; the run gets the field map of the time of the snapshot, so its rows can be formatted as they were taken
     * @param ReportRunner $reportRunner
     * @param string $snapshotId
     * @param array $parameters start and limit
     * @return array<int, array<string, mixed>>
     * @throws \Exception when a date interval condition cannot be built
     */
    public static function getRows(ReportRunner $reportRunner, string $snapshotId, array $parameters): array
    {
        $db = DBManagerFactory::getInstance();

        $query = 'SELECT data FROM kreportsnapshotsdata WHERE snapshot_id = ' . $db->quoted($snapshotId);

        if (isset($parameters['start']) && $parameters['start'] != '') {
            $query .= ' AND record_id >= ' . (int)$parameters['start'];
        }
        if (isset($parameters['limit']) && $parameters['limit'] != '') {
            $query .= ' AND record_id < ' . ((int)$parameters['start'] + (int)$parameters['limit']);
        }
        $query .= ' ORDER BY record_id ASC';

        $snapshotResults = $db->query($query);

        # builds the queries of the report, then gives them the field map of the time of the snapshot
        $reportRunner->buildSql('', true, '');
        $snapshot = $db->fetchByAssoc($db->query('SELECT data FROM kreportsnapshots WHERE id = ' . $db->quoted($snapshotId)));
        self::restoreFieldMaps($reportRunner, (string)($snapshot['data'] ?? ''));

        $rows = [];
        while ($snapshotRecordData = $db->fetchByAssoc($snapshotResults)) {
            $jsonString = base64_decode(html_entity_decode($snapshotRecordData['data']));
            # rows of KReporter before 4.2 are not base64 encoded
            if (!$jsonString) $jsonString = html_entity_decode($snapshotRecordData['data']);

            # links in the stored rows are not escaped and would break the JSON
            preg_match_all("/\<a(.*)a\>/U", $jsonString, $matches);
            foreach ($matches[0] as $value) {
                $jsonString = str_replace($value, urlencode($value), $jsonString);
            }

            $rows[] = self::restoreRawValues(json_decode($jsonString, true) ?: []);
        }
        return $rows;
    }

    /**
     * a stored row with its raw values and current keys: snapshots taken before the reporter returned raw rows hold translated enums, with the raw value under <fieldid>_val, and older ones name the record sugarrecordid and sugarrecordmodule
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function restoreRawValues(array $row): array
    {
        foreach (['sugarrecordid' => 'spicerecordid', 'sugarrecordmodule' => 'spicerecordmodule'] as $legacyKey => $key) {
            if (!array_key_exists($legacyKey, $row)) continue;
            $row[$key] ??= $row[$legacyKey];
            unset($row[$legacyKey]);
        }
        foreach ($row as $key => $value) {
            if (!str_ends_with((string)$key, '_val')) continue;
            $row[substr($key, 0, -4)] = $value;
            unset($row[$key]);
        }
        return $row;
    }

    /**
     * gives the queries of the run the field map and list fields stored with the snapshot: JSON since this version, a serialized query array before, which is read without creating any object
     * @param ReportRunner $reportRunner
     * @param string $data the data column of the snapshot
     * @return void
     */
    private static function restoreFieldMaps(ReportRunner $reportRunner, string $data): void
    {
        $decoded = base64_decode(html_entity_decode($data));
        if (!$decoded) return;

        $stored = json_decode($decoded, true);
        if (is_array($stored)) {
            $queries = $stored['queries'] ?? [];
        } else {
            $queries = [];
            $legacy = @unserialize($decoded, ['allowed_classes' => false]);
            foreach (is_array($legacy) ? $legacy : [] as $unionId => $unionQuery) {
                $legacyQuery = is_object($unionQuery['kQuery'] ?? null) ? (array)$unionQuery['kQuery'] : [];
                $queries[$unionId] = ['fieldNameMap' => $legacyQuery['fieldNameMap'] ?? null, 'listArray' => $legacyQuery['listArray'] ?? null];
            }
        }

        foreach ($queries as $unionId => $storedQuery) {
            $query = $reportRunner->queryBuilder->queryArray[$unionId]['kQuery'] ?? null;
            if (!$query) continue;
            if (is_array($storedQuery['fieldNameMap'] ?? null)) $query->fieldNameMap = $storedQuery['fieldNameMap'];
            if (is_array($storedQuery['listArray'] ?? null)) $query->listArray = $storedQuery['listArray'];
        }
    }
}
