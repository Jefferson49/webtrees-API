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

namespace Jefferson49\Webtrees\Module\WebtreesApi\Http\Schema;

use OpenApi\Attributes as OA;


/**
 * MediaFileItem
 *
 * Result of uploading a media file to a tree media directory
 */
#[OA\Schema(
    title: 'MediaFileItem',
    description: 'Result of uploading a media file to a tree media directory',
    additionalProperties: false,
)]
class MediaFileItem
{
    public function __construct(
        string $status,
        string $path,
        int $size,
        string $sha256,
        string $mime_type
    ) {
        $this->status    = $status;
        $this->path      = $path;
        $this->size      = $size;
        $this->sha256    = $sha256;
        $this->mime_type = $mime_type;
    }

    #[OA\Property(
        property: 'status',
        type: 'string',
        enum: ['created', 'already_exists'],
        description: 'Whether the file was newly created or already existed with an identical SHA-256 checksum',
        example: 'created',
    )]
    public string $status;

    #[OA\Property(
        property: 'path',
        type: 'string',
        description: 'Path relative to the tree media directory, suitable for the GEDCOM 1 FILE tag',
        example: 'documents/birth-certificate-1890.jpg',
    )]
    public string $path;

    #[OA\Property(
        property: 'size',
        type: 'integer',
        description: 'File size in bytes',
        example: 245760,
    )]
    public int $size;

    #[OA\Property(
        property: 'sha256',
        type: 'string',
        description: 'Lowercase hex-encoded SHA-256 checksum of the file',
        example: 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
    )]
    public string $sha256;

    #[OA\Property(
        property: 'mime_type',
        type: 'string',
        description: 'Detected MIME type of the uploaded file',
        example: 'image/jpeg',
    )]
    public string $mime_type;
}
