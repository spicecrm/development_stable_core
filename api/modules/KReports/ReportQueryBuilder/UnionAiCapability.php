<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder;

use SpiceCRM\modules\KReports\interfaces\AiCapabilityInterface;

/**
 * describes union reports to the AI report agent: the rows of further modules appended to the rows of the root module in the same columns
 */
class UnionAiCapability implements AiCapabilityInterface
{
    /**
     * union: the union modules of a report
     * @return string
     */
    public static function getId(): string
    {
        return 'union';
    }

    /**
     * how the union modules, their columns and their conditions are configured
     * @return array{area: string, instructions: string}
     */
    public function getAiCapability(): array
    {
        return [
            'area' => 'union_modules, unionlistfields, wheregroups, whereconditions',
            'instructions' => 'A union report appends the rows of further modules to the rows of the root module, in the same columns, e.g. calls and meetings in one activity list. Use it only when the request asks for records of different modules in one list. '
                . 'union_modules: one entry {"unionid": "<id>", "module": "<Module>"} per further module, the id per the ID CONVENTIONS. '
                . 'unionlistfields: for every union module one entry per listfields column, in the same order, with fieldid and id the fieldid of the listfields column, joinid the unionid, path and displaypath like the listfields column, unionfieldpath the path of the field of the union module: unionroot::union<unionid>:<Module>::field:<fieldname>, the word union directly followed by the unionid without any separator, e.g. unionroot::unionk0df7cbc4c334f368bb2a371a541fba7b:Meetings::field:date_start (links follow the module segment like in a root path), unionfielddisplaypath root:<Module>, unionfieldname the field name, unionfielddisplayname and name the column name, and fixedvalue empty. A column the union module has no field for keeps unionfieldpath, unionfieldname and unionfielddisplayname empty and sets fixedvalue instead, e.g. the module name for a column that tells the kind of record. A column of the root module with a fixedvalue (path empty) gets its own fixedvalue per union module the same way. Matching columns must hold values of the same kind (dates with dates, users with users). '
                . 'Conditions of a union module go into a where group of their own whose id is exactly the unionid of the union module, no new id: wheregroups gets {"id": "<unionid>", "groupid": "<unionid>", "unionid": "<unionid>", "type": "AND", "parent": "-", "group": "root"}, and its whereconditions set groupid and unionid to that same unionid and use a unionroot path. The conditions of the root group apply to the root module only, so repeat a filter for every union module that needs it. Sorting and grouping use the listfields columns and apply to all rows.',
        ];
    }
}
