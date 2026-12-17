<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SystemExport;

use Exception;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceUI\SpiceUIConfLoader;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SecurityUtils;

/**
 * hands out the complete content of a system for its transfer into another one, e.g. the import into a tenant: what it consists of, the rows of every table page by page and its files
 */
class SystemExportHandler
{
    /**
     * the most rows a page of a table holds
     */
    public const MAX_ROWS = 5000;

    /**
     * the most file names a page of a file listing holds
     */
    public const MAX_FILES = 5000;

    /**
     * the streams that hold the files of the system itself; other streams, e.g. a cdn bucket, may be shared with other systems
     */
    private const EXPORTED_STREAMS = ['upload', 'media'];

    /**
     * the directory below the root of a stream that holds the files of the tenants of a multitenant platform, they do not belong to its root system
     */
    private const TENANTS_DIRECTORY = 'tenants';

    /**
     * what the system consists of: its version, the loaded packages and languages, its tables with their number of rows, its file streams upload and media and its encryption passphrase
     * @return array{version: string, packages: string[], languages: string[], tables: array<int, array{name: string, rows: int, keyed: bool}>, streams: string[], passphrase: string}
     * @throws Exception when the database can not be read or the system has no encryption passphrase
     */
    public static function getManifest(): array
    {
        $db = DBManagerFactory::getInstance();
        $tables = [];

        foreach (self::getTableNames() as $table) {
            $tables[] = [
                'name' => $table,
                'rows' => (int) $db->getOne("SELECT count(*) FROM $table"),
                'keyed' => self::hasIdColumn($table),
            ];
        }

        return [
            'version' => (string) SpiceConfig::getInstance()->getVersion(),
            'packages' => array_values(array_diff((new SpiceUIConfLoader())->getCurrentConf()['packages'], ['system'])),
            'languages' => self::getLoadedLanguages(),
            'tables' => $tables,
            'streams' => self::getExportedStreams(),
            # the encrypted values of the system stay readable only with it, e.g. passwords in the config and the tokens of sent tracking links
            'passphrase' => SecurityUtils::getPassphrase(),
        ];
    }

    /**
     * a page of the rows of a table: a table with an id column is paged by its id, any other one by the position of the row; values that are no valid UTF-8, e.g. binary data, are base64 encoded and listed in encoded
     * @param string $table
     * @param string $after the id of the last row of the previous page, or the number of rows read before, empty for the first page
     * @param int $limit the number of rows, at most MAX_ROWS
     * @return array{rows: array<int, array<string, ?string>>, encoded: array<int, string[]>, next: ?string}
     * @throws NotFoundException when the table does not exist
     * @throws Exception when the table can not be read
     */
    public static function getTableRows(string $table, string $after, int $limit): array
    {
        $table = self::assertTable($table);
        $limit = max(1, min($limit, self::MAX_ROWS));
        $db = DBManagerFactory::getInstance();
        $isKeyed = self::hasIdColumn($table);

        if ($isKeyed) {
            $where = $after === '' ? '' : " WHERE id > " . $db->quoted($after);
            $result = $db->limitQuery("SELECT * FROM $table$where ORDER BY id", 0, $limit);
        } else {
            $result = $db->limitQuery("SELECT * FROM $table ORDER BY " . implode(', ', self::getSortColumns($table)), (int) $after, $limit);
        }

        $rows = [];
        $encoded = [];
        while ($row = $db->fetchByAssoc($result)) {
            [$rows[], $encodedColumns] = self::encodeBinaryValues($row);
            if ($encodedColumns) $encoded[count($rows) - 1] = $encodedColumns;
        }

        $next = null;
        if (count($rows) === $limit) $next = $isKeyed ? (string) end($rows)['id'] : (string) ((int) $after + $limit);

        return ['rows' => $rows, 'encoded' => $encoded, 'next' => $next];
    }

    /**
     * a page of the files of a stream, with their path below its root and their size, sorted by path; the files of the tenants of a platform are left out
     * @param string $stream
     * @param string $after the path of the last file of the previous page, empty for the first page
     * @return array{files: array<int, array{path: string, size: int}>, next: ?string}
     * @throws NotFoundException when the stream does not exist
     */
    public static function listFiles(string $stream, string $after): array
    {
        $prefix = self::getStreamPrefix($stream);
        $paths = self::collectFiles($prefix, '');
        sort($paths, SORT_STRING);

        $files = [];
        foreach ($paths as $path) {
            if ($after !== '' && strcmp($path, $after) <= 0) continue;

            $files[] = ['path' => $path, 'size' => (int) @filesize($prefix . $path)];
            if (count($files) === self::MAX_FILES) break;
        }

        return ['files' => $files, 'next' => count($files) === self::MAX_FILES ? end($files)['path'] : null];
    }

