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
 * PlaceCoordinatesItem
 *
 * The map coordinates of a place, which is used in a tree
 */
#[OA\Schema(
    title: 'PlaceCoordinatesItem',
    description: 'The map coordinates of a place, which is used in a tree',
    additionalProperties: false,
)]
class PlaceCoordinatesItem
{
    /**
     * @param string        $place
     * @param float|null    $latitude
     * @param float|null    $longitude
     * @param array<string> $trees
     */
    public function __construct(string $place, ?float $latitude, ?float $longitude, array $trees) {
        $this->place     = $place;
        $this->latitude  = $latitude;
        $this->longitude = $longitude;
        $this->trees     = $trees;
    }

    #[OA\Property(
        property: 'place',
        type: 'string',
        description: 'The full name of the place, as used in the GEDCOM data (PLAC)',
        example: 'Westminster, London, England',
    )]
    public string $place;

    #[OA\Property(
        property: 'latitude',
        type: 'number',
        format: 'double',
        nullable: true,
        description: 'The latitude in decimal degrees, or null if the place has no coordinates',
        example: 51.49747,
    )]
    public ?float $latitude;

    #[OA\Property(
        property: 'longitude',
        type: 'number',
        format: 'double',
        nullable: true,
        description: 'The longitude in decimal degrees, or null if the place has no coordinates',
        example: -0.13564,
    )]
    public ?float $longitude;

    #[OA\Property(
        property: 'trees',
        type: 'array',
        description: 'The names of all trees using the place (limited to trees of which the API user is a member). The trees share the same coordinates.',
        items: new OA\Items(
            type: 'string',
            example: 'mytree',
        ),
    )]
    public array $trees;
}
