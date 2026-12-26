<?php

class Cache
{
    private static $fallbackCache = [];

    private static ?bool $apcuEnabled = null;

    /**
     * Whether APCu is loaded AND enabled for this SAPI. With the extension
     * loaded but `apc.enable_cli=0` (the default) the CLI gets working
     * apcu_* functions that store nothing, which would silently turn off the
     * per-run fallback cache below; only use APCu when it actually stores.
     */
    public static function isApcuEnabled(): bool
    {
        return self::$apcuEnabled ??= function_exists('apcu_enabled') && apcu_enabled();
    }

    /**
     * Whether stored values outlive the current request (APCu or APC) rather
     * than living in the per-request fallback array
     */
    public static function isPersistent(): bool
    {
        if (static::isApcuEnabled()) {
            return true;
        }
        return function_exists('apc_fetch');
    }

    public static function rawFetch($key)
    {
        if (static::isApcuEnabled()) {
            return apcu_fetch($key);
        }
        if (function_exists('apc_fetch')) {
            return apc_fetch($key);
        }
        if (array_key_exists($key, static::$fallbackCache)) {
            return static::$fallbackCache[$key];
        }
        return false;
    }

    public static function rawStore($key, $value, $ttl = 0)
    {
        if (static::isApcuEnabled()) {
            return apcu_store($key, $value, $ttl);
        }
        if (function_exists('apc_store')) {
            return apc_store($key, $value, $ttl);
        }
        static::$fallbackCache[$key] = $value;
        return true;
    }

    public static function rawDelete($key)
    {
        if (static::isApcuEnabled()) {
            return apcu_delete($key);
        }
        if (function_exists('apc_delete')) {
            return apc_delete($key);
        }
        // report whether the key existed, as apcu_delete() does: callers
        // use a successful delete as "this was the one stored value"
        $existed = array_key_exists($key, self::$fallbackCache);
        unset(self::$fallbackCache[$key]);
        return $existed;
    }

    public static function rawExists($key): bool|array
    {
        if (static::isApcuEnabled()) {
            return apcu_exists($key);
        }
        if (function_exists('apc_exists')) {
            return apc_exists($key);
        }
        return array_key_exists($key, static::$fallbackCache);
    }

    public static function rawIncrease($key, $step = 1)
    {
        if (static::isApcuEnabled()) {
            return apcu_inc($key, $step);
        }
        if (function_exists('apc_inc')) {
            return apc_inc($key, $step);
        }
        if (!array_key_exists($key, static::$fallbackCache)) {
            static::$fallbackCache[$key] = 0;
        }
        return static::$fallbackCache[$key] += $step;
    }

    public static function rawDecrease($key, $step = 1)
    {
        if (static::isApcuEnabled()) {
            return apcu_dec($key, $step);
        }
        if (function_exists('apc_dec')) {
            return apc_dec($key, $step);
        }
        if (!array_key_exists($key, static::$fallbackCache)) {
            static::$fallbackCache[$key] = 0;
        }
        return static::$fallbackCache[$key] -= $step;
    }

    public static function getKeyPrefix(): string
    {
        return Site::getConfig('handle').':';
    }

    public static function localizeKey($key): string
    {
        return static::getKeyPrefix().$key;
    }

    public static function fetch($key)
    {
        return static::rawFetch(static::localizeKey($key));
    }

    public static function store($key, $value, $ttl = 0)
    {
        return static::rawStore(static::localizeKey($key), $value, $ttl);
    }

    public static function delete($key)
    {
        return static::rawDelete(static::localizeKey($key));
    }

    public static function exists($key): bool|array
    {
        return static::rawExists(static::localizeKey($key));
    }

    public static function increase($key, $step = 1)
    {
        return static::rawIncrease(static::localizeKey($key), $step);
    }

    public static function decrease($key, $step = 1)
    {
        return static::rawDecrease(static::localizeKey($key), $step);
    }

    public static function getIterator($pattern): \CacheIterator
    {
        // sanity check pattern
        if (!preg_match('/^(.).+\1[a-zA-Z]*$/', (string) $pattern)) {
            throw new Exception('Cache iterator pattern doesn\'t appear to have matching delimiters');
        }

        // modify pattern to insert key prefix and isolate matches to this site
        $prefixPattern = preg_quote(static::getKeyPrefix());
        if ($pattern[1] == '^') {
            $pattern = substr_replace($pattern, $prefixPattern, 2, 0);
        } else {
            $pattern = substr_replace($pattern, '^'.$prefixPattern.'.*', 1, 0);
        }

        return CacheIterator::createFromPattern($pattern);
    }

    public static function deleteByPattern($pattern): int
    {
        $count = 0;
        foreach (static::getIterator($pattern) as $cacheEntry) {
            static::rawDelete($cacheEntry['key']);
            $count++;
        }

        return $count;
    }

    public static function invalidateScript($path): void
    {
        if (extension_loaded('Zend OPcache')) {
            opcache_invalidate($path);
        } elseif (extension_loaded('apc')) {
            apc_delete_file($path);
        }
    }
}
