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

namespace Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware;

use Fig\Http\Message\StatusCodeInterface;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\Webtrees;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddChildToFamily;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddChildToIndividual;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddParentToIndividual;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddSpouseToFamily;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddSpouseToIndividual;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddUnlinkedRecord;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ConvertGedcom;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\CreateTree;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\DeleteRecord;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ExportTree;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\Gedbas\PersonData;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\Gedbas\SearchSimple;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\GetRecord;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ImportTree;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\LinkChildToFamily;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\LinkSpouseToIndividual;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ListMediaFiles;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ListPlaceCoordinates;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\MergeTrees;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ModifyPlaceCoordinates;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ModifyRecord;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\RenumberXrefs;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\SearchGeneral;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\TestApi;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\Trees;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\UploadMediaFile;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\WebtreesVersion;
use Jefferson49\Webtrees\Module\WebtreesApi\OAuth2\Repositories\ScopeRepository;
use Jefferson49\Webtrees\Module\WebtreesApi\WebtreesApi;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function boolval;
use function Jefferson49\Webtrees\Module\WebtreesApi\Helpers\api_response;


/**
 * Middleware to authorize access to the webtrees API based on OAuth2 scopes
 */
class ApiPermission implements MiddlewareInterface
{
    public const array API_READ_HANDLERS = [
        GetRecord::class,
        SearchGeneral::class,
        Trees::class,
        WebtreesVersion::class
    ];

    public const array API_READ_MEMBER_HANDLERS = [
        ListPlaceCoordinates::class,
    ];

    public const array API_WRITE_HANDLERS = [
        AddChildToFamily::class,
        AddChildToIndividual::class,
        AddParentToIndividual::class,
        AddSpouseToFamily::class,
        AddSpouseToIndividual::class,
        AddUnlinkedRecord::class,
        DeleteRecord::class,
        LinkChildToFamily::class,
        LinkSpouseToIndividual::class,
        ModifyRecord::class,
    ];

    public const array API_READ_MEDIA_HANDLERS = [
        ListMediaFiles::class,
    ];

    public const array API_WRITE_MEDIA_HANDLERS = [
        UploadMediaFile::class,
    ];

    public const array API_WRITE_COORDINATES_HANDLERS = [
        ModifyPlaceCoordinates::class,
    ];

    public const array API_IMPORT_HANDLERS = [
        ImportTree::class,
    ];

    public const array API_EXPORT_HANDLERS = [
        ConvertGedcom::class,
        ExportTree::class,
    ];

    public const array API_TREES_HANDLERS = [
        CreateTree::class,
        MergeTrees::class,
        RenumberXrefs::class,
    ];

    public const array API_GEDBAS_HANDLERS = [
        PersonData::class,
        SearchSimple::class,
    ];

    public const array API_SWAGGER_UI_HANDLERS = [
        TestApi::class,
    ];

    /**
     * Authorize access to the API based on the provided OAuth2 scopes
     *
     * @param ServerRequestInterface  $request
     * @param RequestHandlerInterface $handler
     *
     * @return ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $scopes = Validator::attributes($request)->array('oauth_scopes');
        $route  = Validator::attributes($request)->route();

        $all_handlers = array_merge(
            self::API_READ_HANDLERS,
            self::API_READ_MEMBER_HANDLERS,
            self::API_WRITE_HANDLERS,
            self::API_READ_MEDIA_HANDLERS,
            self::API_WRITE_MEDIA_HANDLERS,
            self::API_WRITE_COORDINATES_HANDLERS,
            self::API_IMPORT_HANDLERS,
            self::API_EXPORT_HANDLERS,
            self::API_TREES_HANDLERS,
            self::API_GEDBAS_HANDLERS,
            self::API_SWAGGER_UI_HANDLERS,
        );

        /** @var WebtreesApi $webtrees_api */
        $webtrees_api          = Registry::container()->get(WebtreesApi::class);
        $allow_api_write_media = boolval($webtrees_api->getPreference(WebtreesApi::PREF_ALLOW_API_WRITE_MEDIA, '0'));

