<?php

namespace Emergence\Storage;

use Google\Cloud\Storage\StorageObject;
use League\Flysystem\GoogleCloudStorage\PortableVisibilityHandler;
use League\Flysystem\GoogleCloudStorage\VisibilityHandler;

/**
 * Object ACLs only when a write asks for a visibility.
 *
 * Uniform bucket-level access (UBLA) buckets, the modern default, reject
 * any legacy per-object ACL with HTTP 400; access there is governed by IAM.
 * The adapter is given UNSET as its default visibility, so a write without
 * an explicit visibility carries no ACL (fine on UBLA and on fine-grained
 * buckets, where the object inherits the bucket's default ACL). A write
 * that does ask for public/private gets the portable ACL, as before.
 */
class GcsVisibilityHandler implements VisibilityHandler
{
    public const UNSET = 'emergence-unset';

    private readonly PortableVisibilityHandler $portable;

    public function __construct()
    {
        $this->portable = new PortableVisibilityHandler();
    }

    public function setVisibility(StorageObject $object, string $visibility): void
    {
        $this->portable->setVisibility($object, $visibility);
    }

    public function determineVisibility(StorageObject $object): string
    {
        return $this->portable->determineVisibility($object);
    }

    public function visibilityToPredefinedAcl(string $visibility): string
    {
        if ($visibility === self::UNSET) {
            return PortableVisibilityHandler::NO_PREDEFINED_VISIBILITY;
        }

        return $this->portable->visibilityToPredefinedAcl($visibility);
    }
}
