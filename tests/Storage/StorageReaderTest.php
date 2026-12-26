<?php

namespace Emergence\Tests\Storage;

use Emergence\Storage\StorageReader;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToReadFile;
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
        $filesystem = new Filesystem(new LocalFilesystemAdapter($this->root));

        $this->assertSame('thumbnail bytes', StorageReader::readIfExists($filesystem, '100x100/present.jpg'));
    }

    public function testMissingLocalObjectIsNull(): void
    {
        $filesystem = new Filesystem(new LocalFilesystemAdapter($this->root));

        $this->assertNull(StorageReader::readIfExists($filesystem, '100x100/missing.jpg'));
    }

    public function testNormalizesThePath(): void
    {
        $filesystem = new Filesystem(new LocalFilesystemAdapter($this->root));

        $this->assertSame('thumbnail bytes', StorageReader::readIfExists($filesystem, '/100x100//present.jpg'));
    }

    public function testMakesOneAdapterCallAndNoExistenceCheck(): void
    {
        $adapter = $this->createMock(FilesystemAdapter::class);
        $adapter->expects($this->never())->method('fileExists');
        $adapter->expects($this->never())->method('fileSize');
        $adapter->expects($this->once())->method('read')->with('a/b.jpg')->willReturn('bytes');

        $this->assertSame('bytes', StorageReader::readIfExists(new Filesystem($adapter), 'a/b.jpg'));
    }

    public function testFailedReadOfMissingObjectIsNull(): void
    {
        $adapter = $this->createMock(FilesystemAdapter::class);
        $adapter->method('read')->willThrowException(UnableToReadFile::fromLocation('a/b.jpg'));
        $adapter->method('fileExists')->willReturn(false);

        $this->assertNull(StorageReader::readIfExists(new Filesystem($adapter), 'a/b.jpg'));
    }

    public function testFailedReadOfExistingObjectRethrows(): void
    {
        $adapter = $this->createMock(FilesystemAdapter::class);
        $adapter->method('read')->willThrowException(UnableToReadFile::fromLocation('a/b.jpg'));
        $adapter->method('fileExists')->willReturn(true);

        $this->expectException(UnableToReadFile::class);

        StorageReader::readIfExists(new Filesystem($adapter), 'a/b.jpg');
    }

    public function testReadStreamOfMissingLocalObjectIsNull(): void
    {
        $filesystem = new Filesystem(new LocalFilesystemAdapter($this->root));

        $this->assertNull(StorageReader::readStreamIfExists($filesystem, '100x100/missing.jpg'));

        $stream = StorageReader::readStreamIfExists($filesystem, '100x100/present.jpg');
        $this->assertIsResource($stream);
        $this->assertSame('thumbnail bytes', stream_get_contents($stream));
    }
}
