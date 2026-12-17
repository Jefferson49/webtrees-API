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

namespace Jefferson49\Webtrees\Module\WebtreesApi\Http\Validation;

use finfo;
use Fisharebest\Webtrees\Mime;
use Fisharebest\Webtrees\Services\MediaFileService;
use Fisharebest\Webtrees\Tree;
use League\Flysystem\FilesystemOperator;
use RuntimeException;

use function array_combine;
use function array_filter;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function explode;
use function fclose;
use function feof;
use function fread;
use function hash_final;
use function hash_init;
use function hash_update;
use function implode;
use function in_array;
use function is_resource;
use function ltrim;
use function method_exists;
use function pathinfo;
use function preg_match;
use function preg_split;
use function rewind;
use function rtrim;
use function sort;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strpbrk;
use function stream_get_meta_data;
use function strlen;
use function strtolower;
use function strtoupper;
use function strtr;
use function trim;

use const FILEINFO_MIME_TYPE;
use const PATHINFO_EXTENSION;


/**
 * Security and path validation helpers for media upload and listing API endpoints.
 */
class MediaUploadValidator
{
    /**
     * Extensions that are always blocked regardless of module settings.
     * Extends webtrees' MediaFileService::BLOCKED_EXTENSIONS with additional web/script/server types.
     */
    public const array HARD_BLOCKED_EXTENSIONS = [
        ...MediaFileService::BLOCKED_EXTENSIONS,
        'asp',
        'aspx',
        'cjs',
        'cmd',
        'htaccess',
        'jar',
        'js',
        'jsp',
        'mjs',
        'phar',
        'php3',
        'php4',
        'php5',
        'php7',
        'php8',
        'phtml',
        'py',
        'rb',
        'svg',
        'svgz',
        'xhtml',
    ];

    /**
     * Expected MIME types for standard media file extensions.
     *
     * @var array<string, array<string>>
     */
    public const array EXTENSION_MIME_MAP = [
        'avif' => ['image/avif'],
        'bmp'  => ['image/bmp', 'image/x-ms-bmp'],
        'gif'  => ['image/gif'],
        'heic' => ['image/heic', 'image/heif'],
        'heif' => ['image/heif', 'image/heic'],
        'jfif' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'jpg'  => ['image/jpeg'],
        'm4a'  => ['audio/mp4', 'audio/x-m4a'],
        'mov'  => ['video/quicktime'],
        'mp3'  => ['audio/mpeg'],
        'mp4'  => ['video/mp4'],
        'ogg'  => ['audio/ogg', 'video/ogg', 'application/ogg'],
        'pdf'  => ['application/pdf'],
        'png'  => ['image/png'],
        'tif'  => ['image/tiff'],
        'tiff' => ['image/tiff'],
        'txt'  => ['text/plain'],
        'wav'  => ['audio/wav', 'audio/x-wav'],
        'webm' => ['video/webm'],
        'webp' => ['image/webp'],
    ];

    /**
     * MIME types that are always blocked even for custom admin-configured extensions.
     */
    public const array HARD_BLOCKED_MIMES = [
        'application/javascript',
        'application/x-dosexec',
        'application/x-executable',
        'application/x-httpd-php',
        'application/x-php',
        'application/x-sh',
        'application/x-shellscript',
        'application/xhtml+xml',
        'image/svg+xml',
        'text/html',
        'text/javascript',
        'text/x-php',
        'text/x-shellscript',
    ];

    /**
     * Special folders ignored by webtrees (mirrors private MediaFileService::IGNORE_FOLDERS
     * in lowercase for case-insensitive path matching).
     */
    public const array IGNORED_FOLDERS = [
        'thumbs',
        'watermarks',
        'thumbs.db',
        '@eadir',
        '.@__thumb',
        '_dav',
    ];

    /**
     * Normalize and validate a relative target folder within a tree media directory.
     *
     * @param string $folder
     *
     * @return array{ok: bool, folder: string, error: string}
     */
    public static function normalizeAndValidateFolder(string $folder): array
    {
        if (str_contains($folder, "\0") || preg_match('/[\x00-\x1F\x7F]/', $folder) === 1) {
            return ['ok' => false, 'folder' => '', 'error' => 'Invalid folder parameter: control characters are not allowed.'];
        }

        $normalized = strtr($folder, ['\\' => '/']);

        if (str_starts_with($normalized, '/')) {
            return ['ok' => false, 'folder' => '', 'error' => 'Invalid folder parameter: absolute paths are not allowed.'];
        }

        $blocked_char = strpbrk($normalized, MediaFileService::BLOCKED_CHARACTERS);
        if ($blocked_char !== false) {
            return ['ok' => false, 'folder' => '', 'error' => 'Invalid folder parameter: "' . $blocked_char[0] . '" is not allowed.'];
        }

        $normalized = rtrim($normalized, '/');

        if ($normalized === '') {
            return ['ok' => true, 'folder' => '', 'error' => ''];
        }

        if (strlen($normalized) > 512) {
            return ['ok' => false, 'folder' => '', 'error' => 'Invalid folder parameter: maximum path length exceeded.'];
        }

        $segments = explode('/', $normalized);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return ['ok' => false, 'folder' => '', 'error' => 'Invalid folder parameter: path traversal or empty segments are not allowed.'];
            }

