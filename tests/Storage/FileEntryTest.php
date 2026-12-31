<?php

namespace Emergence\Tests\Storage;

use Emergence\Storage\FileEntry;
use Emergence\Storage\FilesystemFactory;
use PHPUnit\Framework\TestCase;

/**
 * The site file classes read Flysystem 1-shaped metadata arrays
 */
class FileEntryTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/emergence-file-entry-test-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/php-config/Site.config.d', 0777, true);
        file_put_contents($this->root.'/php-config/Site.config.d/b.php', '<?php // b');
        file_put_contents($this->root.'/php-config/Site.config.d/a.php', '<?php');
        file_put_contents($this->root.'/README', 'x');
    }

    protected function tearDown(): void
    {
        foreach (['php-config/Site.config.d/a.php', 'php-config/Site.config.d/b.php', 'README'] as $file) {
            @unlink($this->root.'/'.$file);
        }
        @rmdir($this->root.'/php-config/Site.config.d');
        @rmdir($this->root.'/php-config');
        @rmdir($this->root);
    }

    public function testStatOfAFile(): void
    {
        $entry = FileEntry::stat(FilesystemFactory::createLocal($this->root), 'php-config/Site.config.d/b.php');

        $this->assertNotNull($entry);
        $this->assertSame('file', $entry['type']);
        $this->assertSame('php-config/Site.config.d/b.php', $entry['path']);
        $this->assertSame('php-config/Site.config.d', $entry['dirname']);
        $this->assertSame('b.php', $entry['basename']);
        $this->assertSame('php', $entry['extension']);
        $this->assertSame('b', $entry['filename']);
        $this->assertSame(10, $entry['size']);
        $this->assertIsInt($entry['timestamp']);
    }

    /**
     * @dataProvider provideImpossiblePaths
     */
    public function testStatOfAPathThatCannotExist(string $path): void
    {
        $this->assertNull(FileEntry::stat(FilesystemFactory::createLocal($this->root), $path));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideImpossiblePaths(): iterable
    {
        yield 'null byte' => ["README\0"];
        yield 'line feed' => ["README\n"];
        yield 'delete' => ["README\x7F"];
        yield 'zero-width space' => ["README\u{200B}"];
        yield 'control character in a directory name' => ["php-config\r/x"];
        yield 'invalid UTF-8' => ["\xFF"];
        yield 'above the root' => ['../README'];
        yield 'above the root, backslashes' => ['php-config/..\\..\\..\\README'];
    }

    public function testStatOfAUnicodeName(): void
    {
        file_put_contents($this->root."/caf\u{e9} \u{65e5}.txt", 'x');

        try {
            $entry = FileEntry::stat(FilesystemFactory::createLocal($this->root), "caf\u{e9} \u{65e5}.txt");
        } finally {
            unlink($this->root."/caf\u{e9} \u{65e5}.txt");
        }

        $this->assertNotNull($entry);
        $this->assertSame('file', $entry['type']);
    }

    public function testStatOfADirectoryAndOfNothing(): void
    {
        $filesystem = FilesystemFactory::createLocal($this->root);

        $entry = FileEntry::stat($filesystem, 'php-config');
        $this->assertNotNull($entry);
        $this->assertSame('dir', $entry['type']);
        $this->assertSame('', $entry['dirname']);
        $this->assertSame('php-config', $entry['basename']);

        $this->assertNull(FileEntry::stat($filesystem, 'missing.php'));
    }

    public function testListingIsSortedByPath(): void
    {
        $listing = FileEntry::listing(FilesystemFactory::createLocal($this->root), 'php-config/Site.config.d');

        $this->assertSame(['php-config/Site.config.d/a.php', 'php-config/Site.config.d/b.php'], array_column($listing, 'path'));
        $this->assertSame([], FileEntry::listing(FilesystemFactory::createLocal($this->root), 'missing'));
    }

    public function testDeepListingIncludesDirectories(): void
    {
        $listing = FileEntry::listing(FilesystemFactory::createLocal($this->root), '', true);
        $types = array_column($listing, 'type', 'path');

        $this->assertSame('dir', $types['php-config']);
        $this->assertSame('file', $types['README']);
        $this->assertArrayNotHasKey('extension', $listing[array_search('README', array_column($listing, 'path'), true)]);
    }

    public function testNewDirectoriesArePublic(): void
    {
        $filesystem = FilesystemFactory::createLocal($this->root);
        $filesystem->write('new-dir/file.txt', 'x');

        $this->assertSame('0755', substr(sprintf('%o', fileperms($this->root.'/new-dir')), -4));

        unlink($this->root.'/new-dir/file.txt');
        rmdir($this->root.'/new-dir');
    }
}
