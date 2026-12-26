<?php

namespace Emergence\Tests\Storage;

use Emergence\Storage\StorageReader;
use League\Flysystem\Adapter\Local as LocalAdapter;
use League\Flysystem\AdapterInterface;
use League\Flysystem\Filesystem;
use PHPUnit\Framework\TestCase;

class StorageReaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/emergence-storage-reader-test-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/100x100', 0777, true);
        file_put_contents($this->root.'/100x100/present.jpg', 'thumbnail bytes');
    }

    protected function tearDown(): void
    {
        @unlink($this->root.'/100x100/present.jpg');
        @rmdir($this->root.'/100x100');
        @rmdir($this->root);
    }

    public function testReadsAnExistingLocalObject(): void
    {
        $filesystem = new Filesystem(new LocalAdapter($this->root));

        $this->assertSame('thumbnail bytes', StorageReader::readIfExists($filesystem, '100x100/present.jpg'));
    }

    public function testMissingLocalObjectIsNull(): void
    {
        $filesystem = new Filesystem(new LocalAdapter($this->root));

        $this->assertNull(StorageReader::readIfExists($filesystem, '100x100/missing.jpg'));
    }

    public function testNormalizesThePath(): void
    {
        $filesystem = new Filesystem(new LocalAdapter($this->root));

        $this->assertSame('thumbnail bytes', StorageReader::readIfExists($filesystem, '/100x100//present.jpg'));
    }

    public function testMakesOneAdapterCallAndNoExistenceCheck(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->never())->method('has');
        $adapter->expects($this->never())->method('getSize');
        $adapter->expects($this->never())->method('getMetadata');
        $adapter->expects($this->once())->method('read')->with('a/b.jpg')->willReturn(['contents' => 'bytes']);

        $this->assertSame('bytes', StorageReader::readIfExists(new Filesystem($adapter), 'a/b.jpg'));
    }

    public function testAdapterReadFailureIsNull(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('read')->willReturn(false);

        $this->assertNull(StorageReader::readIfExists(new Filesystem($adapter), 'a/b.jpg'));
    }
}
