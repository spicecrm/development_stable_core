<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * decides whether a report query is grouped and builds its GROUP BY clause
 */
class GroupByBuilder
{
    /**
     * the query this builder works on
     */
    private ReportQuery $query;

    /**
     * keeps the query to build
     * @param ReportQuery $query
     */
    public function __construct(ReportQuery $query)
    {
        $this->query = $query;
    }

    /**
     * marks the query as grouped when a list field is grouped or an additional group by is given
     * @param array|string|null $additionalGroupBy
     * @return void
     */
    public function checkGroupBy(array|string|null $additionalGroupBy = []): void
    {
        #2013-07-22 always an array .. cuased issues on MSSQL and Oracle
        if (is_array($additionalGroupBy) && count($additionalGroupBy) > 0) {
            $this->query->isGrouped = true;
        } else {
            foreach ($this->query->listArray as $thisList) {
                if ($thisList['groupby'] != 'no') {
                    $this->query->isGrouped = true;
                }
            }
        }
        if ($this->query->isGrouped)
            foreach ($this->query->listArray as $listArrayIndex => $thisList) {
                if ($thisList['groupby'] == 'no' && !SpiceConfig::getInstance()->config['KReports']['olderMySqlVersion'] && /*(\SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory::getInstance()->dbType == 'mssql' || \SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory::getInstance()->dbType == 'oci8') &&*/ $this->query->evalSQLFunctions && ($thisList['sqlfunction'] == '' || $thisList['sqlfunction'] == '-'))
                    $this->query->listArray[$listArrayIndex]['sqlfunction'] = 'MIN';
            }
    }

    /**
     * builds the GROUP BY clause
     * @param array|string|null $additionalGroupBy
     * @return void
     */
    public function build(array|string|null $additionalGroupBy = []): void
    {
$db = DBManagerFactory::getInstance();

        /*
         * Block to build the Group By Clause
         */
        # build Group By
        reset($this->query->listArray);

        # empty String
        $this->query->groupbyString = '';
        if (is_array($additionalGroupBy)) {
            foreach ($additionalGroupBy as $thisFieldData){
                if(is_array($thisFieldData)) {
                    $groupedFields[] = $thisFieldData['fieldid'];
                } else{
                    $groupedFields[] = $thisFieldData;
                }
            }
        } else
            $additionalGroupBy = [];

        if (is_array($this->query->listArray)) {

            foreach ($this->query->listArray as $thisList) {
                # 2011-03-25 add check on exclusive grouping - called from the tree
                if ((!$this->query->exclusiveGroupinbgByAddParams && $thisList['groupby'] != 'no') || in_array($thisList['fieldid'], $additionalGroupBy)) {

                    if ($this->query->groupbyString == '')
                        $this->query->groupbyString .= 'GROUP BY ';
                    else
                        $this->query->groupbyString .= ', ';

                    $fieldName = substr($thisList['path'], strrpos($thisList['path'], "::") + 2, strlen($thisList['path']));
                    $pathName = substr($thisList['path'], 0, strrpos($thisList['path'], "::"));

                    $fieldArray = explode(':', $fieldName);

                    if ((isset($thisList['fixedvalue']) && $thisList['fixedvalue'] != '') || $this->query->groupByFieldID)
                        $this->query->groupbyString .= $thisList['fieldid'];
                    else {
                        $this->query->groupbyString .= $this->query->getFieldExpression($pathName, $fieldArray[1], $thisList['fieldid']);
                    }

                }
            }
        }

    }
}
