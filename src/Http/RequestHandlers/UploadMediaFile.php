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
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Validator;
use Jefferson49\Webtrees\Log\CustomModuleLog;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response400;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response401;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response403;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response404;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response406;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response409;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response413;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response429;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Response\Response500;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Schema\MediaFileItem;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Validation\CheckAccess;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Validation\MediaUploadValidator;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Validation\QueryParamValidator;
use Jefferson49\Webtrees\Module\WebtreesApi\WebtreesApi;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\RequestHandlerInterface;

use RuntimeException;
use Throwable;

use function fclose;
use function fopen;
use function fwrite;
use function hash_equals;
use function is_resource;
use function rewind;
use function stream_copy_to_stream;
use function stream_get_meta_data;
use function strtolower;
use function trim;

use const UPLOAD_ERR_FORM_SIZE;
use const UPLOAD_ERR_INI_SIZE;
use const UPLOAD_ERR_NO_FILE;
use const UPLOAD_ERR_OK;
use const UPLOAD_ERR_PARTIAL;
use function Jefferson49\Webtrees\Module\WebtreesApi\Helpers\api_response;


class UploadMediaFile implements RequestHandlerInterface
{
    private TreeService $tree_service;

    public const string METHOD_DESCRIPTION = 'Upload a single media file into a tree media directory without overwriting existing files.';

    public function __construct(TreeService $tree_service)
    {
        $this->tree_service = $tree_service;
    }

