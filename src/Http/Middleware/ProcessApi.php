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


use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\Webtrees;
use Fig\Http\Message\RequestMethodInterface;
use Fig\Http\Message\StatusCodeInterface;
use Jefferson49\Webtrees\Helpers\Functions;
use Jefferson49\Webtrees\Module\WebtreesApi\WebtreesApi;
use OpenApi\Annotations\Operation;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;

use function Jefferson49\Webtrees\Module\WebtreesApi\Helpers\api_response;


/**
 * Middleware to restrict access to administrators.
 */
class ProcessApi implements MiddlewareInterface
{
    /**
     * A middleware to process API requests
     *
     * @param ServerRequestInterface  $request
     * @param RequestHandlerInterface $handler
     *
     * @return ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $route            = Validator::attributes($request)->route();
        $controller_class = version_compare(Webtrees::VERSION, '2.3.0', '>=') ? $route->controller : $route->handler;

        //If HTTP method is invalid, return method not allowed
        if ($request->getMethod() === RequestMethodInterface::METHOD_DELETE && !in_array($controller_class, WebtreesApi::API_DELETE_ROUTES)) {
            return api_response('Method Not Allowed for requested API', StatusCodeInterface::STATUS_METHOD_NOT_ALLOWED);
        }
        elseif ($request->getMethod() === RequestMethodInterface::METHOD_GET && !in_array($controller_class, WebtreesApi::API_GET_ROUTES)) {
            return api_response('Method Not Allowed for requested API', StatusCodeInterface::STATUS_METHOD_NOT_ALLOWED);
        }
        elseif ($request->getMethod() === RequestMethodInterface::METHOD_POST && !in_array($controller_class, WebtreesApi::API_POST_ROUTES)) {
            return api_response('Method Not Allowed for requested API', StatusCodeInterface::STATUS_METHOD_NOT_ALLOWED);
        }
        elseif ($request->getMethod() === RequestMethodInterface::METHOD_PUT && !in_array($controller_class, WebtreesApi::API_PUT_ROUTES)) {
            return api_response('Method Not Allowed for requested API', StatusCodeInterface::STATUS_METHOD_NOT_ALLOWED);
        }

        //If GET request, handle the request
        if ($request->getMethod() === RequestMethodInterface::METHOD_GET) {
            return $handler->handle($request);
        }

        //If other allowed method, convert to a GET request
        elseif (in_array($request->getMethod(), [
                RequestMethodInterface::METHOD_DELETE,
                RequestMethodInterface::METHOD_POST,
                RequestMethodInterface::METHOD_PUT,
            ])) {

            // Preserve multipart/form-data POST requests (e.g. media file uploads) without JSON decoding;
            // switch method to GET like other API POST routes to bypass webtrees' session-based CSRF check.
            $content_type = strtolower($request->getHeaderLine('Content-Type'));
            if ($request->getMethod() === RequestMethodInterface::METHOD_POST && str_starts_with($content_type, 'multipart/form-data')) {
                $request = $request->withMethod(RequestMethodInterface::METHOD_GET);
                return $handler->handle($request);
            }

            $params  = $request->getQueryParams();
            $content = $request->getBody()->getContents();
            $body    = json_decode($content, true);

            //If JSON parse error, return "400 Bad request"
            if ($content !== '' && $body === null) {
                return api_response('JSON parse error', StatusCodeInterface::STATUS_BAD_REQUEST);
            }

            $request = $request->withQueryParams($params)->withParsedBody($body)->withMethod(RequestMethodInterface::METHOD_GET);
            return $handler->handle($request);
        }

        //For all other request methods, return "405 Method Not Allowed"
        else {
            return api_response('Method Not Allowed', StatusCodeInterface::STATUS_METHOD_NOT_ALLOWED);
        }
    }

	/**
     * Get the HTTP method of the class based on the OpenAPi attributes
     *
     * @param string $class_name
     *
     * @return string
     */

    public function getHttpMethod(string $class_name): string
    {
        $object = Functions::getFromContainer($class_name);

        $attributes = (new ReflectionMethod($object, 'handle'))
            ->getAttributes(
                Operation::class,
                ReflectionAttribute::IS_INSTANCEOF
            );

        $operation = $attributes[0]?->newInstance();
        $httpMethod = $operation !== null ? (new ReflectionClass($operation))->getShortName() : '';

        switch ($httpMethod) {
            case 'Get':
                return RequestMethodInterface::METHOD_GET;
            case 'Post':
                return RequestMethodInterface::METHOD_POST;
            case 'Delete':
                return RequestMethodInterface::METHOD_DELETE;
            case 'Put':
                return RequestMethodInterface::METHOD_PUT;
            default:
                return '';
        }
    }
}
