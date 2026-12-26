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

use Fig\Http\Message\StatusCodeInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Place;
use Fisharebest\Webtrees\PlaceLocation;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\Webtrees;
use Jefferson49\Webtrees\Authorization\Auth;
use Jefferson49\Webtrees\Log\CustomModuleLog;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Parameter\Tree as TreeParameter;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response400;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response401;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response403;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response404;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response406;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response409;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response429;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response500;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Schema\PlaceCoordinatesItem;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Validation\CheckAccess;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Validation\QueryParamValidator;
use Jefferson49\Webtrees\Module\WebtreesApi\WebtreesApi;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

use Throwable;

use function explode;
use function implode;
use function mb_strtolower;
use function round;
use function str_contains;
use function version_compare;
use function Jefferson49\Webtrees\Module\WebtreesApi\Helpers\api_response;


class ModifyPlaceCoordinates implements RequestHandlerInterface
{
    private TreeService   $tree_service;
    private SearchService $search_service;

    // Same precision as in the webtrees control panel (about 1 metre)
    private const int COORDINATE_DECIMALS = 5;

    public const string METHOD_DESCRIPTION = 'Modify the map coordinates of a place, which is used in a tree. The coordinates are shared between all trees.';

    public function __construct(TreeService $tree_service, SearchService $search_service)
    {
        $this->tree_service   = $tree_service;
        $this->search_service = $search_service;
    }