    #[OA\Post(
        path: '/' . WebtreesApi::PATH_UPLOAD_MEDIA_FILE,
        description: self::METHOD_DESCRIPTION,
        tags: ['webtrees'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    type: 'object',
                    required: ['tree', 'file'],
                    properties: [
                        new OA\Property(
                            property: 'tree',
                            type: 'string',
                            description: 'The name of the tree.',
                            example: 'mytree',
                        ),
                        new OA\Property(
                            property: 'file',
                            type: 'string',
                            format: 'binary',
                            description: 'The media file to upload.',
                        ),
                        new OA\Property(
                            property: 'folder',
                            type: 'string',
                            description: 'Optional target subfolder relative to the tree media directory (e.g. "documents/scans").',
                            example: 'documents',
                        ),
                        new OA\Property(
                            property: 'filename',
                            type: 'string',
                            description: 'Optional target filename (defaults to the uploaded client filename). Must not include directory separators.',
                            example: 'birth-certificate-1890.jpg',
                        ),
                        new OA\Property(
                            property: 'sha256',
                            type: 'string',
                            description: 'Optional 64-character hex-encoded SHA-256 checksum to verify upload integrity.',
                            example: 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
                        ),
                    ],
                ),
            ),
        ),
        responses: [
            new OA\Response(
                response: '200',
                description: 'OK: File already exists with an identical SHA-256 checksum (idempotent).',
                content: new OA\MediaType(
                    mediaType: 'application/json',
                    schema: new OA\Schema(ref: MediaFileItem::class),
                ),
            ),
            new OA\Response(
                response: '201',
                description: 'Created: Media file uploaded successfully.',
                content: new OA\MediaType(
                    mediaType: 'application/json',
                    schema: new OA\Schema(ref: MediaFileItem::class),
                ),
            ),
            new OA\Response(
                response: '400',
                description: 'Bad request: Validation of input parameters, file type, or checksum failed.',
                ref: Response400::class,
            ),
            new OA\Response(
                response: '401',
                description: 'Unauthorized: Missing authorization header or bearer token.',
                ref: Response401::class,
            ),
            new OA\Response(
                response: '403',
                description: 'Unauthorized: Insufficient permissions, scope disabled, or target folder not allowed.',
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
                response: '409',
                description: 'Conflict: Target file already exists with different content; overwriting is not permitted.',
                ref: Response409::class,
            ),
            new OA\Response(
                response: '413',
                description: 'Payload Too Large: Uploaded file exceeds configured or PHP upload size limit.',
                ref: Response413::class,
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
            return $this->uploadMediaFile($request);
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
    private function uploadMediaFile(ServerRequestInterface $request): ResponseInterface
    {
        // Support parameters in multipart form body with fallback to query parameters
        $tree_name       = $this->getStringParam($request, 'tree');
        $folder_raw      = $this->getStringParam($request, 'folder');
        $filename_raw    = $this->getStringParam($request, 'filename');
        $expected_sha256 = strtolower(trim($this->getStringParam($request, 'sha256')));

        // Validate tree
        $tree_validation_response = QueryParamValidator::validateTreeName($this->tree_service, $tree_name);
        if ($tree_validation_response->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
            return $tree_validation_response;
        }

        $tree = $this->tree_service->all()->get($tree_name);

        // Check user write access (editor required, no moderator, no auto-accept)
        $user_rights_validation_response = CheckAccess::checkUserWriteAccess($tree);
        if ($user_rights_validation_response->getStatusCode() !== StatusCodeInterface::STATUS_OK) {
            return $user_rights_validation_response;
        }

        /** @var WebtreesApi $webtrees_api */
        $webtrees_api           = Registry::container()->get(WebtreesApi::class);
        $allowed_folders_pref   = $webtrees_api->getPreference(WebtreesApi::PREF_MEDIA_UPLOAD_ALLOWED_FOLDERS, '');
        $allowed_exts_pref      = $webtrees_api->getPreference(WebtreesApi::PREF_MEDIA_UPLOAD_ALLOWED_EXTENSIONS, WebtreesApi::DEFAULT_MEDIA_UPLOAD_ALLOWED_EXTENSIONS);
        $max_file_size_mb       = (int) $webtrees_api->getPreference(WebtreesApi::PREF_MEDIA_UPLOAD_MAX_FILE_SIZE_MB, (string) WebtreesApi::DEFAULT_MEDIA_UPLOAD_MAX_FILE_SIZE_MB);
        $max_file_size_bytes    = max(1, $max_file_size_mb) * 1024 * 1024;

        // Validate optional SHA-256 format before touching the file
        if ($expected_sha256 !== '' && !MediaUploadValidator::validateSha256($expected_sha256)) {
            return api_response('Invalid sha256 parameter: expected 64 hexadecimal characters.', StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        // Validate folder path
        $folder_check = MediaUploadValidator::normalizeAndValidateFolder($folder_raw);
        if (!$folder_check['ok']) {
            return api_response($folder_check['error'], StatusCodeInterface::STATUS_BAD_REQUEST);
        }
        $folder = $folder_check['folder'];

        // Check folder against configured allowlist
        if (!MediaUploadValidator::isFolderAllowed($folder, $allowed_folders_pref, $tree->name())) {
            return api_response(
                'Insufficient permissions: Target folder "' . ($folder === '' ? '.' : $folder) . '" is not permitted by the media upload allowed folders setting.',
                StatusCodeInterface::STATUS_FORBIDDEN
            );
        }

        // Validate uploaded file presence and PHP upload status
        $uploaded_files = $request->getUploadedFiles();
        $uploaded_file  = $uploaded_files['file'] ?? null;

        if (!$uploaded_file instanceof UploadedFileInterface) {
            return api_response('Missing uploaded file in multipart field "file".', StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        $upload_error = $uploaded_file->getError();
        if ($upload_error !== UPLOAD_ERR_OK) {
            return match ($upload_error) {
                UPLOAD_ERR_INI_SIZE,
                UPLOAD_ERR_FORM_SIZE => api_response('Uploaded file exceeds server upload size limit.', StatusCodeInterface::STATUS_PAYLOAD_TOO_LARGE),
                UPLOAD_ERR_PARTIAL   => api_response('Uploaded file was only partially received.', StatusCodeInterface::STATUS_BAD_REQUEST),
                UPLOAD_ERR_NO_FILE   => api_response('No file was uploaded.', StatusCodeInterface::STATUS_BAD_REQUEST),
                default              => api_response('File upload failed with PHP upload error code ' . $upload_error . '.', StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR),
            };
        }

        // Resolve and validate filename
        $effective_filename = $filename_raw !== '' ? $filename_raw : (string) ($uploaded_file->getClientFilename() ?? '');
        $filename_check     = MediaUploadValidator::normalizeAndValidateFilename($effective_filename);
        if (!$filename_check['ok']) {
            return api_response($filename_check['error'], StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        $filename  = $filename_check['filename'];
        $extension = $filename_check['extension'];

        // Obtain a seekable stream resource for MIME sniffing, SHA-256 verification, and Flysystem write
        $resource = $this->toSeekableStream($uploaded_file);

        try {
            // Compute actual SHA-256 and exact byte size by streaming
            $measured    = MediaUploadValidator::hashAndMeasureStream($resource);
            $actual_sha  = $measured['sha256'];
            $actual_size = $measured['size'];

            if ($actual_size === 0) {
                return api_response('Uploaded file is empty (0 bytes).', StatusCodeInterface::STATUS_BAD_REQUEST);
            }

            if ($actual_size > $max_file_size_bytes) {
                return api_response(
                    'Uploaded file exceeds the configured maximum size of ' . $max_file_size_mb . ' MB.',
                    StatusCodeInterface::STATUS_PAYLOAD_TOO_LARGE
                );
            }

            // Verify optional client-supplied SHA-256 checksum
            if ($expected_sha256 !== '' && !hash_equals($expected_sha256, $actual_sha)) {
                return api_response(
                    'SHA-256 checksum mismatch: uploaded file content does not match the provided sha256 parameter.',
                    StatusCodeInterface::STATUS_BAD_REQUEST
                );
            }

            // Detect real MIME type from file bytes and verify against extension + allowlist
            $detected_mime = MediaUploadValidator::detectMimeFromStream($resource);
            $mime_check    = MediaUploadValidator::validateExtensionAndMime($extension, $detected_mime, $allowed_exts_pref);
            if (!$mime_check['ok']) {
                return api_response($mime_check['error'], StatusCodeInterface::STATUS_BAD_REQUEST);
            }

            $target_path      = ($folder !== '' ? $folder . '/' : '') . $filename;
            $media_filesystem = $tree->mediaFilesystem();

            // Never overwrite existing files: idempotent 200 if identical SHA-256, otherwise 409 Conflict
            if ($media_filesystem->fileExists($target_path)) {
                $existing_stream = $media_filesystem->readStream($target_path);
                try {
                    $existing_measured = MediaUploadValidator::hashAndMeasureStream($existing_stream);
                } finally {
                    if (is_resource($existing_stream)) {
                        fclose($existing_stream);
                    }
                }

                if (hash_equals($existing_measured['sha256'], $actual_sha)) {
                    return api_response(
                        new MediaFileItem(
                            status:    'already_exists',
                            path:      $target_path,
                            size:      $actual_size,
                            sha256:    $actual_sha,
                            mime_type: $detected_mime,
                        ),
                        StatusCodeInterface::STATUS_OK
                    );
                }

                return api_response(
                    'Conflict: File "' . $target_path . '" already exists with different content; overwriting is not permitted.',
                    StatusCodeInterface::STATUS_CONFLICT
                );
            }

            // Write new media file via webtrees' Flysystem media filesystem
            rewind($resource);
            $media_filesystem->writeStream($target_path, $resource);

            CustomModuleLog::addDebugLog(
                $webtrees_api,
                'Uploaded media file "' . $target_path . '" (' . $actual_size . ' bytes, sha256=' . $actual_sha . ') to tree "' . $tree->name() . '".'
            );

            return api_response(
                new MediaFileItem(
                    status:    'created',
                    path:      $target_path,
                    size:      $actual_size,
                    sha256:    $actual_sha,
                    mime_type: $detected_mime,
                ),
                StatusCodeInterface::STATUS_CREATED
            );
        } finally {
            if (is_resource($resource)) {
                fclose($resource);
            }
        }
    }

    /**
     * Read a string parameter from parsedBody (multipart form fields) with fallback to queryParams.
     *
     * @param ServerRequestInterface $request
     * @param string                 $name
     *
     * @return string
     */
    private function getStringParam(ServerRequestInterface $request, string $name): string
    {
        $value = Validator::parsedBody($request)->string($name, '');

        if ($value === '') {
            $value = Validator::queryParams($request)->string($name, '');
        }

        return $value;
    }

    /**
     * Convert an uploaded PSR-7 file into a seekable PHP stream resource.
     *
     * @param UploadedFileInterface $uploaded_file
     *
     * @return resource
     */
    private function toSeekableStream(UploadedFileInterface $uploaded_file)
    {
        $psr_stream = $uploaded_file->getStream();
        $resource   = $psr_stream->detach();

        if (is_resource($resource)) {
            $meta = stream_get_meta_data($resource);
            if (!empty($meta['seekable'])) {
                rewind($resource);
                return $resource;
            }
        }

        $temp = fopen('php://temp', 'r+b');
        if ($temp === false) {
            throw new RuntimeException('Failed to open temporary stream for uploaded media file.');
        }

        if (is_resource($resource)) {
            stream_copy_to_stream($resource, $temp);
            fclose($resource);
        } else {
            fwrite($temp, (string) $psr_stream);
        }

        rewind($temp);

        return $temp;
    }
}
