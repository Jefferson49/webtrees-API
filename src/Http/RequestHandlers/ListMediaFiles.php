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
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\MediaFileService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Validator;
use Jefferson49\Webtrees\Authorization\Auth;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Parameter\Tree as TreeParameter;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response400;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response401;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response403;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response404;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response406;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response429;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response500;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Schema\MediaFileListItem;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Validation\CheckAccess;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Validation\MediaUploadValidator;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Validation\QueryParamValidator;
use Jefferson49\Webtrees\Module\WebtreesApi\OAuth2\Repositories\ScopeRepository;
use Jefferson49\Webtrees\Module\WebtreesApi\WebtreesApi;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\FilesystemReader;
use League\Flysystem\StorageAttributes;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

use Throwable;

use function array_flip;
use function array_intersect;
use function fclose;
use function is_resource;
use function str_contains;
use function strcmp;
use function strrpos;
use function substr;
use function usort;

use function Jefferson49\Webtrees\Module\WebtreesApi\Helpers\api_response;


class ListMediaFiles implements RequestHandlerInterface
{
    private TreeService      $tree_service;
    private MediaFileService $media_file_service;

    public const string METHOD_DESCRIPTION = 'List or check existing media files in a tree media directory.';

    public function __construct(TreeService $tree_service, MediaFileService $media_file_service)
    {
        $this->tree_service       = $tree_service;
        $this->media_file_service = $media_file_service;
    }

