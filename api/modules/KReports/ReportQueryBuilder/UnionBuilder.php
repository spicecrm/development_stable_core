<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * builds the statement of a report over unions: one query per module, selected together and wrapped in a select that groups, sorts and pages the union
 */
class UnionBuilder
{
    /**
     * the query builder this part works for
     */
    private ReportQueryBuilder $builder;

    /**
     * keeps the query builder
     * @param ReportQueryBuilder $builder
     */
    public function __construct(ReportQueryBuilder $builder)
    {
        $this->builder = $builder;
    }

    /**
     * builds the queries of the root and every union, combines them and sets the count and total selects of the builder
     * @param array $unionArrayNew the unions of the report with unionid and module
     * @return string the statement
     * @throws \InvalidArgumentException when a runtime filter is not allowed
     * @throws \Exception when a DateInterval for a month, quarter or year operator cannot be built
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception when a condition operator is misconfigured, its handler class cannot be loaded
     */
    public function build(array $unionArrayNew): string
    {
        # handle root module
        # filter the array to only have root
        $i = 0;
        $this->builder->queryArray['root']['whereArray'] = [];
        while ($i < count($this->builder->whereArray)) {
            if ($this->builder->whereArray[$i]['unionid'] == 'root')
                $this->builder->queryArray['root']['whereArray'][] = $this->builder->whereArray[$i];
            $i++;
        }

        $i = 0;
        $this->builder->queryArray['root']['whereGroupsArray'] = [];
        while ($i < count($this->builder->whereGroupsArray)) {
            if ($this->builder->whereGroupsArray[$i]['unionid'] == 'root')
                $this->builder->queryArray['root']['whereGroupsArray'][] = $this->builder->whereGroupsArray[$i];
            $i++;
        }

        $this->builder->queryArray['root']['kQuery'] = $this->builder->createRootQuery($this->builder->queryArray['root']['whereArray'], $this->builder->queryArray['root']['whereGroupsArray']);

        # set union ID & groupings as well as order clause to be by ID
        $this->builder->queryArray['root']['kQuery']->unionId = 'root';
        $this->builder->queryArray['root']['kQuery']->orderByFieldID = true;
        $this->builder->queryArray['root']['kQuery']->groupByFieldID = true;

        # build the query Strings for the root Query
        $this->builder->queryArray['root']['kQuery']->buildQueryStrings();
        $this->builder->fieldNameMap = $this->builder->queryArray['root']['kQuery']->fieldNameMap;

        foreach ($unionArrayNew as $thisUnionArrayEntry) {

            $thisUnionId = $thisUnionArrayEntry['unionid'];
            $thisUnionModule = $thisUnionArrayEntry['module'];

            #filter where and where groups
            $i = 0;
            $this->builder->queryArray[$thisUnionId]['whereArray'] = [];
            while ($i < count($this->builder->whereArray)) {
                if ($this->builder->whereArray[$i]['unionid'] == $thisUnionId) {
                    $this->builder->queryArray[$thisUnionId]['whereArray'][] = $this->builder->whereArray[$i];
                    # replace the beginning of the string to make it root
                    $newPath = preg_replace('/unionroot::/', '', $this->builder->queryArray[$thisUnionId]['whereArray'][count($this->builder->queryArray[$thisUnionId]['whereArray']) - 1]['path']);
                    $newPath = preg_replace('/union[A-Za-z0-9]*:/', 'root:', $newPath);
                    $this->builder->queryArray[$thisUnionId]['whereArray'][count($this->builder->queryArray[$thisUnionId]['whereArray']) - 1]['path'] = $newPath;
                }
                $i++;
            }

            $i = 0;
            $this->builder->queryArray[$thisUnionId]['whereGroupsArray'] = [];
            while ($i < count($this->builder->whereGroupsArray)) {
                if ($this->builder->whereGroupsArray[$i]['unionid'] == $thisUnionId)
                    $this->builder->queryArray[$thisUnionId]['whereGroupsArray'][] = $this->builder->whereGroupsArray[$i];
                $i++;
            }

            #build the list array for this union
            $i = 0;
            while ($i < count($this->builder->listArray)) {
                $this->builder->queryArray[$thisUnionId]['listArray'][$i] = $this->builder->listArray[$i];

                foreach ($this->builder->unionListArray as $thisUnionListEntryId => $thisUnionListEntry) {
                    if ($thisUnionListEntry['joinid'] == $thisUnionId && $thisUnionListEntry['fieldid'] == $this->builder->listArray[$i]['fieldid']) {
                        # we have a match
                        if ($thisUnionListEntry['unionfieldpath'] != '' && (!isset($thisUnionListEntry['fixedvalue']) || $thisUnionListEntry['fixedvalue'] == '')) {
                            # also replace the union id with the new root in the fieldpath ...
                            # the union entry is root in the new subquery

                            $newPath = preg_replace('/unionroot::/', '', $thisUnionListEntry['unionfieldpath']);
                            $newPath = preg_replace('/union' . $thisUnionId . '/', 'root', $newPath);
                            $this->builder->queryArray[$thisUnionId]['listArray'][$i]['path'] = $newPath;

                            # make sure we also replace the fixed value
                            $this->builder->queryArray[$thisUnionId]['listArray'][$i]['fixedvalue'] = '';
                        } else {
                            #reset the path in any case
                            # 2012-09-23 ... not sure why this was commented out ... put it in again to avoid fatal error in join
                            # 2012-10-14 ... required for field type ... esp. currency ... need to fix this otherways
                            $this->builder->queryArray[$thisUnionId]['listArray'][$i]['path'] = '';

                            # set a fixed value to '-' if we do not have a fixed value
                            # TODO: change query logic to adopt to empty field if no path is set and then take the fixed value ''

                            if (isset($thisUnionListEntry['fixedvalue']) && $thisUnionListEntry['fixedvalue'] != '')
                                $this->builder->queryArray[$thisUnionId]['listArray'][$i]['fixedvalue'] = $thisUnionListEntry['fixedvalue'];
                            else
                                $this->builder->queryArray[$thisUnionId]['listArray'][$i]['fixedvalue'] = '-';
                        }
                    }
                }

                $i++;
                # find the entry in the unionlist fields array
            }

            $this->builder->queryArray[$thisUnionId]['kQuery'] = $this->builder->createQuery($thisUnionModule, $this->builder->queryArray[$thisUnionId]['listArray'], $this->builder->queryArray[$thisUnionId]['whereArray'], $this->builder->queryArray[$thisUnionId]['whereGroupsArray']);

            # 2012-11-04 set the root fields name map
            # so we know if a field is a cur field
            $this->builder->queryArray[$thisUnionId]['kQuery']->rootfieldNameMap = $this->builder->queryArray['root']['kQuery']->fieldNameMap;

            # set the unionid & grouping as well as order clause
            $this->builder->queryArray[$thisUnionId]['kQuery']->unionId = $thisUnionId;
            $this->builder->queryArray[$thisUnionId]['kQuery']->orderByFieldID = true;
            $this->builder->queryArray[$thisUnionId]['kQuery']->groupByFieldID = true;

            # build the query strings
            $this->builder->queryArray[$thisUnionId]['kQuery']->buildQueryStrings();
        }

        # enrich the kqueries by all joinsegments and reporcess the select to get all join segments in (nned that for the ids for the various records
        $totalJoinSegments = [];
        foreach ($this->builder->queryArray as $thisUnionId => $thisUnionQuery) {
            foreach ($thisUnionQuery['kQuery']->joinSegments as $thisPath => $thisPathProperties) {
                $totalJoinSegments[$thisPathProperties['alias']] = ['level' => $thisPathProperties['level'], 'path' => $thisPath, 'unionid' => $thisUnionId];
            }
        }

        # rebuild all select strings
        # first for root
        $this->builder->queryArray['root']['kQuery']->buildSelectString($totalJoinSegments);
        # then for all the joins
        foreach ($unionArrayNew as $thisUnionArrayEntry) {
            $this->builder->queryArray[$thisUnionArrayEntry['unionid']]['kQuery']->buildSelectString($totalJoinSegments);
        }

        # build the root string
        $queryString = '';
        foreach ($this->builder->queryArray as $id => $queryArrayData) {
            if ($queryString != '')
                $queryString .= ' UNION ';
            $queryString .= $queryArrayData['kQuery']->selectString . ' ' . $queryArrayData['kQuery']->fromString . ' ' . $queryArrayData['kQuery']->whereString . ' ' . $queryArrayData['kQuery']->groupbyString;
        }
        $fullQuery = $queryString;

        # specific Union handling
        # $queryString .= ' ' . /*$this->builder->queryArray['root']['kQuery']->groupbyString .*/ ' ' . $this->builder->queryArray['root']['kQuery']->havingString . ' ' . $this->builder->queryArray['root']['kQuery']->orderbyString;
        # changes for MSSQL Support see if we need to limit the query
        # get a sort string by ID
        $this->builder->queryArray['root']['kQuery']->orderByFieldID = true;
        $this->builder->queryArray['root']['kQuery']->buildOrderByString();

        if (isset($this->builder->addParams['start']) && isset($this->builder->addParams['limit'])) {
            # add a count query
            # build a limited query
            switch (DBManagerFactory::getInstance()->dbType) {
                case 'mssql':
                    $this->builder->countSelectString = 'SELECT COUNT(spicerecordid) as totalCount from (' . $queryString . ') as origCountSQL';
                    $limitSelect = preg_replace('/SELECT/', 'SELECT row_number() OVER(' . $this->builder->queryArray['root']['kQuery']->orderbyString . ') AS row_number, ', $this->builder->queryArray['root']['kQuery']->unionSelectString);
                    $queryString = 'SELECT TOP(' . $this->builder->addParams['limit'] . ') * FROM (' . $limitSelect . ' FROM (' . $queryString . ') unionResult ' . $this->builder->queryArray['root']['kQuery']->groupbyString . ') AS topSelect WHERE row_number > ' . $this->builder->addParams['start'];
                    break;
                case 'oci8':
                    $this->builder->countSelectString = 'SELECT COUNT(*) as totalCount from (' . $queryString . ') ';
                    $queryString = "SELECT * FROM (
				SELECT sorted_tmp.*, ROWNUM AS rnum FROM (" . $this->builder->queryArray['root']['kQuery']->unionSelectString . ' FROM (' . $queryString . ') unionResult ' . $this->builder->queryArray['root']['kQuery']->groupbyString . ' ' . $this->builder->queryArray['root']['kQuery']->havingString . ' ' . $this->builder->queryArray['root']['kQuery']->orderbyString . ") sorted_tmp 
				WHERE ROWNUM <= " . ($this->builder->addParams['start'] + $this->builder->addParams['limit'] - 1) . ") 
				WHERE rnum >= " . $this->builder->addParams['start'];
                    break;
                case 'pgsql':
                    # postgres keeps the alias case only when it is quoted, and spells the limit the other way round
                    $this->builder->countSelectString = 'SELECT COUNT(spicerecordid) as "totalCount" from (' . $queryString . ') as origCountSQL';
                    $queryString = $this->builder->queryArray['root']['kQuery']->unionSelectString . ' FROM (' . $queryString . ') unionResult ' . $this->builder->queryArray['root']['kQuery']->groupbyString . ' ' . $this->builder->queryArray['root']['kQuery']->havingString . ' ' . $this->builder->queryArray['root']['kQuery']->orderbyString . ' LIMIT ' . $this->builder->addParams['limit'] . ' OFFSET ' . $this->builder->addParams['start'];
                    break;
                case 'mysql':
                    $this->builder->countSelectString = 'SELECT COUNT(spicerecordid) as totalCount from (' . $queryString . ') as origCountSQL';
                    $queryString = $this->builder->queryArray['root']['kQuery']->unionSelectString . ' FROM (' . $queryString . ') unionResult ' . $this->builder->queryArray['root']['kQuery']->groupbyString . ' ' . $this->builder->queryArray['root']['kQuery']->havingString . ' ' . $this->builder->queryArray['root']['kQuery']->orderbyString . ' LIMIT ' . $this->builder->addParams['start'] . ',' . $this->builder->addParams['limit'];
                    break;
            }
        } else {
            switch (DBManagerFactory::getInstance()->dbType) {
                case 'mssql':
                    $this->builder->countSelectString = 'SELECT COUNT(*) as totalCount from (' . $queryString . ') as origCountSQL';
                    break;
                case 'oci8':
                    $this->builder->countSelectString = 'SELECT COUNT(*) as totalCount from (' . $queryString . ')';
                    break;
                case 'pgsql':
                    $this->builder->countSelectString = 'SELECT COUNT(spicerecordid) as "totalCount" from (' . $queryString . ') as origCountSQL';
                    break;
                default:
                    $this->builder->countSelectString = 'SELECT COUNT(spicerecordid) as totalCount from (' . $queryString . ') as origCountSQL';
            }
            $queryString = $this->builder->queryArray['root']['kQuery']->unionSelectString . ' FROM (' . $queryString . ') unionResult ' . $this->builder->queryArray['root']['kQuery']->groupbyString . ' ' . $this->builder->queryArray['root']['kQuery']->havingString . ' ' . $this->builder->queryArray['root']['kQuery']->orderbyString;
        }
        # build the unions
        # build the total Select Sting if we need to calculate Percentage Values
        $this->builder->buildTotalSelectString($fullQuery);

        return $queryString;
    }
}
