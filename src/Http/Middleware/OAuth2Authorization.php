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
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\Webtrees;
use Jefferson49\Webtrees\Helpers\Functions;
use Jefferson49\Webtrees\Log\CustomModuleLog;
use Jefferson49\Webtrees\Log\CustomModuleLogInterface;
use Jefferson49\Webtrees\Module\WebtreesApi\OAuth2\Repositories\ScopeRepository;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\TestApi;
use Jefferson49\Webtrees\Module\WebtreesApi\WebtreesApi;
use League\OAuth2\Server\ResourceServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function Jefferson49\Webtrees\Module\WebtreesApi\Helpers\api_response;


/**
 * Middleware to OAuth2 authorization.
 */
class OAuth2Authorization implements MiddlewareInterface
{
    /**
     * A middleware for OAuth2 authorization to the API
     *
     * @param ServerRequestInterface  $request
     * @param RequestHandlerInterface $handler
     *
     * @return ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $resource_server = Registry::container()->get(ResourceServer::class);
        $route           = Validator::attributes($request)->route();
        $url             = version_compare(Webtrees::VERSION, '2.3.0', '>=') ? $route->url : $route->path;

        try {
            $request = $resource_server->validateAuthenticatedRequest($request);

            $scopes     = $request->getAttribute('oauth_scopes', []);
            $is_swagger = in_array(ScopeRepository::SCOPE_SWAGGER, $scopes, true);
            $client_id  = $request->getAttribute('oauth_client_id');

            if (in_array('swagger', $scopes, true) || ($client_id === TestApi::CLIENT_ID && !$is_swagger)) {
                throw OAuthServerException::accessDenied('Legacy Swagger tokens are no longer accepted');
            }

            if ($is_swagger) {
                $token_id = $request->getAttribute('oauth_access_token_id');
                $tokens = Session::get(TestApi::SESSION_TOKENS, []);
                $binding = is_string($token_id) && is_array($tokens) ? ($tokens[$token_id] ?? null) : null;
                $user = Auth::user();

                if ($client_id !== TestApi::CLIENT_ID || !Auth::isAdmin($user)
                    || !is_array($binding) || ($binding['user_id'] ?? null) !== $user->id()
                    || ($binding['expires'] ?? 0) <= time()) {
                    throw OAuthServerException::accessDenied('Swagger session is no longer valid');
                }

                if (!in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
                    $csrf_token = Session::get('CSRF_TOKEN');
                    $provided_token = $request->getHeaderLine('X-CSRF-TOKEN');

                    if (!is_string($csrf_token) || $provided_token === '' || !hash_equals($csrf_token, $provided_token)) {
                        return api_response('Invalid CSRF token', StatusCodeInterface::STATUS_FORBIDDEN);
                    }
                }
            }
        } catch (OAuthServerException $exception) {

            // Log error
            /** @var CustomModuleLogInterface $log_module */
            $log_module = Functions::getFromContainer(WebtreesApi::class);

            CustomModuleLog::addDebugLog(
                $log_module,
                'Error in class '
                . substr(strrchr(get_class($this), '\\'), 1)
                . ' : '
                . $exception->getErrorType()
                . ' - '
                . $exception->getMessage()
            );

            $is_mcp_request = str_ends_with($url, WebtreesApi::ROUTE_MCP);
            $is_api_request = str_ends_with($url, WebtreesApi::ROUTE_API)
                || str_contains($url, WebtreesApi::ROUTE_API . '/');

            if ($exception->getHttpStatusCode() === StatusCodeInterface::STATUS_UNAUTHORIZED && ($is_mcp_request || $is_api_request)) {
                /** @var WebtreesApi $webtrees_api */
                $webtrees_api          = Registry::container()->get(WebtreesApi::class);
                $allow_mcp_read_member = boolval($webtrees_api->getPreference(WebtreesApi::PREF_ALLOW_MCP_READ_MEMBER, '0'));
                $allow_api_write_media = boolval($webtrees_api->getPreference(WebtreesApi::PREF_ALLOW_API_WRITE_MEDIA, '0'));

                $authorization = $request->getHeaderLine('Authorization');
                $scopes        = $is_mcp_request
                    ? array_keys(ScopeRepository::getScopeIdentifiers(false, true, $allow_mcp_read_member, true, false))
                    : array_keys(ScopeRepository::getScopeIdentifiers(true, false, false, false, $allow_api_write_media));

                // RFC 9728 section 5.1: always challenge with the metadata URL; add error details only if a token was provided
                $www_authenticate = $is_mcp_request
                    ? WebtreesApi::getMcpWwwAuthenticate(
                        $request,
                        $scopes,
                        $authorization === '' ? null : 'invalid_token',
                        $authorization === '' ? null : $exception->getMessage()
                    )
                    : WebtreesApi::getApiWwwAuthenticate(
                        $request,
                        $scopes,
                        $authorization === '' ? null : 'invalid_token',
                        $authorization === '' ? null : $exception->getMessage()
                    );
                return api_response('Unauthorized', StatusCodeInterface::STATUS_UNAUTHORIZED)
                    ->withHeader('WWW-Authenticate', $www_authenticate);
            }

            $response = api_response();
            return $exception->generateHttpResponse($response);
        }

        //If authorization is successful, proceed to the next middleware/request handler
        return $handler->handle($request);
    }
}
