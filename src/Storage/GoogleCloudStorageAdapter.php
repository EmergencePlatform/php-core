<?php

namespace Emergence\Storage;

use Google\Cloud\Core\Exception\NotFoundException;
use League\Flysystem\Config;
use Superbalist\Flysystem\GoogleStorage\GoogleStorageAdapter;

/**
 * GoogleStorageAdapter variant compatible with uniform bucket-level access
 * (UBLA) buckets.
 *
 * The upstream adapter attaches a legacy per-object ACL (predefinedAcl) to
 * every write, which UBLA buckets reject with HTTP 400 ("Cannot insert
 * legacy ACL for an object when uniform bucket-level access is enabled").
 * On UBLA buckets — the modern default — access is governed entirely by
 * IAM, so this subclass omits the ACL unless a write explicitly requests a
 * visibility. Writes without visibility also behave correctly on legacy
 * fine-grained buckets (objects inherit the bucket's default object ACL).
 *
 * Note: setVisibility() and copy() still use per-object ACLs upstream and
 * remain unsupported against UBLA buckets.
 *
 * The adapter also normalizes its optional path prefix (see setPathPrefix())
 * so several deployments can share one bucket under distinct prefixes.
 */
class GoogleCloudStorageAdapter extends GoogleStorageAdapter
{
    /**
     * Set the path prefix, normalized to `{prefix}/` form.
     *
     * Every object path is transparently rooted under the prefix on both
     * reads and writes, letting multiple deployments share one bucket
     * under distinct per-deployment prefixes. The parent implementation
     * already collapses trailing slashes down to exactly one, but keeps
     * leading slashes, which would silently address `/{prefix}/...` object
     * names distinct from `{prefix}/...`; trimming them here makes
     * `my-prefix`, `my-prefix/`, and `/my-prefix` all equivalent. A prefix
     * that normalizes to the empty string (e.g. `/`) clears the prefix,
     * preserving root-relative object paths.
     *
     * @param string $prefix
     */
    public function setPathPrefix($prefix): void
    {
        parent::setPathPrefix(ltrim((string) $prefix, '\\/'));
    }

    /**
     * Download an object's contents in one request, or null when it does
     * not exist.
     *
     * The inherited read() follows the download with a metadata request
     * (to fill in size, timestamp and type), and Filesystem::read() adds an
     * existence check before it; this makes neither. See StorageReader.
     */
    public function readContents(string $path): ?string
    {
        try {
            return $this->getObject($path)->downloadAsString();
        } catch (NotFoundException) {
            return null;
        }
    }

    /**
     * @return array<string,mixed>
     */
    protected function getOptionsFromConfig(Config $config)
    {
        $options = parent::getOptionsFromConfig($config);

        // only carry an ACL when a visibility was explicitly requested
        if (!$config->has('visibility')) {
            unset($options['predefinedAcl']);
        }

        return $options;
    }
}
