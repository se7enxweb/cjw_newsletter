<?php
/**
 * The column cjwnl_ab_variant.origin (person | ai) in every schema file and in the 5.0.0 -> 5.1.0 upgrade of each
 * engine. On SQLite the upgrade is applied to a throwaway database in the 5.0.0 shape: it adds the column with its
 * default to the existing rows, gives the shape of sql/sqlite/schema.sql, and a second run fails. Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSchemaVariantOriginTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

class cjwNewsletterSchemaVariantOriginTest extends TestCase
{
    private $files = array();

    protected function tearDown(): void
    {
        foreach ( $this->files as $file )
            if ( is_file( $file ) )
                unlink( $file );
        $this->files = array();
    }

    private static function ext()
    {
        return dirname( __DIR__ );
    }

    private static function upgrade( $engine )
    {
        return self::ext() . "/update/database/$engine/5.1/dbupdate-5.0.0-to-5.1.0.sql";
    }

    private function throwaway()
    {
        $file = tempnam( sys_get_temp_dir(), 'cjwnl-origin-' );
        $this->files[] = $file;
        $db = new SQLite3( $file );
        $db->enableExceptions( true );
        return $db;
    }

    private static function columns( SQLite3 $db, $table )
    {
        $out = array();
        $res = $db->query( "PRAGMA table_info($table)" );
        while ( $row = $res->fetchArray( SQLITE3_ASSOC ) )
            $out[$row['name']] = array( 'notnull' => (int)$row['notnull'], 'default' => $row['dflt_value'] );
        return $out;
    }

    public function testTheDbaDescribesTheColumn()
    {
        $schema = null;
        include self::ext() . '/share/db_schema.dba';
        $this->assertArrayHasKey( 'origin', $schema['cjwnl_ab_variant']['fields'] );
        $field = $schema['cjwnl_ab_variant']['fields']['origin'];
        $this->assertSame( 'varchar', $field['type'] );
        $this->assertSame( 10, (int)$field['length'] );
        $this->assertSame( '1', (string)$field['not_null'] );
        $this->assertSame( 'person', $field['default'] );
    }

    public function testEverySchemaFileHasTheColumnInTheVariantTable()
    {
        foreach ( array( 'mysql', 'postgresql', 'sqlite' ) as $engine )
        {
            $sql = file_get_contents( self::ext() . "/sql/$engine/schema.sql" );
            $this->assertMatchesRegularExpression( '/CREATE TABLE (?:IF NOT EXISTS )?cjwnl_ab_variant \((?:(?!\);).)*\n\s*origin [^\n]*\'person\'/s', $sql, "$engine schema" );
        }
    }

    public function testEachEngineHasTheUpgradeWithOneStatementThatRunsOnce()
    {
        foreach ( array( 'mysql', 'postgresql', 'sqlite' ) as $engine )
        {
            $this->assertFileExists( self::upgrade( $engine ) );
            $sql = preg_replace( '/--[^\n]*/', '', file_get_contents( self::upgrade( $engine ) ) );
            $this->assertSame( 1, preg_match_all( '/ALTER TABLE cjwnl_ab_variant ADD COLUMN origin /', $sql ), "$engine: one ADD COLUMN" );
            $this->assertSame( 1, substr_count( $sql, ';' ), "$engine: one statement" );
            $this->assertStringNotContainsString( 'IF NOT EXISTS', $sql, "$engine: runs once" );
            $this->assertStringNotContainsString( '`', $sql, "$engine: no backticks" );
        }
    }

    public function testSqliteUpgradeKeepsTheRowsGivesTheSchemaAndFailsTheSecondTime()
    {
        if ( !class_exists( 'SQLite3' ) )
            $this->markTestSkipped( 'the sqlite3 extension of PHP is missing' );
        $full = file_get_contents( self::ext() . '/sql/sqlite/schema.sql' );
        // the 5.0.0 shape: the schema without the new column
        $before = preg_replace( '/,\n\s*origin [^\n]*(?=\n\);)/', '', $full, 1, $count );
        $this->assertSame( 1, $count, 'the column is the last of cjwnl_ab_variant in sql/sqlite/schema.sql' );

        $expected = $this->throwaway();
        $expected->exec( $full );
        $db = $this->throwaway();
        $db->exec( $before );
        $this->assertArrayNotHasKey( 'origin', self::columns( $db, 'cjwnl_ab_variant' ) );
        $db->exec( "INSERT INTO cjwnl_ab_variant ( ab_test_id, variant_key, subject ) VALUES ( 7, 'B', 'Spring news' )" );
        $db->exec( file_get_contents( self::upgrade( 'sqlite' ) ) );
        $this->assertSame( self::columns( $expected, 'cjwnl_ab_variant' ), self::columns( $db, 'cjwnl_ab_variant' ) );
        $this->assertSame( 'person', $db->querySingle( "SELECT origin FROM cjwnl_ab_variant WHERE variant_key = 'B'" ) );
        $failed = false;
        try
        {
            $db->exec( file_get_contents( self::upgrade( 'sqlite' ) ) );
        }
        catch ( Exception $e )
        {
            $failed = true;
        }
        $this->assertTrue( $failed, 'a second run of the upgrade fails' );
        $db->close();
        $expected->close();
    }
}
