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
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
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

use DateTimeImmutable;
use Throwable;

use function array_intersect;
use function boolval;
use function ltrim;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strcmp;
use function strlen;
use function strrpos;
use function strtr;
use function substr;
use function trim;
use function usort;

use function Jefferson49\Webtrees\Module\WebtreesApi\Helpers\api_response;


class ListMediaFiles implements RequestHandlerInterface
{
    private TreeService      $tree_service;
    private MediaFileService $media_file_service;
    private SearchService    $search_service;

    public const string METHOD_DESCRIPTION = 'List or check existing media files belonging to a tree (or unused files on disk). Restricted to configured allowed media folders when set.';

    public function __construct(
        TreeService $tree_service,
        MediaFileService $media_file_service,
        SearchService $search_service
    ) {
        $this->tree_service       = $tree_service;
        $this->media_file_service = $media_file_service;
        $this->search_service     = $search_service;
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
                description: 'Optional subfolder relative to the tree\'s configured media folder (see media_directory in GET/get-trees).',
                required: false,
                schema: new OA\Schema(
                    type: 'string',
                    maxLength: 512,
                    default: '',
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
                    default: '',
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
                description: 'If false (default), return media files linked to visible OBJE records in the tree. If true, return media files on disk that are not linked to any OBJE record in any tree (requires api_write_media scope and editor rights).',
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
                description: 'Not found: Tree or requested folder does not exist.',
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

        /** @var WebtreesApi $webtrees_api */
        $webtrees_api          = Registry::container()->get(WebtreesApi::class);
        $allow_api_write_media = boolval($webtrees_api->getPreference(WebtreesApi::PREF_ALLOW_API_WRITE_MEDIA, '0'));
        $allowed_folders_pref  = $webtrees_api->getPreference(WebtreesApi::PREF_MEDIA_UPLOAD_ALLOWED_FOLDERS, '');

        $has_read_member = !empty(array_intersect($scopes, [ScopeRepository::SCOPE_API_READ_MEMBER]));
        $has_write_media = $allow_api_write_media && !empty(array_intersect($scopes, [ScopeRepository::SCOPE_API_WRITE_MEDIA]));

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

        // Enforce scope and tree-level read/editor permissions (no write-only auto-accept/moderator checks on GET)
        if ($unused_only) {
            if (!$has_write_media) {
                return api_response(
                    'Insufficient permissions: Listing unused media files requires the "api_write_media" scope.',
                    StatusCodeInterface::STATUS_FORBIDDEN
                );
            }

            if (!Auth::isEditor($tree)) {
                return api_response(
                    'Insufficient permissions: API user does not have editor rights for the tree.',
                    StatusCodeInterface::STATUS_FORBIDDEN
                );
            }
        } elseif ($has_read_member) {
            if (!Auth::isMember($tree)) {
                return api_response(
                    'Insufficient permissions: API user is not a member of the tree.',
                    StatusCodeInterface::STATUS_FORBIDDEN
                );
            }
        } else {
            if (!Auth::isEditor($tree)) {
                return api_response(
                    'Insufficient permissions: API user does not have editor rights for the tree.',
                    StatusCodeInterface::STATUS_FORBIDDEN
                );
            }
        }

        // Apply configured allowed folders whenever media uploads are enabled and folders are restricted
        $enforce_allowed_folders = $allow_api_write_media && trim($allowed_folders_pref) !== '';

        // Validate folder
        $folder_check = MediaUploadValidator::normalizeAndValidateFolder($folder_raw);
        if (!$folder_check['ok']) {
            return api_response($folder_check['error'], StatusCodeInterface::STATUS_BAD_REQUEST);
        }
        $folder = $folder_check['folder'];

        // Validate optional filename
        $filename = '';
        if ($filename_raw !== '') {
            $filename_check = MediaUploadValidator::normalizeAndValidateFilename($filename_raw);
            if (!$filename_check['ok']) {
                return api_response($filename_check['error'], StatusCodeInterface::STATUS_BAD_REQUEST);
            }
            $filename = $filename_check['filename'];
        }

        // Enforce allowed folders restriction before probing the filesystem
        $scan_roots = [$folder];
        if ($enforce_allowed_folders) {
            if ($filename !== '') {
                if (!MediaUploadValidator::isFolderAllowed($folder, $allowed_folders_pref, $tree->name())) {
                    return api_response(
                        'Insufficient permissions: ' . ($folder === '' ? 'Tree media root' : 'Folder "' . $folder . '"') . ' is outside the allowed media folders.',
                        StatusCodeInterface::STATUS_FORBIDDEN
                    );
                }
            } else {
                $scan_roots = MediaUploadValidator::resolveAllowedScanRoots($folder, $recursive, $allowed_folders_pref, $tree->name());
                if ($scan_roots === null) {
                    return api_response(
                        'Insufficient permissions: ' . ($folder === '' ? 'Tree media root' : 'Folder "' . $folder . '"') . ' is outside the allowed media folders.',
                        StatusCodeInterface::STATUS_FORBIDDEN
                    );
                }
            }
        }

        $media_filesystem = $tree->mediaFilesystem();

        // Return 404 when an explicitly requested subfolder does not exist
        if ($folder !== '') {
            try {
                $folder_exists = $media_filesystem->directoryExists($folder);
            }
            catch (FilesystemException) {
                $folder_exists = false;
            }

            if (!$folder_exists) {
                return api_response(
                    'Not found: Folder "' . $folder . '" does not exist in the tree media directory.',
                    StatusCodeInterface::STATUS_NOT_FOUND
                );
            }
        }

        if ($unused_only) {
            return $this->listUnusedMediaFiles(
                $tree,
                $media_filesystem,
                $folder,
                $filename,
                $recursive,
                $include_sha256,
                $allowed_folders_pref,
                $scan_roots
            );
        }

        return $this->listTreeMediaFiles(
            $tree,
            $media_filesystem,
            $folder,
            $filename,
            $recursive,
            $include_sha256,
            $enforce_allowed_folders,
            $allowed_folders_pref
        );
    }

    /**
     * List or check media files that belong to visible OBJE records of the tree.
     *
     * @param Tree               $tree
     * @param FilesystemOperator $media_filesystem
     * @param string             $folder
     * @param string             $filename
     * @param bool               $recursive
     * @param bool               $include_sha256
     * @param bool               $enforce_allowed_folders
     * @param string             $allowed_folders_pref
     *
     * @return ResponseInterface
     */
    private function listTreeMediaFiles(
        Tree $tree,
        FilesystemOperator $media_filesystem,
        string $folder,
        string $filename,
        bool $recursive,
        bool $include_sha256,
        bool $enforce_allowed_folders,
        string $allowed_folders_pref
    ): ResponseInterface {
        $search_terms = $filename !== '' ? [$filename] : [];
        $tree_paths   = $this->getAccessibleTreeMediaPaths($tree, $search_terms);

        // Fast single-file existence & checksum check mode
        if ($filename !== '') {
            $target_path = ($folder !== '' ? $folder . '/' : '') . $filename;

            if (
                MediaUploadValidator::isIgnoredPath($target_path)
                || !isset($tree_paths[$target_path])
                || !$media_filesystem->fileExists($target_path)
            ) {
                return api_response(['files' => []], StatusCodeInterface::STATUS_OK);
            }

            return api_response(
                ['files' => [$this->buildMediaFileListItem($media_filesystem, $target_path, $include_sha256)]],
                StatusCodeInterface::STATUS_OK
            );
        }

        $items = [];

        foreach ($tree_paths as $path => $_) {
            $dir = str_contains($path, '/') ? substr($path, 0, (int) strrpos($path, '/')) : '';

            if ($folder === '') {
                if (!$recursive && $dir !== '') {
                    continue;
                }
            } else {
                if ($recursive) {
                    if ($dir !== $folder && !str_starts_with($dir, $folder . '/')) {
                        continue;
                    }
                } elseif ($dir !== $folder) {
                    continue;
                }
            }

            if ($enforce_allowed_folders && !MediaUploadValidator::isFolderAllowed($dir, $allowed_folders_pref, $tree->name())) {
                continue;
            }

            try {
                if (!$media_filesystem->fileExists($path)) {
                    continue;
                }
            }
            catch (FilesystemException) {
                continue;
            }

            $items[] = $this->buildMediaFileListItem($media_filesystem, $path, $include_sha256);
        }

        usort($items, static fn (MediaFileListItem $a, MediaFileListItem $b): int => strcmp($a->path, $b->path));

        return api_response(['files' => $items], StatusCodeInterface::STATUS_OK);
    }

    /**
     * List or check media files on disk that are not linked to any OBJE record in any tree.
     *
     * @param Tree               $tree
     * @param FilesystemOperator $media_filesystem
     * @param string             $folder
     * @param string             $filename
     * @param bool               $recursive
     * @param bool               $include_sha256
     * @param string             $allowed_folders_pref
     * @param array<string>      $scan_roots
     *
     * @return ResponseInterface
     */
    private function listUnusedMediaFiles(
        Tree $tree,
        FilesystemOperator $media_filesystem,
        string $folder,
        string $filename,
        bool $recursive,
        bool $include_sha256,
        string $allowed_folders_pref,
        array $scan_roots
    ): ResponseInterface {
        $used_in_any_tree = $this->getAllDatabaseMediaPathsForTreeFilesystem($tree);

        // Fast single-file check mode
        if ($filename !== '') {
            $target_path = ($folder !== '' ? $folder . '/' : '') . $filename;

            if (
                MediaUploadValidator::isIgnoredPath($target_path)
                || isset($used_in_any_tree[$target_path])
                || !$media_filesystem->fileExists($target_path)
            ) {
                return api_response(['files' => []], StatusCodeInterface::STATUS_OK);
            }

            return api_response(
                ['files' => [$this->buildMediaFileListItem($media_filesystem, $target_path, $include_sha256)]],
                StatusCodeInterface::STATUS_OK
            );
        }

        // Directory listing mode across allowed scan roots
        $items      = [];
        $seen_paths = [];

        foreach ($scan_roots as $scan_root) {
            try {
                $listing = $media_filesystem->listContents(
                    $scan_root,
                    $recursive ? FilesystemReader::LIST_DEEP : FilesystemReader::LIST_SHALLOW
                );

                foreach ($listing as $attributes) {
                    if (!$attributes instanceof StorageAttributes || !$attributes->isFile()) {
                        continue;
                    }

                    $path = $attributes->path();

                    if (isset($seen_paths[$path]) || MediaUploadValidator::isIgnoredPath($path)) {
                        continue;
                    }

                    $dir = str_contains($path, '/') ? substr($path, 0, (int) strrpos($path, '/')) : '';
                    if (!MediaUploadValidator::isFolderAllowed($dir, $allowed_folders_pref, $tree->name())) {
                        continue;
                    }

                    if (isset($used_in_any_tree[$path])) {
                        continue;
                    }

                    $seen_paths[$path] = true;

                    $size          = $attributes instanceof FileAttributes ? ($attributes->fileSize() ?? 0) : 0;
                    $last_modified = $this->formatLastModified($attributes instanceof FileAttributes ? $attributes->lastModified() : null);
                    $sha256        = $include_sha256 ? MediaUploadValidator::hashAndMeasureFilesystemFile($media_filesystem, $path)['sha256'] : null;

                    $items[] = new MediaFileListItem($path, $size, $last_modified, $sha256);
                }
            }
            catch (FilesystemException) {
                // Non-existent subfolder returns empty list for this root
            }
        }

        usort($items, static fn (MediaFileListItem $a, MediaFileListItem $b): int => strcmp($a->path, $b->path));

        return api_response(['files' => $items], StatusCodeInterface::STATUS_OK);
    }

    /**
     * Collect normalized relative paths of local media files belonging to visible OBJE records in the tree.
     *
     * @param Tree          $tree
     * @param array<string> $search_terms
     *
     * @return array<string, true>
     */
    private function getAccessibleTreeMediaPaths(Tree $tree, array $search_terms = []): array
    {
        $paths         = [];
        $media_records = $this->search_service->searchMedia([$tree], $search_terms);

        foreach ($media_records as $media) {
            foreach ($media->mediaFiles() as $media_file) {
                if ($media_file->isExternal()) {
                    continue;
                }

                $path = ltrim(strtr($media_file->filename(), ['\\' => '/']), '/');
                if ($path === '' || MediaUploadValidator::isIgnoredPath($path)) {
                    continue;
                }

                $paths[$path] = true;
            }
        }

        return $paths;
    }

    /**
     * Collect normalized relative paths (within the tree's media filesystem) of all files referenced
     * in the database by any tree, so files belonging to other trees are never treated as unused.
     *
     * @param Tree $tree
     *
     * @return array<string, true>
     */
    private function getAllDatabaseMediaPathsForTreeFilesystem(Tree $tree): array
    {
        $tree_media_folder = MediaUploadValidator::getTreeMediaFolder($tree);

        $normalized_prefix = strtr($tree_media_folder, ['\\' => '/']);
        if ($normalized_prefix !== '' && !str_ends_with($normalized_prefix, '/')) {
            $normalized_prefix .= '/';
        }

        $prefix_length = strlen($normalized_prefix);
        $used_paths    = [];

        foreach ($this->media_file_service->allFilesInDatabase($normalized_prefix, true) as $db_path) {
            $normalized_db_path = strtr((string) $db_path, ['\\' => '/']);
            if ($prefix_length > 0 && str_starts_with($normalized_db_path, $normalized_prefix)) {
                $relative = substr($normalized_db_path, $prefix_length);
            } else {
                $relative = $normalized_db_path;
            }

            $relative = ltrim($relative, '/');
            if ($relative !== '') {
                $used_paths[$relative] = true;
            }
        }

        return $used_paths;
    }

    /**
     * Build a MediaFileListItem for a single existing file path in a Flysystem operator.
     *
     * @param FilesystemOperator $media_filesystem
     * @param string             $path
     * @param bool               $include_sha256
     *
     * @return MediaFileListItem
     */
    private function buildMediaFileListItem(
        FilesystemOperator $media_filesystem,
        string $path,
        bool $include_sha256
    ): MediaFileListItem {
        $size = 0;
        try {
            $size = $media_filesystem->fileSize($path);
        }
        catch (FilesystemException) {
            $size = 0;
        }

        $last_modified = null;
        try {
            $last_modified = $this->formatLastModified($media_filesystem->lastModified($path));
        }
        catch (FilesystemException) {
            $last_modified = null;
        }

        $sha256 = $include_sha256 ? MediaUploadValidator::hashAndMeasureFilesystemFile($media_filesystem, $path)['sha256'] : null;

        return new MediaFileListItem($path, $size, $last_modified, $sha256);
    }

    /**
     * Format a Unix timestamp as an ISO 8601 UTC date-time string.
     *
     * @param int|null $timestamp
     *
     * @return string|null
     */
    private function formatLastModified(?int $timestamp): ?string
    {
        if ($timestamp === null) {
            return null;
        }

        return (new DateTimeImmutable('@' . $timestamp))->format(DateTimeImmutable::ATOM);
    }
}
