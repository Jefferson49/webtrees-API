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

use Fig\Http\Message\RequestMethodInterface;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Validator;
use Jefferson49\Webtrees\Helpers\ClassName;
use Jefferson49\Webtrees\Module\WebtreesApi\OAuth2\Client;
use Jefferson49\Webtrees\Module\WebtreesApi\OAuth2\Repositories\AccessTokenRepository;
use Jefferson49\Webtrees\Module\WebtreesApi\OAuth2\Repositories\ScopeRepository;
use Jefferson49\Webtrees\Module\WebtreesApi\OAuth2\Scope;
use Jefferson49\Webtrees\Module\WebtreesApi\WebtreesApi;
use League\OAuth2\Server\CryptKey;
use League\OAuth2\Server\Grant\ClientCredentialsGrant;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function boolval;


class TestApi implements RequestHandlerInterface
{
    use ViewResponseTrait;

    public const string CLIENT_ID      = 'swagger_ui';
    public const string SESSION_TOKENS = 'webtrees_api_swagger_tokens';

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // Only allow POST requests
        if ($request->getMethod() !== RequestMethodInterface::METHOD_POST) {
            return redirect(route(ClassName::get(ClassName::HOME_PAGE)));
        }

        $this->layout = 'layouts/administration';

        $base_url    = Validator::attributes($request)->string('base_url');
        $pretty_urls = Validator::attributes($request)->boolean('rewrite_urls', false);

        $pretty_webtrees_api_url = $base_url . WebtreesApi::ROUTE_API;
        $webtrees_api            = Registry::container()->get(WebtreesApi::class);
        $access_token_repository = Registry::container()->get(AccessTokenRepository::class);

        // Generate the OpenApi json file (because we want to include the specific base URL)
        WebtreesApi::generateOpenApiFile($pretty_webtrees_api_url);

        $scopes = [
            new Scope(ScopeRepository::SCOPE_API_READ_MEMBER),
            new Scope(ScopeRepository::SCOPE_API_WRITE),
            new Scope(ScopeRepository::SCOPE_API_WRITE_COORDINATES),
            new Scope(ScopeRepository::SCOPE_API_IMPORT),
            new Scope(ScopeRepository::SCOPE_API_EXPORT),
            new Scope(ScopeRepository::SCOPE_API_TREES),
            new Scope(ScopeRepository::SCOPE_API_GEDBAS),
            new Scope(ScopeRepository::SCOPE_SWAGGER),
        ];

        if (boolval($webtrees_api->getPreference(WebtreesApi::PREF_ALLOW_API_WRITE_MEDIA, '0'))) {
            $scopes[] = new Scope(ScopeRepository::SCOPE_API_WRITE_MEDIA);
        }

        $client = new Client(
            name:               'Swagger UI',
            identifier:         self::CLIENT_ID,
            client_secret_hash: '',
            scopes:             $scopes,
            supported_grants:   [(new ClientCredentialsGrant())->getIdentifier()],
            technical_user_id:  (int) $webtrees_api->getPreference(WebtreesApi::PREF_SWAGGER_USER, (string) array_key_first(WebtreesApi::getUserList()))
        );

        $access_token = $access_token_repository->getNewToken($client, $client->getScopes(), null, 'PT1H');
        $access_token->setPrivateKey(new CryptKey($webtrees_api->getKeyPath(true)));

        $tokens = Session::get(self::SESSION_TOKENS, []);
        $tokens = array_filter($tokens, static fn (array $binding): bool => $binding['expires'] > time());
        $tokens[$access_token->getIdentifier()] = [
            'user_id' => Auth::user()->id(),
            'expires' => $access_token->getExpiryDateTime()->getTimestamp(),
        ];
        Session::put(self::SESSION_TOKENS, $tokens);

        return $this->viewResponse(WebtreesApi::viewsNamespace() . '::swagger', [
            'title'              => I18N::translate('Swagger UI'),
            'pretty_urls'        => $pretty_urls,
            'webtrees_api'       => Registry::container()->get(WebtreesApi::class),
            'webtrees_api_token' => $access_token->toString(),
            'token_expires'      => $access_token->getExpiryDateTime()->getTimestamp(),
            'csrf_token'         => Session::getCsrfToken(),
            'api_url'            => $pretty_webtrees_api_url,
        ])->withHeader('Cache-Control', 'no-store');
    }
}