    #[OA\Get(
        path: '/' . WebtreesApi::PATH_LIST_MEDIA_FILES,
        description: self::METHOD_DESCRIPTION,
        tags: ['webtrees'],
        parameters: [
            new OA\Parameter(
                ref: TreeParameter::class,
                required: true,
            ),
            new OA\Parameter(
                name: 'folder',
                in: 'query',
                description: 'Optional subfolder relative to the tree media directory.',
                required: false,
                schema: new OA\Schema(
                    type: 'string',
                    maxLength: 512,
                    example: 'documents',
                ),
            ),
            new OA\Parameter(
                name: 'filename',
                in: 'query',
                description: 'Optional single filename to check within folder (fast existence/checksum check).',
                required: false,
                schema: new OA\Schema(
                    type: 'string',
                    maxLength: 255,
                    example: 'birth-certificate-1890.jpg',
                ),
            ),
            new OA\Parameter(
                name: 'recursive',
                in: 'query',
                description: 'Whether to include subfolders when listing. Defaults to true.',
                required: false,
                schema: new OA\Schema(
                    type: 'boolean',
                    default: true,
                ),
            ),
            new OA\Parameter(
                name: 'include_sha256',
                in: 'query',
                description: 'Whether to compute SHA-256 checksums for returned files. Defaults to false.',
                required: false,
                schema: new OA\Schema(
                    type: 'boolean',
                    default: false,
                ),
            ),
            new OA\Parameter(
                name: 'unused_only',
                in: 'query',
                description: 'If true, only return media files on disk that are not linked to any OBJE record in the tree. Defaults to false.',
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
                description: 'A list of existing media files in the tree media directory.',
                content: new OA\MediaType(
                    mediaType: 'application/json',
                    schema: new OA\Schema(
                        type: 'object',
                        properties: [
                            new OA\Property(
                                property: 'files',
                                type: 'array',
                                items: new OA\Items(
                                    ref: MediaFileListItem::class
                                ),
                            ),
                        ],
                        required: ['files'],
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
            return $this->listMediaFiles($request);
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
    private function listMediaFiles(ServerRequestInterface $request): ResponseInterface
    {
        $tree_name          = Validator::queryParams($request)->string('tree', '');
        $folder_raw         = Validator::queryParams($request)->string('folder', '');
        $filename_raw       = Validator::queryParams($request)->string('filename', '');
        $recursive_raw      = Validator::queryParams($request)->string('recursive', '');
        $include_sha256_raw = Validator::queryParams($request)->string('include_sha256', '');
        $unused_only_raw    = Validator::queryParams($request)->string('unused_only', '');

        // Validate tree
        $tree_validation_response = QueryParamValidator::validateTreeName($this->tree_service, $tree_name);
        if ($tree_validation_response->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
            return $tree_validation_response;
        }

        $tree   = $this->tree_service->all()->get($tree_name);
        $scopes = Validator::attributes($request)->array('oauth_scopes');

        $has_read_member = !empty(array_intersect($scopes, [ScopeRepository::SCOPE_API_READ_MEMBER]));

        // Enforce tree-level permissions
        if ($has_read_member) {
            if (!Auth::isMember($tree)) {
                return api_response(
                    'Insufficient permissions: API user is not a member of the tree.',
                    StatusCodeInterface::STATUS_FORBIDDEN
                );
            }
        } else {
            // Caller only has api_write_media: enforce editor write access + allowed folder restriction
            $write_access = CheckAccess::checkUserWriteAccess($tree);
            if ($write_access->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
                return $write_access;
            }
        }

        // Validate booleans
        foreach ([
            'recursive'      => $recursive_raw,
            'include_sha256' => $include_sha256_raw,
            'unused_only'    => $unused_only_raw,
        ] as $param_name => $raw_value) {
            if ($raw_value !== '') {
                $bool_validation_response = QueryParamValidator::validateBoolean($raw_value);
                if ($bool_validation_response->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
                    return api_response('Invalid boolean parameter "' . $param_name . '": ' . $raw_value, StatusCodeInterface::STATUS_BAD_REQUEST);
                }
            }
        }

        $recursive      = $recursive_raw === '' ? true : $recursive_raw === 'true';
        $include_sha256 = $include_sha256_raw === 'true';
        $unused_only    = $unused_only_raw === 'true';

        // Validate folder
        $folder_check = MediaUploadValidator::normalizeAndValidateFolder($folder_raw);
        if (!$folder_check['ok']) {
            return api_response($folder_check['error'], StatusCodeInterface::STATUS_BAD_REQUEST);
        }
        $folder = $folder_check['folder'];

        /** @var WebtreesApi $webtrees_api */
        $webtrees_api         = Registry::container()->get(WebtreesApi::class);
        $allowed_folders_pref = $webtrees_api->getPreference(WebtreesApi::PREF_MEDIA_UPLOAD_ALLOWED_FOLDERS, '');

        // If caller does NOT have api_read_member, restrict listing to allowed upload folders
        if (!$has_read_member && !MediaUploadValidator::isFolderAllowed($folder, $allowed_folders_pref, $tree->name())) {
            return api_response(
                'Insufficient permissions: Folder "' . ($folder === '' ? '.' : $folder) . '" is outside the allowed media upload folders.',
                StatusCodeInterface::STATUS_FORBIDDEN
            );
        }

        $media_filesystem = $tree->mediaFilesystem();
        $unused_lookup    = $unused_only ? array_flip($this->media_file_service->unusedFiles($tree)) : null;

        // Fast single-file existence & checksum check mode
        if ($filename_raw !== '') {
            $filename_check = MediaUploadValidator::normalizeAndValidateFilename($filename_raw);
            if (!$filename_check['ok']) {
                return api_response($filename_check['error'], StatusCodeInterface::STATUS_BAD_REQUEST);
            }

            $target_path = ($folder !== '' ? $folder . '/' : '') . $filename_check['filename'];

            if (!$media_filesystem->fileExists($target_path)) {
                return api_response(['files' => []], StatusCodeInterface::STATUS_OK);
            }

            if ($unused_lookup !== null && !isset($unused_lookup[$target_path])) {
                return api_response(['files' => []], StatusCodeInterface::STATUS_OK);
            }

            $size          = $media_filesystem->fileSize($target_path);
            $last_modified = null;
            try {
                $last_modified = $media_filesystem->lastModified($target_path);
            }
            catch (FilesystemException) {
                $last_modified = null;
            }

            $sha256 = $include_sha256 ? $this->computeFilesystemFileSha256($media_filesystem, $target_path) : null;

            return api_response(
                ['files' => [new MediaFileListItem($target_path, $size, $last_modified, $sha256)]],
                StatusCodeInterface::STATUS_OK
            );
        }

        // Directory listing mode
        $items = [];

        try {
            $listing = $media_filesystem->listContents(
                $folder,
                $recursive ? FilesystemReader::LIST_DEEP : FilesystemReader::LIST_SHALLOW
            );

            foreach ($listing as $attributes) {
                if (!$attributes instanceof StorageAttributes || !$attributes->isFile()) {
                    continue;
                }

                $path = $attributes->path();

                if (MediaUploadValidator::isIgnoredPath($path)) {
                    continue;
                }

                // Filter to allowed folders if caller only has api_write_media
                if (!$has_read_member) {
                    $dir = str_contains($path, '/') ? substr($path, 0, (int) strrpos($path, '/')) : '';
                    if (!MediaUploadValidator::isFolderAllowed($dir, $allowed_folders_pref, $tree->name())) {
                        continue;
                    }
                }

                if ($unused_lookup !== null && !isset($unused_lookup[$path])) {
                    continue;
                }

                $size          = $attributes instanceof FileAttributes ? ($attributes->fileSize() ?? 0) : 0;
                $last_modified = $attributes instanceof FileAttributes ? $attributes->lastModified() : null;
                $sha256        = $include_sha256 ? $this->computeFilesystemFileSha256($media_filesystem, $path) : null;

                $items[] = new MediaFileListItem($path, $size, $last_modified, $sha256);
            }
        }
        catch (FilesystemException) {
            // Non-existent subfolder returns empty list
            $items = [];
        }

        usort($items, static fn (MediaFileListItem $a, MediaFileListItem $b): int => strcmp($a->path, $b->path));

        return api_response(['files' => $items], StatusCodeInterface::STATUS_OK);
    }

    /**
     * Compute SHA-256 of a file stored in a Flysystem operator via streaming.
     *
     * @param FilesystemOperator $filesystem
     * @param string             $path
     *
     * @return string
     */
    private function computeFilesystemFileSha256(FilesystemOperator $filesystem, string $path): string
    {
        $stream = $filesystem->readStream($path);
        try {
            return MediaUploadValidator::hashAndMeasureStream($stream)['sha256'];
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
