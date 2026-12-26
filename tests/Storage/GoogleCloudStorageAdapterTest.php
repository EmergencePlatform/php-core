<?php

namespace Emergence\Tests\Storage;

use Emergence\Storage\GoogleCloudStorageAdapter;
use Emergence\Storage\StorageReader;
use Google\Cloud\Core\Exception\NotFoundException;
use Google\Cloud\Core\Exception\ServiceException;
use Google\Cloud\Storage\Bucket;
use Google\Cloud\Storage\StorageObject;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\Visibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GoogleCloudStorageAdapterTest extends TestCase
{
    /**
     * @return array<string,array{string|null,string|null}>
     */
    public static function prefixNormalizationProvider(): array
    {
        return [
            'bare' => ['my-prefix', 'my-prefix/'],
            'trailing slash' => ['my-prefix/', 'my-prefix/'],
            'leading slash' => ['/my-prefix', 'my-prefix/'],
            'leading and trailing slashes' => ['/my-prefix/', 'my-prefix/'],
            'redundant slashes' => ['//my-prefix//', 'my-prefix/'],
            'nested' => ['tenants/site-a', 'tenants/site-a/'],
            'nested with slashes' => ['/tenants/site-a/', 'tenants/site-a/'],
            'unset' => [null, null],
            'empty string' => ['', null],
            'lone slash' => ['/', null],
        ];
    }

    /**
     * `my-prefix`, `my-prefix/`, and `/my-prefix` must configure the same
     * `my-prefix/` object prefix; empty-equivalent values must leave the
     * adapter unprefixed (root-relative).
     */
    #[DataProvider('prefixNormalizationProvider')]
    public function testConstructorNormalizesPathPrefix(?string $prefix, ?string $expectedPathPrefix): void
    {
        $adapter = new GoogleCloudStorageAdapter($this->createMock(Bucket::class), $prefix);

        $this->assertSame($expectedPathPrefix, $adapter->getPathPrefix());
    }

    public function testPrefixedReadAddressesObjectUnderPrefix(): void
    {
        $object = $this->createMock(StorageObject::class);
        $object->method('exists')->willReturn(true);

        $bucket = $this->createMock(Bucket::class);
        $bucket->expects($this->once())
            ->method('object')
            ->with('my-prefix/original/123.jpg')
            ->willReturn($object);

        $adapter = new GoogleCloudStorageAdapter($bucket, '/my-prefix'); // deliberately denormalized

        $this->assertTrue($adapter->fileExists('original/123.jpg'));
    }

    public function testReadMakesOneDownloadAndNoMetadataRequest(): void
    {
        $object = $this->createMock(StorageObject::class);
        $object->expects($this->never())->method('exists');
        $object->expects($this->never())->method('info');
        $object->expects($this->once())->method('downloadAsString')->willReturn('thumbnail bytes');

        $bucket = $this->createMock(Bucket::class);
        $bucket->expects($this->once())
            ->method('object')
            ->with('my-prefix/100x100/123.jpg')
            ->willReturn($object);

        $filesystem = new Filesystem(new GoogleCloudStorageAdapter($bucket, 'my-prefix'));

        $this->assertSame('thumbnail bytes', StorageReader::readIfExists($filesystem, '100x100/123.jpg'));
    }

    public function testMissingObjectIsNullWithoutASecondCall(): void
    {
        $object = $this->createMock(StorageObject::class);
        $object->expects($this->never())->method('exists');
        $object->method('downloadAsString')->willThrowException(new NotFoundException('not found'));

        $bucket = $this->createMock(Bucket::class);
        $bucket->expects($this->once())->method('object')->willReturn($object);

        $filesystem = new Filesystem(new GoogleCloudStorageAdapter($bucket));

        $this->assertNull(StorageReader::readIfExists($filesystem, '100x100/missing.jpg'));
    }

    public function testOtherReadFailuresAreNotReportedAsMissing(): void
    {
        $object = $this->createMock(StorageObject::class);
        $object->method('downloadAsString')->willThrowException(new ServiceException('forbidden', 403));
        $object->method('exists')->willReturn(true);

        $bucket = $this->createMock(Bucket::class);
        $bucket->method('object')->willReturn($object);

        $this->expectException(UnableToReadFile::class);

        StorageReader::readIfExists(new Filesystem(new GoogleCloudStorageAdapter($bucket)), '100x100/123.jpg');
    }

    public function testPrefixedWriteAddressesObjectUnderPrefixWithoutAcl(): void
    {
        $bucket = $this->createMock(Bucket::class);
        $bucket->expects($this->once())
            ->method('upload')
            ->with(
                'data',
                $this->callback(
                    static fn (array $options): bool => $options['name'] === 'my-prefix/original/123.jpg'
                        && !array_key_exists('predefinedAcl', $options)
                )
            )
            ->willReturn($this->createMock(StorageObject::class));

        $adapter = new GoogleCloudStorageAdapter($bucket, 'my-prefix/'); // deliberately denormalized

        $adapter->write('original/123.jpg', 'data', new Config());
    }

    public function testExplicitVisibilityStillSendsAnAcl(): void
    {
        $bucket = $this->createMock(Bucket::class);
        $bucket->expects($this->once())
            ->method('upload')
            ->with(
                'data',
                $this->callback(
                    static fn (array $options): bool => ($options['predefinedAcl'] ?? null) === 'publicRead'
                )
            )
            ->willReturn($this->createMock(StorageObject::class));

        (new GoogleCloudStorageAdapter($bucket))->write('original/123.jpg', 'data', new Config(['visibility' => Visibility::PUBLIC]));
    }

    /**
     * Back-compat: without a prefix, reads and writes must address exactly
     * the caller-supplied root-relative object names, as before the prefix
     * option existed.
     */
    public function testUnprefixedReadAndWriteStayRootRelative(): void
    {
        $readObject = $this->createMock(StorageObject::class);
        $readObject->method('exists')->willReturn(true);

        $bucket = $this->createMock(Bucket::class);
        $bucket->expects($this->once())
            ->method('object')
            ->with('original/123.jpg')
            ->willReturn($readObject);
        $bucket->expects($this->once())
            ->method('upload')
            ->with(
                'data',
                $this->callback(
                    static fn (array $options): bool => $options['name'] === 'original/123.jpg'
                )
            )
            ->willReturn($this->createMock(StorageObject::class));

        $adapter = new GoogleCloudStorageAdapter($bucket);

        $this->assertNull($adapter->getPathPrefix());
        $this->assertTrue($adapter->fileExists('original/123.jpg'));

        $adapter->write('original/123.jpg', 'data', new Config());
    }
}
