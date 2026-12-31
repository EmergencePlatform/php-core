<?php

namespace Emergence\Storage;

use League\Flysystem\CorruptedPathDetected;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\PathTraversalDetected;
use League\Flysystem\StorageAttributes;

/**
 * Flysystem 1-shaped metadata arrays from Flysystem 3, for the
 * src-compat site file classes (SiteFile, SiteCollection, Emergence_FS)
 * that were written against them:
 *
 *     ['type' => 'file'|'dir', 'path', 'timestamp', 'size' (files),
 *      'dirname', 'basename', 'extension', 'filename']
 */
class FileEntry
{
    /**
     * Metadata of the file or directory at $path, or null when neither
     * exists
     *
     * Flysystem refuses a path with control or invisible characters, invalid
     * UTF-8, or `..` above the root. Nothing can exist there, and request
     * URLs reach this unfiltered, so that is null too, not an exception.
     *
     * @return array<string,mixed>|null
     */
    public static function stat(FilesystemOperator $filesystem, string $path): ?array
    {
        try {
            return static::statPath($filesystem, trim($path, '/'));
        } catch (CorruptedPathDetected|PathTraversalDetected) {
            return null;
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    protected static function statPath(FilesystemOperator $filesystem, string $path): ?array
    {
        if ($path !== '' && $filesystem->fileExists($path)) {
            return static::withPathInfo([
                'type' => 'file',
                'path' => $path,
                'timestamp' => $filesystem->lastModified($path),
                'size' => $filesystem->fileSize($path),
            ]);
        }

        if ($filesystem->directoryExists($path)) {
            return static::withPathInfo([
                'type' => 'dir',
                'path' => $path,
                'timestamp' => $filesystem->lastModified($path),
            ]);
        }

        return null;
    }

    /**
     * Entries under $path, sorted by path as Flysystem 1 returned them
     *
     * @return list<array<string,mixed>>
     */
    public static function listing(FilesystemOperator $filesystem, string $path = '', bool $deep = false): array
    {
        $entries = [];

        foreach ($filesystem->listContents($path, $deep)->sortByPath() as $attributes) {
            $entries[] = static::fromAttributes($attributes);
        }

        return $entries;
    }

    /**
     * @return array<string,mixed>
     */
    public static function fromAttributes(StorageAttributes $attributes): array
    {
        $entry = [
            'type' => $attributes->isFile() ? 'file' : 'dir',
            'path' => $attributes->path(),
            'timestamp' => $attributes->lastModified(),
        ];

        if ($attributes instanceof FileAttributes) {
            $entry['size'] = $attributes->fileSize();
        }

        return static::withPathInfo($entry);
    }

    /**
     * Add dirname, basename, extension and filename for the entry's path
     * (what Flysystem 1's Util::pathinfo() added)
     *
     * @param array<string,mixed> $entry
     *
     * @return array<string,mixed>
     */
    public static function withPathInfo(array $entry): array
    {
        $path = (string) $entry['path'];
        $basename = basename($path);
        $dirname = dirname($path);

        $entry['dirname'] = ($dirname === '.' || $dirname === '/') ? '' : $dirname;
        $entry['basename'] = $basename;
        $entry['filename'] = pathinfo($basename, PATHINFO_FILENAME);

        if (str_contains($basename, '.')) {
            $entry['extension'] = pathinfo($basename, PATHINFO_EXTENSION);
        }

        return $entry;
    }
}
