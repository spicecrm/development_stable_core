<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder;

use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * resolves the paths of the list and where fields of a report query into the join segments and builds its FROM clause
 */
class JoinResolver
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
     * the SQL join of a join type of the report
     * @param string|null $jointype optional, required or notexisting
     * @return string|null
     */
    private function switchJoinType(?string $jointype): ?string
    {
        # TODO handle not existing join type
        switch ($jointype) {
            case "optional":
                return ' LEFT JOIN ';
                break;
            case "required":
                return ' INNER JOIN ';
                break;
            case "notexisting":
                return '';
                break;
        }
    }

    /**
     * collects the table paths of the where and list fields with their join type
     * @return void
     */
    public function buildPath(): void
    {

        if ((is_array($this->query->whereArray) && count($this->query->whereArray) > 0) || (is_array($this->query->listArray) && count($this->query->listArray) > 0)) {
            /*
             * Build the path array with all valid comkbinations (basically joins we can meet
             */
            # collect Path entries for the Where Clauses
            if (!is_array($this->query->whereArray))
                $this->query->whereArray = [];
            foreach ($this->query->whereArray as $thisWhere) {
                $flagNotExists = false;
                if (is_array($this->query->whereGroupsArray)) {
                    reset($this->query->whereGroupsArray);
                    foreach ($this->query->whereGroupsArray as $thisWhereGroupEntry) {
                        if ($thisWhereGroupEntry['id'] == $thisWhere['groupid'] && array_key_exists('notexists', $thisWhereGroupEntry) && $thisWhereGroupEntry['notexists'] == '1')
                            $flagNotExists = false;
                    }
                }
                $this->addPath($thisWhere['path'], $this->switchJoinType($thisWhere['jointype']));
            }

            # same for the List Clauses
            foreach ($this->query->listArray as $thisListEntry) {
                $this->addPath($thisListEntry['path'], $this->switchJoinType($thisListEntry['jointype']));
            }
        }
    }

    /**
     * adds a path and every path above it, keeping the stricter join type
     * @param string|null $path
     * @param string|null $jointype
     * @return void
     */
    private function addPath(?string $path, ?string $jointype): void
    {
        if ($path != '') {
            $fieldPos = strpos($path, "::field");
            $path = substr($path, 0, $fieldPos);

            if (!isset($this->query->tablePath[$path])) {
                $this->query->tablePath[$path] = $jointype;
            } else {
                if ($this->query->tablePath[$path] == '' || ($this->query->tablePath[$path] == 'LEFT JOIN' && $jointype == 'INNER JOIN'))
                    $this->query->tablePath[$path] = $jointype;
            }

            # check if we have more to add
            # required if we have roiutes where there is no field used in between
            # search for a separator from the end and add the path if we do not yet know it
            # the join build will pick this up in the next step
            while ($sepPos = strrpos($path, "::")) {
                # cut down the path
                $path = substr($path, 0, $sepPos);

                # see if we have to add the path
                if (!isset($this->query->tablePath[$path])) {
                    $this->query->tablePath[$path] = $jointype;
                } else {
                    if ($this->query->tablePath[$path] == '' || ($this->query->tablePath[$path] == 'LEFT JOIN' && $jointype == 'INNER JOIN'))
                        $this->query->tablePath[$path] = $jointype;
                }
            }
        }
    }

    /**
     * builds the join segments and the FROM clause, adding the ACL restrictions to the where clause
     * @return void
     */
    public function buildFromString(): void
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        # Create a root GUID
        $this->query->rootGuid = ReportQuery::randomAlias();

        $this->query->joinSegments = [];
        $this->query->maxDepth = 0;

        $kOrgUnits = false;

        #check if we do the Org Check

        /*
         * Build the array for the joins based on the various Path we have
         */
        if (count($this->query->tablePath) > 0)
            foreach ($this->query->tablePath as $thisPath => $thisPathJoinType) {
                # Process backcutting until we have found the node going upwards
                # in the segments array or we are on the root segment
                # (when no '::' can be found)
                if (substr_count($thisPath, '::') > $this->query->maxDepth)
                    $this->query->maxDepth = substr_count($thisPath, '::');

                while (strpos($thisPath, '::') && !isset($this->query->joinSegments[$thisPath])) {
                    # add the segment to the segments table
                    $this->query->joinSegments[$thisPath] = array('alias' => ReportQuery::randomAlias(), 'linkalias' => ReportQuery::randomAlias(), 'level' => substr_count($thisPath, '::'), 'jointype' => $thisPathJoinType);

                    $thisPath = substr($thisPath, strrpos($thisPath, "::"));
                }
            }

        # Get the main Table we select from
        $this->query->fromString = 'FROM ' . $this->query->getTableForModule($this->query->root_module) . ' ' . $this->query->rootGuid;
        # check if this is an array so we need to add joins ...
        # add an entry for the root Object ...
        # needed as reference for the GUID
        $this->query->joinSegments['root:' . $this->query->root_module] = array('alias' => $this->query->rootGuid, 'level' => 0);

        $this->query->joinSegments['root:' . $this->query->root_module]['object'] = BeanFactory::getBean($this->query->root_module);

        # changed so we spport teams in Pro
        if ($this->query->authChecklevel != 'none') {
            $selectArray = array('where' => '', 'from' => '', 'select' => '');
            if(method_exists(SpiceACL::getInstance(), 'addACLAccessToListArray'))
                SpiceACL::getInstance()->addACLAccessToListArray($selectArray, $this->query->joinSegments['root:' . $this->query->root_module]['object'], $this->query->joinSegments['root:' . $this->query->root_module]['alias'], true);
            if (!empty($selectArray['where'])) {
                if (empty($this->query->whereString)) {
                    $this->query->whereString = " " . $selectArray['where'] . " ";
                } else {
                    $this->query->whereString .= " AND " . $selectArray['where'] . " ";
                }
            }
            if (!empty($selectArray['join'])) {
                $this->query->fromString .= ' ' . $selectArray['join'] . ' ';
            }
        }

        # Index to iterate through the join table building the joins
        # from the root object outward going
        $levelCounter = 1;
        if (is_array($this->query->joinSegments)) {

            while ($levelCounter <= $this->query->maxDepth) {
                # set the array back to the first element in the array
                reset($this->query->joinSegments);

                foreach ($this->query->joinSegments as $thisPath => $thisPathDetails) {
                    # process only entries for the respective levels
                    if ($thisPathDetails['level'] == $levelCounter) {
                        # get the last enrty and the one before and the relevant arrays
                        $rightPath = substr($thisPath, strrpos($thisPath, "::") + 2, strlen($thisPath));
                        $leftPath = substr($thisPath, 0, strrpos($thisPath, "::"));

                        # explode into the relevant arrays
                        $rightArray = explode(':', $rightPath);
                        $leftArray = explode(':', $leftPath);

                        # 2011-07-21 add check for audit records
                        if ($rightArray[2] == 'audit') {
                            #handle audit link
                            $this->query->fromString .= $thisPathJoinType . $this->query->joinSegments[$leftPath]['object']->_tablename . '_audit ' . $this->query->joinSegments[$thisPath]['alias'] . ' ON ' . $this->query->joinSegments[$thisPath]['alias'] . '.parent_id = ' . $this->query->joinSegments[$leftPath]['alias'] . '.id';
                        } //2011-08-17 reacht to a relationship record and replace the alias in the path
                        elseif ($rightArray[0] == 'relationship') {
                            # set alias for the path to the linkalias of the connected bean
                            $this->query->joinSegments[$thisPath]['alias'] = $this->query->joinSegments[$leftPath]['linkalias'];
                        } //2013-01-09 add support for Studio Relate Fields
                        elseif ($rightArray[0] == 'relate') {
                            #left Path Object must be set since we process from the top
                            if ($this->query->joinSegments[$leftPath]['object']->_module != $rightArray[1]) {
                                 die('fatal Error in Join');
                            }

                            if(in_array($rightArray[2], ['assigned_user_id', 'created_by', 'modified_user_id'])){
                                $this->query->joinSegments[$thisPath]['object'] = BeanFactory::getBean('Users');
                                # join on the id = relate id .. on _cstm if custom field .. on main if regular
                                $this->query->fromString .= ' ' . $thisPathDetails['jointype'] . ' ' . $this->query->joinSegments[$thisPath]['object']->_tablename . ' AS ' . $this->query->joinSegments[$thisPath]['alias'] . ' ON ' . $this->query->joinSegments[$thisPath]['alias'] . '.id=' . ($this->query->joinSegments[$leftPath]['object']->field_defs[$this->query->joinSegments[$leftPath]['object']->field_defs[$rightArray[2]]['id_name']]['source'] == 'custom_fields' ? $this->query->joinSegments[$leftPath]['customjoin'] : $this->query->joinSegments[$leftPath]['alias']) . '.' . $this->query->joinSegments[$leftPath]['object']->field_defs[$rightArray[2]]['name'] . ' ';
                            }
                            else {
                                # load the module on the right hand side
                                $this->query->joinSegments[$thisPath]['object'] = BeanFactory::getBean($this->query->joinSegments[$leftPath]['object']->field_defs[$rightArray[2]]['module']);

                                # join on the id = relate id .. on _cstm if custom field .. on main if regular
                                $this->query->fromString .= ' ' . $thisPathDetails['jointype'] . ' ' . $this->query->joinSegments[$thisPath]['object']->_tablename . ' AS ' . $this->query->joinSegments[$thisPath]['alias'] . ' ON ' . $this->query->joinSegments[$thisPath]['alias'] . '.id=' . ($this->query->joinSegments[$leftPath]['object']->field_defs[$this->query->joinSegments[$leftPath]['object']->field_defs[$rightArray[2]]['id_name']]['source'] == 'custom_fields' ? $this->query->joinSegments[$leftPath]['customjoin'] : $this->query->joinSegments[$leftPath]['alias']) . '.' . $this->query->joinSegments[$leftPath]['object']->field_defs[$rightArray[2]]['id_name'] . ' ';
                            }
                        } else {
                            if ($this->query->joinSegments[$leftPath]['object']->_module != $rightArray[1]) {
                               die('fatal Error in Join ' . $thisPath);
                            }

                            # load the relationship .. resp link
                            $this->query->joinSegments[$leftPath]['object']->load_relationship($rightArray[2]);
                            # set aliases for left and right .. will be processed properly anyway in the build of the link
                            # ... funny enough so
                            #PHP7 - 5.6 COMPAT: used created variable as dynamic property name
                            $rightArrayEl = $rightArray[2];

                            #2011-12-29 check if we have a jointpye
                            if ($thisPathDetails['jointype'] != '') {
                                #2011-12-29 see if the relationship vuilds on a custom field
                                if (isset($this->query->joinSegments[$leftPath]['object']->field_defs[$this->query->joinSegments[$leftPath]['object']->$rightArrayEl->_relationship->rhs_key]['source']) && ($this->query->joinSegments[$leftPath]['object']->field_defs[$this->query->joinSegments[$leftPath]['object']->$rightArrayEl->_relationship->rhs_key]['source'] == 'custom_fields' || $this->query->joinSegments[$leftPath]['object']->field_defs[$this->query->joinSegments[$leftPath]['object']->$rightArrayEl->_relationship->lhs_key]['source'] == 'custom_fields')) { ////$rightArray[2]
                                    $join_params = array(
                                        'join_type' => $thisPathDetails['jointype'],
                                        'right_join_table_alias' => $this->query->joinSegments[$leftPath]['customjoin'],
                                        'left_join_table_alias' => $this->query->joinSegments[$leftPath]['customjoin'],
                                        'join_table_link_alias' => $this->query->joinSegments[$thisPath]['linkalias'], // ReportQuery::randomAlias() ,
                                        'join_table_alias' => $this->query->joinSegments[$thisPath]['alias']
                                    );
                                } else {
                                    $join_params = array(
                                        'join_type' => $thisPathDetails['jointype'],
                                        'right_join_table_alias' => $this->query->joinSegments[$leftPath]['alias'],
                                        'left_join_table_alias' => $this->query->joinSegments[$leftPath]['alias'],
                                        'join_table_link_alias' => $this->query->joinSegments[$thisPath]['linkalias'], // ReportQuery::randomAlias() ,
                                        'join_table_alias' => $this->query->joinSegments[$thisPath]['alias']
                                    );
                                }

                                #2010-09-09 Bug to handle left side join relationship
                                if (isset($this->query->joinSegments[$leftPath]['object']->field_defs[$rightArray[2]]['side']) && $this->query->joinSegments[$leftPath]['object']->field_defs[$rightArray[2]]['side'] == 'left' && !$this->query->joinSegments[$leftPath]['object']->$rightArray[2]->_swap_sides)
                                    $this->query->joinSegments[$leftPath]['object']->$rightArrayEl->_swap_sides = true; //$rightArray[2]

                                $linkJoin = $this->query->joinSegments[$leftPath]['object']->$rightArrayEl->getJoin($join_params); //$rightArray[2]

                                $this->query->fromString .= ' ' . $linkJoin;
                            }
                            # load the module on the right hand side
                            $this->query->joinSegments[$thisPath]['object'] = BeanFactory::getBean($this->query->joinSegments[$leftPath]['object']->$rightArrayEl->getRelatedModuleName()); //$rightArray[2]

                            #bugfix 2010-08-19, respect ACL role access for owner reuqired in select
                            if ($this->query->joinSegments[$leftPath]['object']->bean_implements('ACL') && SpiceACL::getInstance()->requireOwner($this->query->joinSegments[$leftPath]['object']->_module, 'list')) {
                                #2013-02-22 missing check if we have a wherestring at all
                                if ($this->query->whereString != '')
                                    $this->query->whereString .= ' AND ';
                                $this->query->whereString .= $this->query->joinSegments[$leftPath]['alias'] . '.assigned_user_id=\'' . $current_user->id . '\'';
                            }

                            # append join for Orgobjects if Object is OrgManaged
                            if ($this->query->authChecklevel != 'none' && $this->query->authChecklevel != 'top') {
                                $selectArray = array('where' => '', 'from' => '', 'select' => '');
                                if(method_exists(SpiceACL::getInstance(), 'addACLAccessToListArray'))
                                    SpiceACL::getInstance()->addACLAccessToListArray($selectArray, $this->query->joinSegments['root:' . $this->query->root_module]['object'], $this->query->joinSegments['root:' . $this->query->root_module]['alias'], true);
                                if (!empty($selectArray['where'])) {
                                    if (empty($this->query->whereString)) {
                                        $this->query->whereString = " " . $selectArray['where'] . " ";
                                    } else {
                                        $this->query->whereString .= " AND " . $selectArray['where'] . " ";
                                    }
                                }
                                if (!empty($selectArray['join'])) {
                                    $this->query->fromString .= ' ' . $selectArray['join'] . ' ';
                                }
                            }
                        }
                    }
                }

                # increase Counter to tackle next level
                $levelCounter++;
            }
        }
    }
}
