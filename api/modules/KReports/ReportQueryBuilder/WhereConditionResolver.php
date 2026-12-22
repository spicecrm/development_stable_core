<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportQueryBuilder;

use DateTime;
use DateTimeZone;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\modules\KReports\KReportConfiguration;

/**
 * resolves the where conditions of a report before the query is built: parent assignments, request overrides, contexts, report functions, references and ignored conditions
 */
class WhereConditionResolver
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
     * resolves parent assignments, request overrides, contexts, registered report functions and references on the where conditions of the builder, and drops the ignored ones
     * @return void
     */
    public function resolve(): void
    {

        # 2011-10-17 array for ereferences
        $referencedFields = [];
        $referencingFields = [];

        # handle parent bean assignments and see if we need to handle references
        reset($this->builder->whereArray);
        foreach ($this->builder->whereArray as $originalKey => $originalData) {

            # 2011-10-17 build reference arrays
            if (array_key_exists('reference', $originalData) && $originalData['reference'] != '') {
                $referencedFields[$originalData['reference']] = $originalKey;
            }
            if ($originalData['operator'] == 'reference') {
                $referencingFields[$originalKey] = $originalData['value'];
            }

            if ($originalData['operator'] == 'parent_assign') {
                if (!isset($this->builder->addParams['parentbean'])
                ) {
                    unset($this->builder->whereArray[$originalKey]);
                } else {
                    # get the value from the parentbean
                    $fieldName = (empty($originalData['valuekey']) ? 'id' : $originalData['valuekey']);
                    $thisNewValue = $this->builder->addParams['parentbean']->$fieldName;

                    #set the value
                    $this->builder->whereArray[$originalKey]['operator'] = 'equals';
                    $this->builder->whereArray[$originalKey]['value'] = $thisNewValue;
                    $this->builder->whereArray[$originalKey]['valuekey'] = $thisNewValue;
                }
            }
        }

        # handle whereoverride
        if (is_array($this->builder->whereOverrideArray)) {
            foreach ($this->builder->whereOverrideArray as $overrideKey => $overrideData) {
                reset($this->builder->whereArray);
                foreach ($this->builder->whereArray as $originalKey => $originalData) {
                    if ($originalData['fieldid'] == $overrideData['fieldid']) {
                        # bug 2011-03-12 move corresponding fields
                        $transferFields = ['operator', 'value', 'valuekey', 'valueto', 'valuetokey', 'usereditable'];
                        foreach ($transferFields as $thisFieldName) {
                            $this->builder->whereArray[$originalKey][$thisFieldName] = $overrideData[$thisFieldName];
                        }
                        # need to exit the while loop
                    }
                }
            }
        }

        # handle context and other things
        foreach ($this->builder->whereArray as $whereId => $whereArrayEntry) {

            # 2012-09-19 set valuto and valuekey if not set
            if (!isset($whereArrayEntry['valueto']))
                $this->builder->whereArray[$whereId]['valueto'] = '';
            if (!isset($whereArrayEntry['valuetokey']))
                $this->builder->whereArray[$whereId]['valuetokey'] = '';

            # do time handling treating passed in values as User Timezone converting to UTS
            if($whereArrayEntry['type'] == 'datetime' && $whereArrayEntry['operator'] != 'reference'){
                $userTimezZone = AuthenticationController::getInstance()->getCurrentUser()->getPreference('timezone');
                # check on format
                if($whereArrayEntry['valuekey'] != ''){
                    $fromFormat = 'Y-m-d H:i:s';
                    if(strlen($whereArrayEntry['valuekey']) <= 10){
                        $fromFormat = 'Y-m-d';
                    }
                    $valuefromdate = DateTime::createFromFormat($fromFormat, $whereArrayEntry['valuekey'], new DateTimeZone($userTimezZone));
                    $valuefromdate->setTimezone(new DateTimeZone('UTC'));
                    $this->builder->whereArray[$whereId]['valuekey'] = $valuefromdate->format('Y-m-d H:i:s');
                    $this->builder->whereArray[$whereId]['value'] = $valuefromdate->format('Y-m-d H:i:s');
                }
                if($whereArrayEntry['valuetokey'] != ''){
                    $valuetodate = DateTime::createFromFormat($fromFormat, $whereArrayEntry['valuetokey'],  new DateTimeZone($userTimezZone));
                    $valuetodate->setTimezone(new DateTimeZone('UTC'));
                    $this->builder->whereArray[$whereId]['valuetokey'] = $valuetodate->format('Y-m-d H:i:s');
                    $this->builder->whereArray[$whereId]['valueto'] = $valuetodate->format('Y-m-d H:i:s');
                }
            }

            # check context
            if (array_key_exists('context', $whereArrayEntry) && $whereArrayEntry['context'] != '') { // && trim($whereArrayEntry['context']) != $this->builder->queryContext)
                # by default we delte unless we find a matching context
                $keepCondition = false;

                # build an array with entries
                $thisWhereConditionContextArray = $this->builder->contextToArray($whereArrayEntry['context']);

                foreach ($thisWhereConditionContextArray as $thisContextEntry) {
                    if (in_array($thisContextEntry, $this->builder->queryContext))
                        $keepCondition = true;
                }

                if (!$keepCondition)
                    unset($this->builder->whereArray[$whereId]);
            }

            # see if we need to evaluate based on usereditable setting
            if ($whereArrayEntry['usereditable'] == 'yo2')
                unset($this->builder->whereArray[$whereId]); //['operator'] = 'ignore';

            # 2011-03-25 added function to be evaluated
            if ($whereArrayEntry['operator'] == 'function') {
                # the function name can come from the request (whereOverride), so only registered report functions are called
                $whereFunction = is_string($whereArrayEntry['valuekey']) ? (KReportConfiguration::getWhereFunctions()[$whereArrayEntry['valuekey']] ?? null) : null;
                $method = $whereFunction ? explode('::', $whereFunction['method']) : [];
                if (count($method) == 2 && is_callable($method)) {
                    $this->builder->whereArray[$whereId]['operator'] = '';
                    $this->builder->whereArray[$whereId]['value'] = '';
                    $this->builder->whereArray[$whereId]['valuekey'] = '';
                    $opReturn = call_user_func($method, $whereArrayEntry);
                    if (is_array($opReturn) && count($opReturn) > 0) {
                        foreach ($opReturn as $thisOpField => $thisOpValue)
                            $this->builder->whereArray[$whereId][$thisOpField] = $thisOpValue;
                    } else
                        unset($this->builder->whereArray[$whereId]);
                } else {
                    # delete the condition if the function is not registered
                    unset($this->builder->whereArray[$whereId]);
                }

            }
        }

        #2011-10-17 manage references
        foreach ($referencingFields as $originalKey => $referenceValue) {
            if (isset($referencedFields[$referenceValue]) && isset($this->builder->whereArray[$referencedFields[$referenceValue]])) {
                $this->builder->whereArray[$originalKey]['operator'] = $this->builder->whereArray[$referencedFields[$referenceValue]]['operator'];
                $this->builder->whereArray[$originalKey]['value'] = $this->builder->whereArray[$referencedFields[$referenceValue]]['value'];
                $this->builder->whereArray[$originalKey]['valuekey'] = $this->builder->whereArray[$referencedFields[$referenceValue]]['valuekey'];
                $this->builder->whereArray[$originalKey]['valueto'] = $this->builder->whereArray[$referencedFields[$referenceValue]]['valueto'];
                $this->builder->whereArray[$originalKey]['valuetokey'] = $this->builder->whereArray[$referencedFields[$referenceValue]]['valuetokey'];
            } elseif(!$this->builder->dynamicoptions) //fix 2018-02-22 for KReportQuery referencefields looping
                unset($this->builder->whereArray[$originalKey]);
        }

        # bugfix 2012-02-24
        # handle the ignore settings ... messes upo joins
        foreach ($this->builder->whereArray as $whereId => $whereArrayEntry) {
            # bugfix 2012-08-07 .. refertence to wrong array entry
            if ($whereArrayEntry['operator'] == 'ignore') {
                unset($this->builder->whereArray[$whereId]);
            }
        }

        # bugifx 2011-04-01
        # renumber the array so we make sure we start at 0 again
        $this->builder->whereArray = array_values($this->builder->whereArray);
    }
}
