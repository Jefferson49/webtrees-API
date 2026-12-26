<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 *                    <http://webtrees.net>
 *
 * CustomModuleManager (webtrees custom module):
 * Copyright (C) 2026 Markus Hemprich
 *                    <http://www.familienforschung-hemprich.de>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 *
 *
 * webtrees API
 *
 * A webtrees(https://webtrees.net) 2.2 custom module to provide an API for webtrees
 *
 */


declare(strict_types=1);

namespace Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers;

use Collator;
use Fig\Http\Message\StatusCodeInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Gedcom;
use Fisharebest\Webtrees\Place;
use Fisharebest\Webtrees\PlaceLocation;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\Webtrees;
use Jefferson49\Webtrees\Authorization\Auth;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Parameter\Tree as TreeParameter;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response400;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response401;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response403;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response404;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response406;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response429;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response500;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Schema\PlaceCoordinatesItem;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Validation\QueryParamValidator;
use Jefferson49\Webtrees\Module\WebtreesApi\WebtreesApi;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

use Throwable;

use function array_key_exists;
use function array_reverse;
use function explode;
use function mb_strtolower;
use function version_compare;
use function Jefferson49\Webtrees\Module\WebtreesApi\Helpers\api_response;


class ListPlaceCoordinates implements RequestHandlerInterface
{
    private TreeService   $tree_service;
    private SearchService $search_service;

    public const string METHOD_DESCRIPTION = 'List the places used in a tree with their map coordinates (i.e. geographic data in the control panel).';

    public function __construct(TreeService $tree_service, SearchService $search_service)
    {
        $this->tree_service   = $tree_service;
        $this->search_service = $search_service;
    }

    #[OA\Get(
        path: '/' . WebtreesApi::PATH_LIST_PLACE_COORDINATES,
        description: self::METHOD_DESCRIPTION,
        tags: ['webtrees'],
        parameters: [
            new OA\Parameter(
                ref: TreeParameter::class,
                required: true,
            ),
            new OA\Parameter(
                name: 'missing_only',
                in: 'query',
                description: 'Whether to list only places without coordinates. Defaults to false.',
                required: false,
                schema: new OA\Schema(
                    type: 'boolean',
                    default: false,
                ),
            ),
        ],
        responses: [
            new OA\Response(
                response: '200',
                description: 'A list of the places used in the tree, including the higher-level places (e.g. region and country).',
                content: new OA\MediaType(
                    mediaType: 'application/json',
                    schema: new OA\Schema(
                        type: 'object',
                        properties: [
                            new OA\Property(
                                property: 'places',
                                type: 'array',
                                items: new OA\Items(
                                    ref: PlaceCoordinatesItem::class
                                ),
                            ),
                        ],
                        required: ['places'],
                    ),
                ),
            ),
            new OA\Response(
                response: '400',
                description: 'Bad request: Validation of input parameters failed.',
                ref: Response400::class,
            ),
            new OA\Response(
                response: '401',
                description: 'Unauthorized: Missing authorization header or bearer token.',
                ref: Response401::class,
            ),
            new OA\Response(
                response: '403',
                description: 'Unauthorized: Insufficient permissions.',
                ref: Response403::class,
            ),
            new OA\Response(
                response: '404',
                description: 'Not found: Tree does not exist.',
                ref: Response404::class,
            ),
            new OA\Response(
                response: '406',
                description: 'Not acceptable',
                ref: Response406::class,
            ),
            new OA\Response(
                response: '429',
                description: 'Too many requests',
                ref: Response429::class,
            ),
            new OA\Response(
                response: '500',
                description: 'Internal server error',
                ref: Response500::class,
            ),
        ]
    )]
    /**
     * @param ServerRequestInterface $request
     *
     * @return ResponseInterface
     */
    public function handle(ServerRequestInterface $request): ResponseInterface {
        try {
            return $this->listPlaceCoordinates($request);
        }
        catch (Throwable $th) {
            return api_response($th->getMessage(), StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * @param ServerRequestInterface $request
     *
     * @return ResponseInterface
     */
    private function listPlaceCoordinates(ServerRequestInterface $request): ResponseInterface
    {
        $tree_name    = Validator::queryParams($request)->string('tree', '');
        $missing_only = Validator::queryParams($request)->string('missing_only', 'false');

        // Validate tree
        $tree_validation_response = QueryParamValidator::validateTreeName($this->tree_service, $tree_name);
        if ($tree_validation_response->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
            return $tree_validation_response;
        }

        $tree = $this->tree_service->all()->get($tree_name);

        // Validate missing_only
        $bool_validation_response = QueryParamValidator::validateBoolean($missing_only);
        if ($bool_validation_response->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
            return $bool_validation_response;
        }

        // Place names are not covered by privacy settings. Therefore, access is limited to members of the tree
        if (!Auth::isMember($tree)) {
            return api_response(
                'Insufficient permissions: API user is not a member of the tree.',
                StatusCodeInterface::STATUS_FORBIDDEN
            );
        }

        $places         = $this->search_service->searchPlaces($tree, '');
        $coordinates    = $this->getCoordinatesByPlace($places);
        $trees_by_place = $this->getTreesByPlace();
        $items          = [];

        foreach ($places as $place) {

            [$latitude, $longitude] = $coordinates[$place->gedcomName()];

            if ($missing_only === 'true' && $latitude !== null && $longitude !== null) {
                continue;
            }

            $items[] = new PlaceCoordinatesItem(
                $place->gedcomName(),
                $latitude,
                $longitude,
                $trees_by_place[mb_strtolower($place->gedcomName())]
            );
        }

        return api_response(['places' => $items], StatusCodeInterface::STATUS_OK);
    }

    /**
     * Get the coordinates for a list of places
     *
     * The locations are read with a single database query, because PlaceLocation needs several queries for each place
     *
     * @param iterable<Place> $places
     *
     * @return array<string,array{0:float|null,1:float|null}>  // [place name => [latitude, longitude]]
     */
    private function getCoordinatesByPlace(iterable $places): array
    {
        if (version_compare(Webtrees::VERSION, '2.3', '>=')) {
            $rows = DB::query()
                ->select('id', 'parent_id', 'place', 'latitude', 'longitude')
                ->from('place_location')
                ->get();
        }
        else {
            $rows = DB::table('place_location')
                ->select(['id', 'parent_id', 'place', 'latitude', 'longitude'])
                ->get();
        }

        // Ignore differences in case and accents
        $collator = new Collator('root');
        $collator->setStrength(Collator::PRIMARY);

        $locations       = [];
        $child_locations = [];
        $similar_names   = [];

        // Top-level locations do not have a parent. Use 0 as parent ID
        foreach ($rows as $row) {
            $parent_id = (int) $row->parent_id;

            $locations[(int) $row->id]                                     = $row;
            $child_locations[$parent_id][$row->place]                      = $row;
            $similar_names[$parent_id][$collator->getSortKey($row->place)] = true;
        }

        $coordinates = [];

        foreach ($places as $place) {
            $location      = null;
            $location_name = '';
            $parent_id     = 0;

            // Start at the top level, e.g. "England", "London, England", "Westminster, London, England"
            foreach (array_reverse(explode(Gedcom::PLACE_SEPARATOR, $place->gedcomName())) as $part) {
                $location_name = $location_name === '' ? $part : $part . Gedcom::PLACE_SEPARATOR . $location_name;

                if (!array_key_exists($part, $child_locations[$parent_id] ?? [])) {
                    $child_locations[$parent_id][$part] = null;

                    // Due to database collation, both "Quebec" and "Québec" might share the same row. Therefore, let the database decide
                    if (isset($similar_names[$parent_id][$collator->getSortKey($part)])) {
                        $similar_location = new PlaceLocation($location_name);

                        // PlaceLocation creates missing database rows if reading the ID. Therefore, check existence first
                        if ($similar_location->exists()) {
                            $child_locations[$parent_id][$part] = $locations[$similar_location->id()] ?? null;
                        }
                    }
                }

                $location = $child_locations[$parent_id][$part];

                if ($location === null) {
                    break;
                }

                $parent_id = (int) $location->id;
            }

            $latitude  = $location?->latitude;
            $longitude = $location?->longitude;

            // Some databases return floats as strings
            $coordinates[$place->gedcomName()] = [
                $latitude  === null ? null : (float) $latitude,
                $longitude === null ? null : (float) $longitude,
            ];
        }

        return $coordinates;
    }

    /**
     * Get the names of all trees using a place, limited to trees of which the user is a member
     *
     * @return array<string,array<string>>  // [lower case place name => tree names]
     */
    private function getTreesByPlace(): array
    {
        $trees_by_place = [];

        foreach ($this->tree_service->all() as $tree) {
            if (!Auth::isMember($tree)) {
                continue;
            }

            foreach ($this->search_service->searchPlaces($tree, '') as $place) {
                $trees_by_place[mb_strtolower($place->gedcomName())][] = $tree->name();
            }
        }

        return $trees_by_place;
    }
}
