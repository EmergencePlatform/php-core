<?php

namespace Emergence\Storage;

use Psr\Cache\InvalidArgumentException as PsrInvalidArgumentException;

class CacheItemPoolException extends \InvalidArgumentException implements PsrInvalidArgumentException
{
}