        // Check if requested handler is available
        $route_handler = version_compare(Webtrees::VERSION, '2.3', '>=') ? $route->controller : $route->handler;

        if (!in_array($route_handler, $all_handlers)) {

            return api_response('Requested API not found.', StatusCodeInterface::STATUS_NOT_FOUND);
        }

        // Check scopes and process API requests
        if (in_array($route_handler, self::API_READ_HANDLERS) && array_intersect($scopes, [ScopeRepository::SCOPE_API_READ_PRIVACY, ScopeRepository::SCOPE_API_READ_MEMBER])) {

            // If api_read_privacy scope only, we logout the user and validate the tree privacy settings
            if (in_array(ScopeRepository::SCOPE_API_READ_PRIVACY, $scopes) && !in_array(ScopeRepository::SCOPE_API_READ_MEMBER, $scopes)) {

                Auth::logout();
            }

            return $handler->handle($request);
        }
        elseif (in_array($route_handler, self::API_READ_MEMBER_HANDLERS) && array_intersect($scopes, [ScopeRepository::SCOPE_API_READ_MEMBER])) {

            return $handler->handle($request);
        }
        elseif (in_array($route_handler, self::API_WRITE_HANDLERS) && array_intersect($scopes, [ScopeRepository::SCOPE_API_WRITE])) {

            return $handler->handle($request);
        }
        elseif (in_array($route_handler, self::API_WRITE_MEDIA_HANDLERS)) {

            if (!$allow_api_write_media) {
                return api_response(
                    'Insufficient permissions: Usage of the scope "api_write_media" is disabled in the webtrees API settings.',
                    StatusCodeInterface::STATUS_FORBIDDEN
                );
            }

            if (array_intersect($scopes, [ScopeRepository::SCOPE_API_WRITE_MEDIA])) {
                return $handler->handle($request);
            }
        }
        elseif (in_array($route_handler, self::API_READ_MEDIA_HANDLERS)) {

            $has_read_member = !empty(array_intersect($scopes, [ScopeRepository::SCOPE_API_READ_MEMBER]));
            $has_write_media = $allow_api_write_media && !empty(array_intersect($scopes, [ScopeRepository::SCOPE_API_WRITE_MEDIA]));

            if ($has_read_member || $has_write_media) {
                return $handler->handle($request);
            }
        }
        elseif (in_array($route_handler, self::API_WRITE_COORDINATES_HANDLERS) && array_intersect($scopes, [ScopeRepository::SCOPE_API_WRITE_COORDINATES])) {

            return $handler->handle($request);
        }
        elseif (in_array($route_handler, self::API_IMPORT_HANDLERS) && array_intersect($scopes, [ScopeRepository::SCOPE_API_IMPORT])) {

            return $handler->handle($request);
        }
        elseif (in_array($route_handler, self::API_EXPORT_HANDLERS) && array_intersect($scopes, [ScopeRepository::SCOPE_API_EXPORT])) {

            return $handler->handle($request);
        }
        elseif (in_array($route_handler, self::API_TREES_HANDLERS) && array_intersect($scopes, [ScopeRepository::SCOPE_API_TREES])) {

            return $handler->handle($request);
        }
        elseif (in_array($route_handler, self::API_GEDBAS_HANDLERS) && array_intersect($scopes, [ScopeRepository::SCOPE_API_GEDBAS])) {

            return $handler->handle($request);
        }

        $message = 'Insufficient permissions: Provided scope(s) insufficient to access API.';

        return api_response($message, StatusCodeInterface::STATUS_FORBIDDEN)
            ->withHeader('WWW-Authenticate', WebtreesApi::getApiWwwAuthenticate(
                $request,
                array_keys(ScopeRepository::getScopeIdentifiers(true, false, false, false, $allow_api_write_media)),
                'insufficient_scope',
                $message
            ));
    }
}
