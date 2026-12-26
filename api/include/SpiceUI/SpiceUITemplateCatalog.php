<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceUI;

use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * the output, email and text message templates and the stylesheets of this system with a hash of their content; a package provider
 * publishes the catalog, the system loading from it builds its own one to compare both
 */
class SpiceUITemplateCatalog
{
    /**
     * the type key of the stylesheets, which are loaded along with the templates using them
     */
    public const TYPE_STYLESHEETS = 'stylesheets';

    /**
     * the entry types with their table, the module of the beans, the fields shown in the list and the fields the hash is built from
     */
    public const TYPES = [
        'outputtemplates' => [
            'table' => 'outputtemplates',
            'module' => 'OutputTemplates',
            'moduleField' => 'module_name',
            'stylesheetField' => 'stylesheet_id',
            'contentFields' => [
                'header', 'body', 'footer', 'header_spb', 'body_spb', 'footer_spb', 'ai_slots', 'page_size', 'page_orientation',
                'margin_left', 'margin_top', 'margin_right', 'margin_bottom'
            ]
        ],
        'emailtemplates' => [
            'table' => 'email_templates',
            'module' => 'EmailTemplates',
            'moduleField' => 'for_bean',
            'stylesheetField' => 'style',
            'contentFields' => ['subject', 'body', 'body_html', 'body_spb', 'ai_slots']
        ],
        # the text of a text message template is kept in the description
        'textmessagetemplates' => [
            'table' => 'textmessage_templates',
            'module' => 'TextMessageTemplates',
            'moduleField' => 'parent_type',
            'stylesheetField' => null,
            'contentFields' => ['description', 'body']
        ],
        self::TYPE_STYLESHEETS => [
            'table' => 'sysuihtmlstylesheets',
            'module' => null,
            'moduleField' => null,
            'stylesheetField' => null,
            'contentFields' => ['csscode']
        ]
    ];

    /**
     * the fields that only have a meaning on the system the row was created on, never published
     */
    private const LOCAL_FIELDS = ['created_by', 'modified_user_id', 'assigned_user_id', 'date_entered', 'date_modified', 'date_indexed', 'tags', 'deleted'];

    /**
     * the entries of all types this system has a table for, without their content
     * @param bool $activeOnly false to include the inactive entries
     * @return array<string, array<array{id: string, name: string, module: string, templateType: string, language: string, stylesheetId: string, hash: string, isEmpty: bool}>> keyed by type
     * @throws \Exception when a table cannot be read
     */
    public function getEntries(bool $activeOnly = true): array
    {
        $entries = [];

        foreach (self::TYPES as $type => $definition) {
            if (!DBManagerFactory::getInstance()->tableExists($definition['table'])) continue;

            $entries[$type] = array_map(fn(array $row) => $this->buildEntry($definition, $row), $this->getRows($type, null, $activeOnly));
        }

        return $entries;
    }

    /**
     * the complete active rows with the given ids, a stylesheet with its formats
     * @param string $type a key of TYPES
     * @param string[] $ids
     * @return array[]
     * @throws BadRequestException when the type is unknown
     * @throws \Exception when a table cannot be read
     */
    public function getRecords(string $type, array $ids): array
    {
        if (!isset(self::TYPES[$type])) {
            throw new BadRequestException("Unknown template type $type");
        }

        if (empty($ids) || !DBManagerFactory::getInstance()->tableExists(self::TYPES[$type]['table'])) return [];

        $records = [];
        foreach ($this->getRows($type, $ids, true) as $row) {
            $record = array_diff_key($row, array_flip(self::LOCAL_FIELDS));
            if ($type == self::TYPE_STYLESHEETS) $record['formats'] = $this->getFormats($row['id']);
            $records[] = $record;
        }

        return $records;
    }

    /**
     * the rows of a type that are not deleted
     * @param string $type
     * @param string[]|null $ids null for all rows
     * @param bool $activeOnly
     * @return array[]
     * @throws \Exception when the table cannot be read
     */
    private function getRows(string $type, ?array $ids, bool $activeOnly): array
    {
        $db = DBManagerFactory::getInstance();
        $conditions = [];

        if ($type != self::TYPE_STYLESHEETS) $conditions[] = 'deleted = 0';
        if ($ids !== null) $conditions[] = "id IN ('" . implode("','", $db->arrayQuote($ids)) . "')";

        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $rows = $db->fetchAll('SELECT * FROM ' . self::TYPES[$type]['table'] . $where . ' ORDER BY name') ?: [];

        if (!$activeOnly) return $rows;

        return array_values(array_filter($rows, fn(array $row) => empty($row['is_inactive']) && empty($row['inactive'])));
    }

    /**
     * the editor formats of a stylesheet
     * @param string $stylesheetId
     * @return array[]
     * @throws \Exception when the table cannot be read
     */
    private function getFormats(string $stylesheetId): array
    {
        $db = DBManagerFactory::getInstance();

        return $db->fetchAll('SELECT * FROM sysuihtmlformats WHERE stylesheet_id = ' . $db->quoted($stylesheetId)) ?: [];
    }

    /**
     * the list entry of a row
     * @param array $definition an entry of TYPES
     * @param array $row
     * @return array{id: string, name: string, module: string, templateType: string, language: string, stylesheetId: string, hash: string, isEmpty: bool}
     */
    private function buildEntry(array $definition, array $row): array
    {
        # an empty text is null on some databases and all values are compared as text, so both systems build the same hash
        $content = array_map(fn(string $field) => (string)($row[$field] ?? ''), $definition['contentFields']);

        return [
            'id' => $row['id'],
            'name' => (string)$row['name'],
            'module' => (string)($row[$definition['moduleField']] ?? ''),
            'templateType' => (string)($row['type'] ?? ''),
            'language' => (string)($row['language'] ?? ''),
            'stylesheetId' => (string)($row[$definition['stylesheetField']] ?? ''),
            'hash' => md5(json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE)),
            'isEmpty' => implode('', $content) === ''
        ];
    }
}
