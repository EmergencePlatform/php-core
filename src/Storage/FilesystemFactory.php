<?php

namespace Emergence\Storage;

use Google\Cloud\Storage\StorageClient;
use InvalidArgumentException;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;
use League\Flysystem\Visibility;

/**
 * Builds Flysystem 3 filesystems from declarative config arrays, so a
 * deployment can back any storage bucket with local disk or Google Cloud
 * Storage without code changes:
 *
 *     FilesystemFactory::createFromConfig([
 *         'driver' => 'local',
 *         'root' => '/var/data/media',
 *     ]);
 *
 *     FilesystemFactory::createFromConfig([
 *         'driver' => 'gcs',
 *         'bucket' => 'my-site-media',
 *
 *         // optional path prefix within the bucket, so multiple
 *         // deployments can share one bucket under distinct prefixes.
 *         // Normalized to `{prefix}/` form: leading slashes are trimmed
 *         // and exactly one trailing slash is ensured, so `my-prefix`,
 *         // `my-prefix/`, and `/my-prefix` are all equivalent. Omit (or
 *         // pass '') to address the bucket root, unchanged from before
 *         // this option existed.
 *         'prefix' => '',
 *
 *         // optional, else resolved from credentials
 *         'project_id' => null,
 *
 *         // optional path to a service-account JSON key; omit to use
 *         // Application Default Credentials (e.g. the runtime service
 *         // account on GCE/Cloud Run, or GOOGLE_APPLICATION_CREDENTIALS)
 *         'key_file' => null,
 *     ]);
 *
 * GCS access tokens are kept in the framework Cache (CacheItemPool) when it
 * persists across requests (APCu), instead of the client's per-request
 * memory cache.
 */
class FilesystemFactory
{
    /**
     * @param array<string,mixed> $config
     */
    public static function createFromConfig(array $config): FilesystemOperator
    {
        return new Filesystem(static::createAdapterFromConfig($config));
    }

    /**
     * The adapter createFromConfig() wraps
     *
     * @param array<string,mixed> $config
     */
    public static function createAdapterFromConfig(array $config): FilesystemAdapter
    {
        $driver = isset($config['driver']) && is_string($config['driver'])
            ? $config['driver']
            : 'local';

        return match ($driver) {
            'local' => static::createLocalAdapter($config),
            'gcs', 'google-cloud-storage' => static::createGoogleCloudStorageAdapter($config),
            default => throw new InvalidArgumentException("unknown storage driver: {$driver}"),
        };
    }

    /**
     * A local-disk filesystem rooted at $root
     */
    public static function createLocal(string $root): FilesystemOperator
    {
        return new Filesystem(static::createLocalAdapter(['root' => $root]));
    }

    /**
     * @param array<string,mixed> $config
     */
    protected static function createLocalAdapter(array $config): FilesystemAdapter
    {
        $root = static::getStringOption($config, 'root');

        if ($root === null) {
            throw new InvalidArgumentException('local storage driver requires a root path');
        }

        // directories 0755 and files 0644, as Flysystem 1's local adapter
        // created them (Flysystem 3 defaults new directories to 0700)
        return new LocalFilesystemAdapter($root, PortableVisibilityConverter::fromArray([], Visibility::PUBLIC));
    }

    /**
     * @param array<string,mixed> $config
     */
    protected static function createGoogleCloudStorageAdapter(array $config): FilesystemAdapter
    {
        $bucket = static::getStringOption($config, 'bucket');

        if ($bucket === null) {
            throw new InvalidArgumentException('gcs storage driver requires a bucket name');
        }

        $clientConfig = [];

        if (($projectId = static::getStringOption($config, 'project_id')) !== null) {
            $clientConfig['projectId'] = $projectId;
        }

        if (($keyFilePath = static::getStringOption($config, 'key_file')) !== null) {
            $clientConfig['keyFilePath'] = $keyFilePath;
        }

        // keep fetched access tokens across requests: the client's default
        // in-memory cache dies with the request, so every request that
        // touched the bucket first fetched a new token
        if (\Cache::isPersistent()) {
            $clientConfig['authCache'] = new CacheItemPool('storage-auth');
        }

        $client = new StorageClient($clientConfig);

        return new GoogleCloudStorageAdapter(
            $client->bucket($bucket),
            static::getStringOption($config, 'prefix')
        );
    }

    /**
     * @param array<string,mixed> $config
     */
    protected static function getStringOption(array $config, string $key): ?string
    {
        if (isset($config[$key]) && is_string($config[$key]) && $config[$key] !== '') {
            return $config[$key];
        }

        return null;
    }
}
