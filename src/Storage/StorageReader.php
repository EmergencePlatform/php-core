<?php

namespace Emergence\Storage;

use Google\Cloud\Core\Exception\NotFoundException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToReadFile;

/**
 * Read-if-exists for hot paths that serve stored objects.
 *
 * One storage call on the hit path: Flysystem 3's read() goes straight to
 * the adapter (a single download on Google Cloud Storage, one
 * file_get_contents on local disk). A missing object is reported as null
 * rather than an exception; the caller takes the size from the string.
 * Only when a read fails is a second call made, to tell "missing" from
 * any other error (which is rethrown).
 */
class StorageReader
{
    /**
     * Read a whole object, or null when it does not exist
     */
    public static function readIfExists(FilesystemOperator $filesystem, string $path): ?string
    {
        try {
            return $filesystem->read($path);
        } catch (UnableToReadFile $e) {
            if (static::isMissing($filesystem, $path, $e)) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Open a read stream on an object, or null when it does not exist
     *
     * @return resource|null
     */
    public static function readStreamIfExists(FilesystemOperator $filesystem, string $path)
    {
        try {
            return $filesystem->readStream($path);
        } catch (UnableToReadFile $e) {
            if (static::isMissing($filesystem, $path, $e)) {
                return null;
            }

            throw $e;
        }
    }

    protected static function isMissing(FilesystemOperator $filesystem, string $path, UnableToReadFile $e): bool
    {
        if ($e->getPrevious() instanceof NotFoundException) {
            return true;
        }

        return !$filesystem->fileExists($path);
    }
}
