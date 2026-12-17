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
 * MediaFileListItem
 *
 * Metadata for an existing media file in a tree media directory
 */
#[OA\Schema(
    title: 'MediaFileListItem',
    description: 'Metadata for an existing media file in a tree media directory',
    additionalProperties: false,
)]
class MediaFileListItem
{
    public function __construct(
        string $path,
        int $size,
        ?string $last_modified = null,
        ?string $sha256 = null
    ) {
        $this->path          = $path;
        $this->size          = $size;
        $this->last_modified = $last_modified;
        $this->sha256        = $sha256;
    }

    #[OA\Property(
        property: 'path',
        type: 'string',
        description: 'Path relative to the tree media directory',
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
        property: 'last_modified',
        type: 'string',
        format: 'date-time',
        nullable: true,
        description: 'ISO 8601 timestamp (UTC) of last modification, if provided by the filesystem',
        example: '2024-12-01T15:00:00+00:00',
    )]
    public ?string $last_modified;

    #[OA\Property(
        property: 'sha256',
        type: 'string',
        nullable: true,
        description: 'Lowercase hex-encoded SHA-256 checksum (populated when include_sha256=true)',
        example: 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
    )]
    public ?string $sha256;
}
