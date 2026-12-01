<?php
/**
 * The table cjwnl_edition_layout (the layout of a layout edition) in every schema file and in the 5.1.0 -> 5.2.0
 * upgrade of each engine. On SQLite the upgrade is applied to a throwaway database in the 5.1.0 shape: it gives the
 * table of sql/sqlite/schema.sql, and a second run fails. Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSchemaEditionLayoutTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

class cjwNewsletterSchemaEditionLayoutTest extends TestCase
{
    const TABLE = 'cjwnl_edition_layout';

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
        $extension = $engine === 'mongodb' ? 'json' : 'sql';
        return self::ext() . "/update/database/$engine/5.2/dbupdate-5.1.0-to-5.2.0.$extension";
    }

    private function throwaway()
    {
        $file = tempnam( sys_get_temp_dir(), 'cjwnl-layout-' );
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
            $out[$row['name']] = array( 'type' => $row['type'], 'notnull' => (int)$row['notnull'], 'default' => $row['dflt_value'], 'pk' => (int)$row['pk'] );
        return $out;
    }

    public function testTheDbaDescribesTheTable()
    {
        $schema = null;
        include self::ext() . '/share/db_schema.dba';
        $this->assertArrayHasKey( self::TABLE, $schema );
        $table = $schema[self::TABLE];
        // an id like every table of the package, and one row per edition object
        $this->assertSame( array( 'id', 'contentobject_id', 'layout_id', 'created', 'creator_id' ), array_keys( $table['fields'] ) );
        $this->assertSame( 'auto_increment', $table['fields']['id']['type'] );
        foreach ( array( 'contentobject_id', 'layout_id', 'created', 'creator_id' ) as $name )
        {
            $field = $table['fields'][$name];
            $this->assertSame( 'int', $field['type'], $name );
            $this->assertSame( '1', (string)$field['not_null'], $name );
            $this->assertSame( 0, $field['default'], $name );
        }
        $this->assertSame( array( 'type' => 'primary', 'fields' => array( 'id' ) ), $table['indexes']['PRIMARY'] );
        $this->assertSame( array( 'type' => 'unique', 'fields' => array( 'contentobject_id' ) ), $table['indexes']['cjwnl_edition_layout_object'] );
        $this->assertSame( array( 'type' => 'non-unique', 'fields' => array( 'layout_id' ) ), $table['indexes']['cjwnl_edition_layout_layout'] );
    }

    public function testEverySchemaFileHasTheTable()
    {
        foreach ( array( 'mysql', 'postgresql', 'sqlite', 'oracle', 'sqlserver' ) as $engine )
        {
            $sql = file_get_contents( self::ext() . "/sql/$engine/schema.sql" );
            $this->assertMatchesRegularExpression( '/CREATE TABLE (?:IF NOT EXISTS )?\[?' . self::TABLE . '\]? \(/', $sql, "$engine schema" );
            $this->assertMatchesRegularExpression( '/cjwnl_edition_layout_layout/', $sql, "$engine index" );
            $this->assertMatchesRegularExpression( '/cjwnl_edition_layout_object/', $sql, "$engine unique index" );
        }
        $json = json_decode( file_get_contents( self::ext() . '/sql/mongodb/schema.json' ), true );
        $this->assertContains( self::TABLE, array_column( $json['collections'], 'name' ) );
    }

    public function testEachEngineHasTheUpgrade()
    {
        foreach ( array( 'mysql', 'postgresql', 'sqlite', 'oracle', 'sqlserver' ) as $engine )
        {
            $this->assertFileExists( self::upgrade( $engine ) );
            $sql = preg_replace( '/^--[^\n]*/m', '', file_get_contents( self::upgrade( $engine ) ) );
            $this->assertMatchesRegularExpression( '/CREATE TABLE \[?' . self::TABLE . '\]? \(/', $sql, "$engine: the table" );
            $this->assertStringContainsString( 'cjwnl_edition_layout_layout', $sql, "$engine: the index" );
            $this->assertStringContainsString( 'cjwnl_edition_layout_object', $sql, "$engine: the unique index" );
            $this->assertStringNotContainsString( '`', $sql, "$engine: no backticks" );
            $this->assertStringNotContainsString( 'IF NOT EXISTS', $sql, "$engine: runs once" );
        }
        $this->assertFileExists( self::upgrade( 'mongodb' ) );
        $json = json_decode( file_get_contents( self::upgrade( 'mongodb' ) ), true );
        $this->assertSame( '5.1.0', $json['from'] );
        $this->assertSame( '5.2.0', $json['to'] );
        $this->assertSame( array( self::TABLE ), array_column( $json['collections'], 'name' ) );
    }

    public function testSqliteUpgradeGivesTheSchemaTableAndFailsTheSecondTime()
    {
        if ( !class_exists( 'SQLite3' ) )
            $this->markTestSkipped( 'the sqlite3 extension of PHP is missing' );
        $full = file_get_contents( self::ext() . '/sql/sqlite/schema.sql' );
        // the 5.1.0 shape: the schema without the new table and its index
        $before = preg_replace( '/CREATE TABLE ' . self::TABLE . ' \(.*?\);\n(CREATE [^\n]* ON ' . self::TABLE . ' [^\n]*\n)*/s', '', $full, 1, $count );
        $this->assertSame( 1, $count, 'the table is in sql/sqlite/schema.sql' );

        $expected = $this->throwaway();
        $expected->exec( $full );
        $db = $this->throwaway();
        $db->exec( $before );
        $this->assertSame( array(), self::columns( $db, self::TABLE ) );
        $db->exec( file_get_contents( self::upgrade( 'sqlite' ) ) );
        $this->assertSame( self::columns( $expected, self::TABLE ), self::columns( $db, self::TABLE ) );
        $db->exec( 'INSERT INTO ' . self::TABLE . ' ( contentobject_id, layout_id, created, creator_id ) VALUES ( 7, 3, 1, 14 )' );
        $this->assertSame( 3, $db->querySingle( 'SELECT layout_id FROM ' . self::TABLE . ' WHERE contentobject_id = 7' ) );
        $failed = false;
        try
        {
            $db->exec( 'INSERT INTO ' . self::TABLE . ' ( contentobject_id, layout_id, created, creator_id ) VALUES ( 7, 4, 1, 14 )' );
        }
        catch ( Exception $e )
        {
            $failed = true;
        }
        $this->assertTrue( $failed, 'one layout per edition object' );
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
