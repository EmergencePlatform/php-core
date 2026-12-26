<?php

namespace Emergence\Storage;

use Google\Cloud\Core\Exception\NotFoundException;
use League\Flysystem\FileNotFoundException;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemInterface;
use League\Flysystem\Util;

/**
 * Read-if-exists for hot paths that serve stored objects.
 *
 * Flysystem 1.x asserts existence before every operation, so the obvious
 * "has, then size, then read" sequence costs a remote bucket five calls
 * (has; has + metadata; has + download). readIfExists() makes one: it skips
 * the Filesystem asserts, asks the adapter for the contents directly, and
 * reports a missing object as null instead of an exception. The caller takes
 * the size from the returned string.
 */
class StorageReader
{
    /**
     * Read a whole object, or null when it does not exist
     */
    public static function readIfExists(FilesystemInterface $filesystem, string $path): ?string
    {
        if (!$filesystem instanceof Filesystem) {
            // unknown implementation: keep its own semantics
            return $filesystem->has($path) ? static::contentsOf($filesystem->read($path)) : null;
        }

        $path = Util::normalizePath($path);
        $adapter = $filesystem->getAdapter();

        try {
            if ($adapter instanceof GoogleCloudStorageAdapter) {
                return $adapter->readContents($path);
            }

            return static::contentsOf($adapter->read($path));
        } catch (FileNotFoundException | NotFoundException) {
            return null;
        }
    }

    /**
     * @param mixed $result an adapter read() result (array with 'contents') or a Filesystem read() string
     */
    protected static function contentsOf($result): ?string
    {
        if (is_string($result)) {
            return $result;
        }

        if (is_array($result) && isset($result['contents']) && is_string($result['contents'])) {
            return $result['contents'];
        }

        return null;
    }
}