    #[OA\Put(
        path: '/' . WebtreesApi::PATH_MODIFY_PLACE_COORDINATES,
        description: self::METHOD_DESCRIPTION,
        tags: ['webtrees'],
        parameters: [
            new OA\Parameter(
                ref: TreeParameter::class,
                required: true,
            ),
            new OA\Parameter(
                name: 'place',
                in: 'query',
                description: 'The full name of the place, as provided by GET/list-place-coordinates.',
                required: true,
                schema: new OA\Schema(
                    type: 'string',
                    maxLength: 1024,
                    example: 'Westminster, London, England',
                ),
            ),
            new OA\Parameter(
                name: 'latitude',
                in: 'query',
                description: 'The latitude in decimal degrees. Will be rounded to 5 decimal places.',
                required: true,
                schema: new OA\Schema(
                    type: 'number',
                    format: 'double',
                    minimum: -90,
                    maximum: 90,
                    example: 51.49747,
                ),
            ),
            new OA\Parameter(
                name: 'longitude',
                in: 'query',
                description: 'The longitude in decimal degrees. Will be rounded to 5 decimal places.',
                required: true,
                schema: new OA\Schema(
                    type: 'number',
                    format: 'double',
                    minimum: -180,
                    maximum: 180,
                    example: -0.13564,
                ),
            ),
            new OA\Parameter(
                name: 'overwrite',
                in: 'query',
                description: 'Whether to overwrite existing coordinates, if they are different. Defaults to false.',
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
                description: 'Successfully modified coordinates, or the place already has the same coordinates (idempotent).',
                content: new OA\MediaType(
                    mediaType: 'application/json',
                    schema: new OA\Schema(ref: PlaceCoordinatesItem::class),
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
                description: 'Not found: Tree does not exist, or place is not used in the tree.',
                ref: Response404::class,
            ),
            new OA\Response(
                response: '406',
                description: 'Not acceptable',
                ref: Response406::class,
            ),
            new OA\Response(
                response: '409',
                description: 'Conflict: The place already has different coordinates and overwrite is not set.',
                ref: Response409::class,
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
            return $this->modifyPlaceCoordinates($request);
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
    private function modifyPlaceCoordinates(ServerRequestInterface $request): ResponseInterface
    {
        $tree_name  = Validator::queryParams($request)->string('tree', '');
        $place_name = Validator::queryParams($request)->string('place', '');
        $latitude   = Validator::queryParams($request)->string('latitude', '');
        $longitude  = Validator::queryParams($request)->string('longitude', '');
        $overwrite  = Validator::queryParams($request)->string('overwrite', 'false');

        // Validate tree
        $tree_validation_response = QueryParamValidator::validateTreeName($this->tree_service, $tree_name);
        if ($tree_validation_response->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
            return $tree_validation_response;
        }

        $tree = $this->tree_service->all()->get($tree_name);

        // Check user write access
        $user_rights_validation_response = CheckAccess::checkUserWriteAccess($tree);
        if ($user_rights_validation_response->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
            return $user_rights_validation_response;
        }

        // Validate place name
        $place_validation_response = QueryParamValidator::validatePlaceName($place_name);
        if ($place_validation_response->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
            return $place_validation_response;
        }

        // Validate coordinates
        $coordinates_validation_response = QueryParamValidator::validateCoordinates($latitude, $longitude);
        if ($coordinates_validation_response->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
            return $coordinates_validation_response;
        }

        // Validate overwrite
        $bool_validation_response = QueryParamValidator::validateBoolean($overwrite);
        if ($bool_validation_response->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
            return $bool_validation_response;
        }

        // Only allow places, which are used in the tree
        $place = $this->findPlace($tree, $place_name);
        if ($place === null) {
            return api_response(
                'Not found: Place "' . $place_name . '" is not used in the tree.',
                StatusCodeInterface::STATUS_NOT_FOUND
            );
        }

        $place_name = $place->gedcomName();
        $latitude   = round((float) $latitude,  self::COORDINATE_DECIMALS);
        $longitude  = round((float) $longitude, self::COORDINATE_DECIMALS);

        // Like in the webtrees control panel, 0,0 is only allowed at the top level
        if ($latitude === 0.0 && $longitude === 0.0 && str_contains($place_name, ',')) {
            return api_response(
                'Invalid coordinates: 0,0 is only allowed for top-level places.',
                StatusCodeInterface::STATUS_BAD_REQUEST
            );
        }

        $location      = new PlaceLocation($place_name);
        $old_latitude  = $location->latitude();
        $old_longitude = $location->longitude();
        $item          = new PlaceCoordinatesItem($place_name, $latitude, $longitude, $this->getTreesUsingPlace($place_name));

        if ($old_latitude !== null && $old_longitude !== null) {

            // Nothing to do, if the coordinates are identical
            if (round($old_latitude, self::COORDINATE_DECIMALS) === $latitude && round($old_longitude, self::COORDINATE_DECIMALS) === $longitude) {
                return api_response($item, StatusCodeInterface::STATUS_OK);
            }

            if ($overwrite !== 'true') {
                return api_response(
                    'Conflict: Place "' . $place_name . '" already has different coordinates (' . $old_latitude . ', ' . $old_longitude . '),'
                    . ' which are shared between all trees (including: ' . implode(', ', $item->trees) . '). Set overwrite to true in order to replace them.',
                    StatusCodeInterface::STATUS_CONFLICT
                );
            }
        }

        $this->updateCoordinates($location, $latitude, $longitude);

        /** @var WebtreesApi $webtrees_api */
        $webtrees_api = Registry::container()->get(WebtreesApi::class);

        CustomModuleLog::addDebugLog(
            $webtrees_api,
            'Modified coordinates of place "' . $place_name . '" from (' . ($old_latitude ?? 'null') . ', ' . ($old_longitude ?? 'null') . ') to (' . $latitude . ', ' . $longitude . ').'
        );

        return api_response($item, StatusCodeInterface::STATUS_OK);
    }

    /**
     * Find a place, which is used in a tree. In contrast to Place::id(), a missing place is not created in the database.
     *
     * @param Tree   $tree
     * @param string $place_name
     *
     * @return Place|null
     */
    private function findPlace(Tree $tree, string $place_name): ?Place
    {
        // Use the constructor to normalize the place name, e.g. "Westminster,London, England"
        $place_name = (new Place($place_name, $tree))->gedcomName();

        // Search with the original case, because SQLite only ignores the case of ASCII characters
        foreach ($this->search_service->searchPlaces($tree, explode(',', $place_name)[0]) as $place) {
            if (mb_strtolower($place->gedcomName()) === mb_strtolower($place_name)) {
                return $place;
            }
        }

        return null;
    }

    /**
     * Get the names of all trees using a place, limited to trees of which the user is a member
     *
     * @param string $place_name
     *
     * @return array<string>
     */
    private function getTreesUsingPlace(string $place_name): array
    {
        $tree_names = [];

        foreach ($this->tree_service->all() as $tree) {
            if (Auth::isMember($tree) && $this->findPlace($tree, $place_name) !== null) {
                $tree_names[] = $tree->name();
            }
        }

        return $tree_names;
    }

    /**
     * Update the coordinates in the database
     *
     * @param PlaceLocation $location
     * @param float         $latitude
     * @param float         $longitude
     *
     * @return void
     */
    private function updateCoordinates(PlaceLocation $location, float $latitude, float $longitude): void
    {
        // Code from: Fisharebest\Webtrees\Http\RequestHandlers\MapDataImportAction
        $coordinates = [
            'latitude'  => $latitude,
            'longitude' => $longitude,
        ];

        if (version_compare(Webtrees::VERSION, '2.3', '>=')) {
            DB::query(table: 'place_location')
                ->whereEqual('id', $location->id())
                ->update($coordinates);
        }
        else {
            DB::table('place_location')
                ->where('id', '=', $location->id())
                ->update($coordinates);
        }
    }
}
