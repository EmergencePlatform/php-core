<?php

namespace Emergence\Tests\Storage;

use Emergence\Storage\CacheItemPool;
use PHPUnit\Framework\TestCase;
use Psr\Cache\InvalidArgumentException;

class CacheItemPoolTest extends TestCase
{
    public function testMissIsNotAHit(): void
    {
        $pool = new CacheItemPool('pool-test-miss');
        $item = $pool->getItem('token');

        $this->assertFalse($item->isHit());
        $this->assertNull($item->get());
        $this->assertSame('token', $item->getKey());
    }

    public function testSavedItemIsReadBackByANewPool(): void
    {
        $pool = new CacheItemPool('pool-test-save');
        $pool->save($pool->getItem('token')->set(['access_token' => 'x', 'expires_at' => 123])->expiresAfter(300));

        $item = (new CacheItemPool('pool-test-save'))->getItem('token');

        $this->assertTrue($item->isHit());
        $this->assertSame(['access_token' => 'x', 'expires_at' => 123], $item->get());
    }

    public function testFalseyValuesAreHits(): void
    {
        $pool = new CacheItemPool('pool-test-falsey');
        $pool->save($pool->getItem('zero')->set(0));
        $pool->save($pool->getItem('false')->set(false));

        $this->assertTrue($pool->getItem('zero')->isHit());
        $this->assertSame(0, $pool->getItem('zero')->get());
        $this->assertTrue($pool->getItem('false')->isHit());
        $this->assertFalse($pool->getItem('false')->get());
    }

    public function testExpiredItemIsNotStored(): void
    {
        $pool = new CacheItemPool('pool-test-expired');
        $pool->save($pool->getItem('token')->set('x')->expiresAfter(-1));

        $this->assertFalse($pool->hasItem('token'));
    }

    public function testDeleteAndClear(): void
    {
        $pool = new CacheItemPool('pool-test-clear');
        $pool->save($pool->getItem('a')->set(1));
        $pool->save($pool->getItem('b')->set(2));

        $pool->deleteItem('a');
        $this->assertFalse($pool->hasItem('a'));
        $this->assertTrue($pool->hasItem('b'));

        $pool->clear();
        $this->assertFalse($pool->hasItem('b'));
    }

    public function testDeferredItemsWaitForCommit(): void
    {
        $pool = new CacheItemPool('pool-test-deferred');
        $pool->saveDeferred($pool->getItem('a')->set(1));
        $this->assertFalse($pool->hasItem('a'));

        $pool->commit();
        $this->assertTrue($pool->hasItem('a'));
    }

    public function testRejectsReservedCharacters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new CacheItemPool())->getItem('a/b');
    }
}