    /**
     * the full name of a file of a stream, to send its content
     * @param string $stream
     * @param string $path the path below the root of the stream, as listFiles() returns it
     * @return string
     * @throws NotFoundException when the stream or the file does not exist
     * @throws BadRequestException when the path leaves the stream or points into the files of the tenants
     */
    public static function getFilePath(string $stream, string $path): string
    {
        $segments = explode('/', $path);
        if ($path === '' || in_array('..', $segments, true) || in_array('', $segments, true) || $segments[0] === self::TENANTS_DIRECTORY) {
            throw new BadRequestException('The path of the file is not valid.');
        }

        $filePath = self::getStreamPrefix($stream) . $path;
        if (!is_file($filePath)) throw new NotFoundException('The file does not exist.');

        return $filePath;
    }

    /**
     * the tables of the database, sorted by name
     * @return string[]
     */
    private static function getTableNames(): array
    {
        $tables = DBManagerFactory::getInstance()->getTablesArray();
        sort($tables, SORT_STRING);

        return $tables;
    }

    /**
     * the name of an existing table as the database knows it
     * @param string $table
     * @return string
     * @throws NotFoundException when the table does not exist
     */
    private static function assertTable(string $table): string
    {
        $tables = self::getTableNames();
        $index = array_search(strtolower($table), array_map('strtolower', $tables), true);
        if ($index === false) throw new NotFoundException("The table $table does not exist.");

        return $tables[$index];
    }

    /**
     * true when the table has an id column, its rows are paged by it
     * @param string $table
     * @return bool
     */
    private static function hasIdColumn(string $table): bool
    {
        return array_key_exists('id', DBManagerFactory::getInstance()->get_columns($table));
    }

    /**
     * the columns a table without an id is sorted by for a stable paging: its primary key, else all its columns
     * @param string $table
     * @return string[]
     */
    private static function getSortColumns(string $table): array
    {
        $db = DBManagerFactory::getInstance();

        foreach ($db->get_indices($table) as $index) {
            if (($index['type'] ?? '') === 'primary' && !empty($index['fields'])) return array_values((array) $index['fields']);
        }

        return array_keys($db->get_columns($table));
    }

    /**
     * the languages with translations in the system
     * @return string[]
     * @throws Exception when the translations can not be read
     */
    private static function getLoadedLanguages(): array
    {
        $db = DBManagerFactory::getInstance();
        $languages = [];

        $result = $db->query("SELECT DISTINCT syslanguage FROM syslanguagetranslations");
        while ($row = $db->fetchByAssoc($result)) {
            if (!empty($row['syslanguage'])) $languages[] = $row['syslanguage'];
        }
        sort($languages, SORT_STRING);

        return $languages;
    }

    /**
     * base64 encodes the values of a row that JSON can not carry
     * @param array<string, ?string> $row
     * @return array{0: array<string, ?string>, 1: string[]} the row and the encoded columns
     */
    private static function encodeBinaryValues(array $row): array
    {
        $encoded = [];

        foreach ($row as $column => $value) {
            if ($value === null || mb_check_encoding((string) $value, 'UTF-8')) continue;

            $row[$column] = base64_encode((string) $value);
            $encoded[] = $column;
        }

        return [$row, $encoded];
    }

    /**
     * the streams of the system whose files are exported, the ones of EXPORTED_STREAMS it has
     * @return string[]
     */
    private static function getExportedStreams(): array
    {
        return array_values(array_intersect(self::EXPORTED_STREAMS, StreamFactory::getStreamNames()));
    }

    /**
     * the root of a stream
     * @param string $stream
     * @return string
     * @throws NotFoundException when the stream does not exist
     */
    private static function getStreamPrefix(string $stream): string
    {
        $prefix = in_array($stream, self::getExportedStreams(), true) ? StreamFactory::getPathPrefix($stream) : null;
        if ($prefix === null) throw new NotFoundException("The stream $stream does not exist.");

        return str_ends_with($prefix, '/') ? $prefix : "$prefix/";
    }

    /**
     * the paths of the files below a directory of a stream, recursively, without the files of the tenants
     * @param string $prefix the root of the stream
     * @param string $directory the directory below the root, empty for the root
     * @return string[]
     */
    private static function collectFiles(string $prefix, string $directory): array
    {
        $entries = @scandir($prefix . $directory);
        if (!is_array($entries)) return [];

        $paths = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || ($directory === '' && $entry === self::TENANTS_DIRECTORY)) continue;

            $path = $directory === '' ? $entry : "$directory/$entry";
            if (is_dir($prefix . $path)) {
                array_push($paths, ...self::collectFiles($prefix, $path));
            } else {
                $paths[] = $path;
            }
        }

        return $paths;
    }
}
