<?php

namespace Emergence\Tests\Compat;

use DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DBWriteTableTest extends TestCase
{
    /**
     * @return array<string,array{string,string|null}>
     */
    public static function queryProvider(): array
    {
        return [
            'select' => ['SELECT * FROM `people` WHERE ID = 1', null],
            'select with leading space' => ["\n  SELECT 1", null],
            'parenthesized select' => ['(SELECT 1) UNION (SELECT 2)', null],
            'show' => ['SHOW TABLES', null],
            'set time zone' => ['SET time_zone = "-05:00"', null],
            'commit' => ['COMMIT', null],
            'rollback is a write to everything' => ['ROLLBACK', '*'],
            'insert set' => ['INSERT INTO `content` SET `Title` = "x"', 'content'],
            'insert ignore values' => ['INSERT IGNORE INTO tag_items (TagID) VALUES (1)', 'tag_items'],
            'replace' => ['REPLACE INTO `sessions` SET Handle = "x"', 'sessions'],
            'update' => ['UPDATE `people` SET last_login = CURRENT_TIMESTAMP WHERE `ID` = 1', 'people'],
            'update with alias' => ['UPDATE terms Term SET `Left` = 1', 'terms'],
            'multi-table update' => ['UPDATE people JOIN groups ON 1 SET people.x = 1', '*'],
            'delete' => ['DELETE FROM `tag_items` WHERE TagID = 4', 'tag_items'],
            'delete without where' => ['DELETE FROM `tag_items`', 'tag_items'],
            'multi-table delete' => ['DELETE a FROM a JOIN b ON 1', '*'],
            'truncate' => ['TRUNCATE TABLE `comments`', 'comments'],
            'create table' => ['CREATE TABLE IF NOT EXISTS `comments` (ID int)', 'comments'],
            'with select' => ['WITH x AS (SELECT 1) SELECT * FROM x', null],
            'with delete' => ['WITH x AS (SELECT 1) DELETE FROM y', '*'],
            'unknown statement' => ['CALL something()', '*'],
        ];
    }

    #[DataProvider('queryProvider')]
    public function testParsesTheWrittenTable(string $query, ?string $expected): void
    {
        $this->assertSame($expected, DB::getWriteTable($query));
    }
}