            if (str_starts_with($segment, '.') || str_ends_with($segment, '.') || trim($segment) !== $segment) {
                return ['ok' => false, 'folder' => '', 'error' => 'Invalid folder parameter: hidden folders or leading/trailing dots/spaces are not allowed.'];
            }

            if (preg_match('/[<>:"|?*]/', $segment) === 1) {
                return ['ok' => false, 'folder' => '', 'error' => 'Invalid folder parameter: contains illegal path characters.'];
            }

            if (in_array(strtolower($segment), self::IGNORED_FOLDERS, true)) {
                return ['ok' => false, 'folder' => '', 'error' => 'Invalid folder parameter: reserved webtrees folder name "' . $segment . '" is not allowed.'];
            }
        }

        return ['ok' => true, 'folder' => implode('/', $segments), 'error' => ''];
    }

    /**
     * Validate a single target filename (without any directory separators).
     *
     * @param string $filename
     *
     * @return array{ok: bool, filename: string, extension: string, error: string}
     */
    public static function normalizeAndValidateFilename(string $filename): array
    {
        if ($filename === '') {
            return ['ok' => false, 'filename' => '', 'extension' => '', 'error' => 'Invalid filename parameter: filename must not be empty.'];
        }

        if (str_contains($filename, "\0") || preg_match('/[\x00-\x1F\x7F]/', $filename) === 1) {
            return ['ok' => false, 'filename' => '', 'extension' => '', 'error' => 'Invalid filename parameter: control characters are not allowed.'];
        }

        if (str_contains($filename, '/') || str_contains($filename, '\\')) {
            return ['ok' => false, 'filename' => '', 'extension' => '', 'error' => 'Invalid filename parameter: directory separators are not allowed; use the folder parameter instead.'];
        }

        if ($filename === '.' || $filename === '..' || str_starts_with($filename, '.') || str_ends_with($filename, '.') || trim($filename) !== $filename) {
            return ['ok' => false, 'filename' => '', 'extension' => '', 'error' => 'Invalid filename parameter: hidden files or leading/trailing dots/spaces are not allowed.'];
        }

        if (strlen($filename) > 255) {
            return ['ok' => false, 'filename' => '', 'extension' => '', 'error' => 'Invalid filename parameter: maximum length of 255 bytes exceeded.'];
        }

        $blocked_char = strpbrk($filename, MediaFileService::BLOCKED_CHARACTERS);
        if ($blocked_char !== false) {
            return ['ok' => false, 'filename' => '', 'extension' => '', 'error' => 'Invalid filename parameter: "' . $blocked_char[0] . '" is not allowed.'];
        }

        if (preg_match('/[<>:"|?*]/', $filename) === 1) {
            return ['ok' => false, 'filename' => '', 'extension' => '', 'error' => 'Invalid filename parameter: contains illegal characters.'];
        }

        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));

        if ($extension === '') {
            return ['ok' => false, 'filename' => '', 'extension' => '', 'error' => 'Invalid filename parameter: file extension is required.'];
        }

        return ['ok' => true, 'filename' => $filename, 'extension' => $extension, 'error' => ''];
    }

    /**
     * Parse the configured allowed folders preference into normalized entries.
     * Supports global entries ("documents", ".", "*") and tree-scoped entries
     * ("mytree:documents", "mytree:.", "mytree:*").
     *
     * @param string $raw_pref
     *
     * @return array<array{tree: ?string, folder: string}>
     */
    public static function parseAllowedFolders(string $raw_pref): array
    {
        $parts  = preg_split('/[\r\n,]+/', $raw_pref) ?: [];
        $result = [];
        $seen   = [];

        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed === '') {
                continue;
            }

            $entry_tree   = null;
            $folder_token = $trimmed;

            if (str_contains($trimmed, ':')) {
                [$tree_part, $folder_part] = explode(':', $trimmed, 2);
                $entry_tree   = trim($tree_part);
                $folder_token = trim($folder_part);

                if ($entry_tree === '' || $folder_token === '') {
                    continue;
                }
            }

            if ($folder_token === '*' || $folder_token === '.') {
                $normalized_folder = $folder_token;
            }
            else {
                $normalized_folder = trim(strtr($folder_token, ['\\' => '/']), '/');
                if ($normalized_folder === '') {
                    continue;
                }
            }

            $key = ($entry_tree ?? '*') . ':' . $normalized_folder;
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $result[]   = ['tree' => $entry_tree, 'folder' => $normalized_folder];
            }
        }

        return $result;
    }

    /**
     * Check whether a normalized target folder is permitted by the allowed-folders setting.
     *
     * @param string $normalized_folder
     * @param string $raw_allowed_folders_pref
     * @param string $tree_name
     *
     * @return bool
     */
    public static function isFolderAllowed(
        string $normalized_folder,
        string $raw_allowed_folders_pref,
        string $tree_name = ''
    ): bool {
        // Empty setting means any valid folder within the tree media directory is permitted;
        // a non-empty setting containing only malformed entries fails closed.
        if (trim($raw_allowed_folders_pref) === '') {
            return true;
        }

        $allowed = self::parseAllowedFolders($raw_allowed_folders_pref);
        if ($allowed === []) {
            return false;
        }

        foreach ($allowed as $entry) {
            if ($entry['tree'] !== null && ($tree_name === '' || $entry['tree'] !== $tree_name)) {
                continue;
            }

            $folder_rule = $entry['folder'];

            if ($folder_rule === '*') {
                return true;
            }

            if ($folder_rule === '.' && $normalized_folder === '') {
                return true;
            }

            if ($normalized_folder === $folder_rule || str_starts_with($normalized_folder, $folder_rule . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve the minimal set of relative folder roots to scan for a tree under the allowed-folders setting.
     * Returns null if access to the requested folder is completely forbidden.
     *
     * @param string $normalized_folder
     * @param bool   $recursive
     * @param string $raw_allowed_folders_pref
     * @param string $tree_name
     *
     * @return array<string>|null
     */
    public static function resolveAllowedScanRoots(
        string $normalized_folder,
        bool $recursive,
        string $raw_allowed_folders_pref,
        string $tree_name = ''
    ): ?array {
        if (trim($raw_allowed_folders_pref) === '') {
            return [$normalized_folder];
        }

        $allowed = self::parseAllowedFolders($raw_allowed_folders_pref);
        if ($allowed === []) {
            return null;
        }

        $tree_rules = [];
        foreach ($allowed as $entry) {
            if ($entry['tree'] !== null && ($tree_name === '' || $entry['tree'] !== $tree_name)) {
                continue;
            }
            $tree_rules[] = $entry['folder'];
        }

        if ($tree_rules === []) {
            return null;
        }

        if (self::isFolderAllowed($normalized_folder, $raw_allowed_folders_pref, $tree_name)) {
            return [$normalized_folder];
        }

        if (!$recursive) {
            return null;
        }

        $candidate_roots = [];
        foreach ($tree_rules as $rule) {
            if ($rule === '*' || $rule === '.') {
                continue;
            }

            if ($normalized_folder === '' || str_starts_with($rule, $normalized_folder . '/')) {
                $candidate_roots[] = $rule;
            }
        }

        if ($candidate_roots === []) {
            return null;
        }

        sort($candidate_roots);

        // Deduplicate overlapping descendant roots (e.g. keep "AFH" when "AFH/sub" is also listed)
        $roots = [];
        foreach ($candidate_roots as $candidate) {
            $covered = false;
            foreach ($roots as $existing) {
                if ($candidate === $existing || str_starts_with($candidate, $existing . '/')) {
                    $covered = true;
                    break;
                }
            }
            if (!$covered) {
                $roots[] = $candidate;
            }
        }

        return $roots;
    }

    /**
     * Parse configured allowed extensions into normalized lowercase extension strings.
     *
     * @param string $raw_pref
     *
     * @return array<string>
     */
    public static function parseAllowedExtensions(string $raw_pref): array
    {
        $parts = preg_split('/[\r\n,\s;]+/', $raw_pref) ?: [];
        $extensions = array_map(
            static fn (string $ext): string => ltrim(strtolower(trim($ext)), '.'),
            $parts
        );
        $extensions = array_filter(
            $extensions,
            static fn (string $ext): bool => $ext !== '' && !in_array($ext, self::HARD_BLOCKED_EXTENSIONS, true)
        );

        return array_values(array_unique($extensions));
    }

    /**
     * Return all built-in MIME-verified media extensions for admin select options.
     *
     * @return array<string, string>
     */
    public static function getSupportedExtensions(): array
    {
        $keys = array_keys(self::EXTENSION_MIME_MAP);

        return array_combine($keys, $keys);
    }

    /**
     * Validate a file's extension and detected MIME type against security rules and settings.
     *
     * @param string $extension
     * @param string $detected_mime
     * @param string $raw_allowed_extensions_pref
     *
     * @return array{ok: bool, error: string}
     */
    public static function validateExtensionAndMime(
        string $extension,
        string $detected_mime,
        string $raw_allowed_extensions_pref
    ): array {
        $ext  = strtolower($extension);
        $mime = strtolower(trim($detected_mime));

        if (in_array($ext, self::HARD_BLOCKED_EXTENSIONS, true)) {
            return ['ok' => false, 'error' => 'File extension "' . $ext . '" is blocked for security reasons.'];
        }

        $allowed_extensions = self::parseAllowedExtensions($raw_allowed_extensions_pref);

        if (!in_array($ext, $allowed_extensions, true)) {
            return ['ok' => false, 'error' => 'File extension "' . $ext . '" is not in the allowed extensions list.'];
        }

        if (in_array($mime, self::HARD_BLOCKED_MIMES, true)) {
            return ['ok' => false, 'error' => 'Detected MIME type "' . $mime . '" is blocked for security reasons.'];
        }

        if (isset(self::EXTENSION_MIME_MAP[$ext])) {
            if (!in_array($mime, self::EXTENSION_MIME_MAP[$ext], true)) {
                return [
                    'ok'    => false,
                    'error' => 'Detected MIME type "' . $mime . '" does not match extension ".' . $ext . '".',
                ];
            }
        } else {
            $upper_ext = strtoupper($ext);
            if (isset(Mime::TYPES[$upper_ext]) && $mime !== strtolower(Mime::TYPES[$upper_ext])) {
                return [
                    'ok'    => false,
                    'error' => 'Detected MIME type "' . $mime . '" does not match extension ".' . $ext . '".',
                ];
            }
        }

        return ['ok' => true, 'error' => ''];
    }

    /**
     * Validate an optional hex-encoded SHA-256 string.
     *
     * @param string $sha256
     *
     * @return bool
     */
    public static function validateSha256(string $sha256): bool
    {
        return preg_match('/^[a-f0-9]{64}$/i', $sha256) === 1;
    }

    /**
     * Detect MIME type from the first 8 KB of a seekable stream resource, then rewind it.
     *
     * @param resource $resource
     *
     * @return string
     */
    public static function detectMimeFromStream($resource): string
    {
        if (!is_resource($resource)) {
            throw new RuntimeException('Invalid stream resource for MIME detection.');
        }

        rewind($resource);
        $sample = fread($resource, 8192);
        rewind($resource);

        if ($sample === false || $sample === '') {
            return Mime::DEFAULT_TYPE;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->buffer($sample);

        return is_string($mime) && $mime !== '' ? strtolower($mime) : Mime::DEFAULT_TYPE;
    }

    /**
     * Compute SHA-256 checksum and exact byte size of a stream resource in chunks.
     * Rewinds the stream before and after reading if it is seekable.
     *
     * @param resource $resource
     *
     * @return array{sha256: string, size: int}
     */
    public static function hashAndMeasureStream($resource): array
    {
        if (!is_resource($resource)) {
            throw new RuntimeException('Invalid stream resource for hashing.');
        }

        $meta     = stream_get_meta_data($resource);
        $seekable = !empty($meta['seekable']);

        if ($seekable) {
            rewind($resource);
        }

        $ctx  = hash_init('sha256');
        $size = 0;

        while (!feof($resource)) {
            $chunk = fread($resource, 65536);
            if ($chunk === false) {
                throw new RuntimeException('Failed to read stream while computing SHA-256 checksum.');
            }
            if ($chunk !== '') {
                hash_update($ctx, $chunk);
                $size += strlen($chunk);
            }
        }

        if ($seekable) {
            rewind($resource);
        }

        return [
            'sha256' => hash_final($ctx),
            'size'   => $size,
        ];
    }

    /**
     * Compute SHA-256 checksum and exact byte size of a file stored in a Flysystem operator.
     *
     * @param FilesystemOperator $filesystem
     * @param string             $path
     *
     * @return array{sha256: string, size: int}
     */
    public static function hashAndMeasureFilesystemFile(FilesystemOperator $filesystem, string $path): array
    {
        $stream = $filesystem->readStream($path);
        try {
            return self::hashAndMeasureStream($stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * Get the configured media folder of a tree across webtrees 2.2 (<2.2.6) and 2.2.6+/2.3.
     *
     * @param Tree $tree
     *
     * @return string
     */
    public static function getTreeMediaFolder(Tree $tree): string
    {
        return method_exists($tree, 'mediaFolder')
            ? $tree->mediaFolder()
            : $tree->getPreference('MEDIA_DIRECTORY');
    }

    /**
     * Check whether a relative path inside a media filesystem belongs to an ignored webtrees folder.
     *
     * @param string $path
     *
     * @return bool
     */
    public static function isIgnoredPath(string $path): bool
    {
        $segments = explode('/', strtr($path, ['\\' => '/']));

        foreach ($segments as $segment) {
            if (in_array(strtolower($segment), self::IGNORED_FOLDERS, true)) {
                return true;
            }
        }

        return false;
    }
}
