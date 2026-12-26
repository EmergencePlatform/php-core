<?php

namespace Emergence\Storage;

use Google\Cloud\Storage\Bucket;
use League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter as BaseAdapter;

/**
 * Flysystem 3 Google Cloud Storage adapter with Emergence's defaults:
 *
 * - No object ACL unless a write asks for a visibility, so writes work on
 *   uniform bucket-level access buckets (see GcsVisibilityHandler).
 *   setVisibility() and copy() without an explicit visibility still use
 *   per-object ACLs and remain unsupported against UBLA buckets.
 * - The optional path prefix is normalized to `{prefix}/` form: leading
 *   and trailing slashes are trimmed, so `my-prefix`, `my-prefix/` and
 *   `/my-prefix` address the same objects; a prefix that normalizes to ''
 *   (null, '', '/') addresses the bucket root. Several deployments can share
 *   one bucket under distinct prefixes.
 *
 * read() is a single download (no existence check, no metadata request).
 */
class GoogleCloudStorageAdapter extends BaseAdapter
{
    private readonly ?string $pathPrefix;

    public function __construct(Bucket $bucket, ?string $prefix = null)
    {
        $normalized = trim((string) $prefix, '\\/');
        $this->pathPrefix = $normalized === '' ? null : $normalized.'/';

        parent::__construct(
            $bucket,
            $this->pathPrefix ?? '',
            new GcsVisibilityHandler(),
            GcsVisibilityHandler::UNSET
        );
    }

    /**
     * The normalized prefix (`{prefix}/`), or null for the bucket root
     */
    public function getPathPrefix(): ?string
    {
        return $this->pathPrefix;
    }
}
