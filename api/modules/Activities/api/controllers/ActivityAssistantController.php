<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Activities\api\controllers;

use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\Activities\ActivityAssistant;

/**
 * the endpoints of the Activity Assistant of the current user
 */
class ActivityAssistantController
{
    /**
     * the assistant items of the current user matching the selection of the filter panel, with the aggregations of the panel
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception when elastic cannot be reached
     */
    public function getItems(Request $req, Response $res, array $args): Response
    {
        $params = $req->getQueryParams();

        $selection = [];
        foreach (['modules', 'due', 'parents', 'roles'] as $facet) {
            if (!empty($params[$facet])) $selection[$facet] = explode(',', $params[$facet]);
        }

        return $res->withJson((new ActivityAssistant())->getItems($selection));
    }

    /**
     * the weekly load of the current user from Monday to Friday
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception when the date is not valid or elastic cannot be reached
     */
    public function getWeeklyLoad(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new ActivityAssistant())->getWeeklyLoad((string) ($req->getQueryParams()['date'] ?? '')));
    }
}
