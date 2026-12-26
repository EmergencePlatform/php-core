<?php

namespace Emergence\Tests\Compat;

use Cache;
use PHPUnit\Framework\TestCase;

/**
 * The per-request fallback (no APCu, or APCu disabled for the SAPI) must
 * answer like APCu does
 */
class CacheFallbackTest extends TestCase
{
    protected function setUp(): void
    {
        if (Cache::isApcuEnabled()) {
            $this->markTestSkipped('APCu is enabled for this SAPI; these cover the fallback');
        }
    }

    public function testFallbackIsNotPersistent(): void
    {
        $this->assertFalse(Cache::isPersistent());
    }

    public function testStoreFetchDelete(): void
    {
        $this->assertFalse(Cache::fetch('fallback-test/a'));
        $this->assertTrue(Cache::store('fallback-test/a', ['x' => 1]));
        $this->assertSame(['x' => 1], Cache::fetch('fallback-test/a'));
        $this->assertTrue(Cache::exists('fallback-test/a'));
    }

    public function testDeleteReportsWhetherTheKeyExisted(): void
    {
        Cache::store('fallback-test/b', 1);

        $this->assertTrue(Cache::delete('fallback-test/b'));
        $this->assertFalse(Cache::delete('fallback-test/b'), 'a second delete finds nothing, as apcu_delete() reports');
        $this->assertFalse(Cache::delete('fallback-test/never-stored'));
    }

    public function testIncreaseUsesTheStep(): void
    {
        $this->assertSame(1, Cache::increase('fallback-test/counter'));
        $this->assertSame(3, Cache::increase('fallback-test/counter', 2));
        $this->assertSame(2, Cache::decrease('fallback-test/counter'));
    }
}
