<?php
/**
 * The schema files of every engine and the layout of the update files. No kernel, no database server:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterDbSchemaTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/cjwnewsletterdbschema.php';

class cjwNewsletterDbSchemaTest extends TestCase
{
    private static function base()
    {
        return dirname( __DIR__ );
    }

    private static function schema()
    {
        return CjwNewsletterDbSchema::readDba( self::base() . '/share/db_schema.dba' );
    }

    public function testDbaHasTheNewsletterTables()
    {
        $schema = self::schema();
        $this->assertGreaterThan( 30, count( $schema ) );
        $this->assertArrayNotHasKey( '_info', $schema );
        foreach ( array_keys( $schema ) as $table )
        {
            $this->assertStringStartsWith( 'cjwnl_', $table );
        }
    }

    public function testEveryEngineHasASchemaFile()
    {
        foreach ( CjwNewsletterDbSchema::ENGINES as $engine )
        {
            $file = self::base() . '/' . CjwNewsletterDbSchema::schemaFile( $engine );
            $this->assertFileExists( $file, $engine );
        }
    }

    /**
     * The generated files carry every table and every column of share/db_schema.dba (the generator writes them from
     * it; bin/php/dbschema.php --check-files proves they are current against the kernel's handlers).
     */
    public function testGeneratedSqlFilesCarryEveryTableAndColumn()
    {
        $schema = self::schema();
        foreach ( array( 'oracle', 'sqlserver' ) as $engine )
        {
            $text = file_get_contents( self::base() . '/' . CjwNewsletterDbSchema::schemaFile( $engine ) );
            $this->assertStringContainsString( CjwNewsletterDbSchema::GENERATED_MARK, $text, $engine );
            foreach ( $schema as $table => $def )
            {
                $this->assertMatchesRegularExpression( '/^CREATE TABLE ' . $table . ' \(\n(.*\n)*?\);$/m', $text, "$engine: $table" );
                preg_match( '/^CREATE TABLE ' . $table . ' \(\n((?:.*\n)*?)\);$/m', $text, $m );
                foreach ( array_keys( $def['fields'] ) as $field )
                {
                    $this->assertMatchesRegularExpression( '/^\s+"?' . preg_quote( $engine === 'oracle' ? strtoupper( $field ) : $field, '/' ) . '"?\s/mi', $m[1], "$engine: $table.$field" );
                }
            }
        }
    }

    public function testMongoDbSchemaJsonCarriesEveryCollectionAndIndex()
    {
        $schema = self::schema();
        $json = json_decode( file_get_contents( self::base() . '/sql/mongodb/schema.json' ), true );
        $this->assertIsArray( $json );
        $this->assertSame( CjwNewsletterDbSchema::mongoCollections( $schema ), $json['collections'] );
        $names = array_column( $json['collections'], 'name' );
        sort( $names );
        $tables = array_keys( $schema );
        sort( $tables );
        $this->assertSame( $tables, $names );
    }

    public function testMongoCollectionsMapPrimaryAndUniqueToUniqueIndexes()
    {
        $collections = CjwNewsletterDbSchema::mongoCollections( array(
            't' => array( 'fields' => array(), 'indexes' => array(
                'PRIMARY' => array( 'type' => 'primary', 'fields' => array( 'id' ) ),
                't_u' => array( 'type' => 'unique', 'fields' => array( 'a', array( 'name' => 'b', 'mysql:length' => 10 ) ) ),
                't_i' => array( 'type' => 'non-unique', 'fields' => array( 'c' ) ) ) ) ) );
        $this->assertSame( array( array( 'name' => 't', 'indexes' => array(
            array( 'keys' => array( 'id' => 1 ), 'options' => array( 'name' => 'PRIMARY', 'unique' => true ) ),
            array( 'keys' => array( 'a' => 1, 'b' => 1 ), 'options' => array( 'name' => 't_u', 'unique' => true ) ),
            array( 'keys' => array( 'c' => 1 ), 'options' => array( 'name' => 't_i' ) ) ) ) ), $collections );
    }

    /**
     * update/database/<engine>/<x.y>/dbupdate-<from>-to-<to>.<sql|json>: the engines the package knows, the line
     * directory of the target version, .json for MongoDB and .sql for every other engine.
     */
    public function testUpdateFilesFollowTheLayout()
    {
        $root = self::base() . '/update/database';
        foreach ( glob( "$root/*", GLOB_ONLYDIR ) as $dir )
        {
            $engine = basename( $dir );
            $this->assertContains( $engine, CjwNewsletterDbSchema::ENGINES, "unknown engine directory $engine" );
        }
        $count = 0;
        foreach ( CjwNewsletterDbSchema::ENGINES as $engine )
        {
            foreach ( CjwNewsletterDbSchema::allUpdateFiles( $engine, self::base() ) as $file )
            {
                $count++;
                $this->assertSame( CjwNewsletterDbSchema::updateExtension( $engine ), pathinfo( $file['path'], PATHINFO_EXTENSION ), $file['path'] );
                $this->assertTrue( version_compare( $file['from'], $file['to'], '<' ), $file['path'] );
                $line = implode( '.', array_slice( explode( '.', $file['to'] ), 0, 2 ) );
                $this->assertSame( $line, basename( dirname( $file['path'] ) ), $file['path'] . ': the directory is the line of the target version' );
            }
        }
        $this->assertGreaterThan( 0, $count );
    }

    /**
     * A later change adds its schema step for every engine at once: each update file whose target is newer than an
     * engine's baseline has a counterpart with the same target for that engine.
     */
    public function testEveryEngineHasEveryUpdateAfterItsBaseline()
    {
        $targets = array();
        foreach ( CjwNewsletterDbSchema::ENGINES as $engine )
        {
            foreach ( CjwNewsletterDbSchema::allUpdateFiles( $engine, self::base() ) as $file )
                $targets[$file['to']][$engine] = $file['path'];
        }
        foreach ( $targets as $to => $engines )
        {
            foreach ( CjwNewsletterDbSchema::ENGINES as $engine )
            {
                if ( version_compare( $to, CjwNewsletterDbSchema::baseline( $engine ), '>' ) )
                    $this->assertArrayHasKey( $engine, $engines, "the update to $to has no file for $engine" );
            }
        }
    }

    public function testBaselinesAreReleasedVersions()
    {
        foreach ( CjwNewsletterDbSchema::ENGINES as $engine )
            $this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', CjwNewsletterDbSchema::baseline( $engine ), $engine );
        $this->assertSame( '4.3.3', CjwNewsletterDbSchema::baseline( 'oracle' ) );
        $this->assertSame( '4.3.3', CjwNewsletterDbSchema::baseline( 'sqlserver' ) );
        $this->assertSame( '4.3.3', CjwNewsletterDbSchema::baseline( 'mongodb' ) );
    }

    public function testChainTakesEveryFileWithANewerTarget()
    {
        $dir = sys_get_temp_dir() . '/cjwnl-chain-' . getmypid();
        foreach ( array( '4.1/dbupdate-4.1.19-to-4.1.20.sql', '4.2/dbupdate-4.1.20-to-4.2.0.sql', '4.3/dbupdate-4.2.20-to-4.3.0.sql',
                         '5.0/dbupdate-4.3.4-to-5.0.0.sql', '5.1/dbupdate-5.0.0-5.1.0.sql', '1.0/unstable/dbupdate-1.0.0beta-to-1.0.0.sql' ) as $file )
        {
            @mkdir( dirname( "$dir/update/database/mysql/$file" ), 0777, true );
            file_put_contents( "$dir/update/database/mysql/$file", "SELECT 1;\n" );
        }
        $names = function ( $files ) { return array_map( function ( $f ) { return basename( $f['path'] ); }, $files ); };
        $this->assertSame( array( 'dbupdate-4.1.20-to-4.2.0.sql', 'dbupdate-4.2.20-to-4.3.0.sql', 'dbupdate-4.3.4-to-5.0.0.sql', 'dbupdate-5.0.0-5.1.0.sql' ),
                           $names( CjwNewsletterDbSchema::updateFiles( 'mysql', '4.1.20', null, $dir ) ) );
        // a site between two schema releases runs the file that leads past it
        $this->assertSame( array( 'dbupdate-4.2.20-to-4.3.0.sql', 'dbupdate-4.3.4-to-5.0.0.sql', 'dbupdate-5.0.0-5.1.0.sql' ),
                           $names( CjwNewsletterDbSchema::updateFiles( 'mysql', '4.2.23', null, $dir ) ) );
        $this->assertSame( array( 'dbupdate-4.3.4-to-5.0.0.sql' ), $names( CjwNewsletterDbSchema::updateFiles( 'mysql', '4.3.3', '5.0.0', $dir ) ) );
        $this->assertSame( array(), CjwNewsletterDbSchema::updateFiles( 'mysql', '5.1.0', null, $dir ) );
        $this->assertSame( array(), CjwNewsletterDbSchema::updateFiles( 'oracle', '4.3.3', null, $dir ) );
    }

    public function testSplitsPlainStatementsOutsideQuotesAndComments()
    {
        $sql = "-- head\nALTER TABLE t ADD COLUMN a varchar(10) NOT NULL DEFAULT 'x;y';\n/* c; */\nCREATE INDEX i ON t ( a );\n";
        $this->assertSame( array( "ALTER TABLE t ADD COLUMN a varchar(10) NOT NULL DEFAULT 'x;y'", 'CREATE INDEX i ON t ( a )' ),
                           CjwNewsletterDbSchema::splitStatements( $sql, 'mysql' ) );
    }

    public function testSplitsOraclePlSqlBlocksAtTheSlash()
    {
        $sql = "BEGIN\n  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_t';\nEXCEPTION WHEN OTHERS THEN\n  IF SQLCODE != -955 THEN RAISE; END IF;\nEND;\n/\n\n"
             . "CREATE TABLE t (\n  id INTEGER NOT NULL,\n  PRIMARY KEY ( id )\n);\n\n"
             . "CREATE OR REPLACE TRIGGER t_id_tr\nBEFORE INSERT ON t FOR EACH ROW WHEN (new.id IS NULL)\nBEGIN\n  SELECT se_t.nextval INTO :new.id FROM dual;\nEND;\n/\n"
             . "ALTER TABLE t ADD a VARCHAR2(10) DEFAULT 'a;b';\n";
        $statements = CjwNewsletterDbSchema::splitStatements( $sql, 'oracle' );
        $this->assertCount( 4, $statements );
        $this->assertStringStartsWith( 'BEGIN', $statements[0] );
        $this->assertStringEndsWith( 'END;', $statements[0] );
        $this->assertSame( "CREATE TABLE t (\n  id INTEGER NOT NULL,\n  PRIMARY KEY ( id )\n)", $statements[1] );
        $this->assertStringStartsWith( 'CREATE OR REPLACE TRIGGER', $statements[2] );
        $this->assertStringEndsWith( 'END;', $statements[2] );
        $this->assertSame( "ALTER TABLE t ADD a VARCHAR2(10) DEFAULT 'a;b'", $statements[3] );
    }

    public function testAnOraclePlSqlBlockAfterHeaderCommentsIsOneStatement()
    {
        // an update file starts with comment lines; the block after them must not be cut at its inner ";"
        $sql = "-- cjw_newsletter 5.1.0 -> 5.2.0, Oracle\n--\n-- Run it once.\n\n"
             . "BEGIN\n  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_t';\nEXCEPTION WHEN OTHERS THEN\n  IF SQLCODE != -955 THEN RAISE; END IF;\nEND;\n/\n\n"
             . "CREATE TABLE t ( id INTEGER NOT NULL );\n";
        $statements = CjwNewsletterDbSchema::splitStatements( $sql, 'oracle' );
        $this->assertCount( 2, $statements );
        $this->assertStringStartsWith( 'BEGIN', $statements[0] );
        $this->assertStringEndsWith( 'END;', $statements[0] );
        $this->assertSame( 'CREATE TABLE t ( id INTEGER NOT NULL )', $statements[1] );
    }

    public function testSplitsSqlServerBatchesAtGo()
    {
        $sql = "CREATE TABLE t (\n  id INT IDENTITY(1,1) NOT NULL\n)\nGO\nALTER TABLE t ADD a NVARCHAR(10) CONSTRAINT [DF_t_a] DEFAULT N'' NOT NULL;\ngo\n";
        $this->assertSame( array( "CREATE TABLE t (\n  id INT IDENTITY(1,1) NOT NULL\n)", "ALTER TABLE t ADD a NVARCHAR(10) CONSTRAINT [DF_t_a] DEFAULT N'' NOT NULL" ),
                           CjwNewsletterDbSchema::splitStatements( $sql, 'sqlserver' ) );
    }

    public function testEngineNames()
    {
        $this->assertSame( 'mysql', CjwNewsletterDbSchema::engineName( 'mysqli' ) );
        $this->assertSame( 'mysql', CjwNewsletterDbSchema::engineName( 'mysql' ) );
        $this->assertSame( 'postgresql', CjwNewsletterDbSchema::engineName( 'postgresql' ) );
        $this->assertSame( 'sqlite', CjwNewsletterDbSchema::engineName( 'sqlite3' ) );
        $this->assertSame( 'oracle', CjwNewsletterDbSchema::engineName( 'oracle' ) );
        $this->assertSame( 'sqlserver', CjwNewsletterDbSchema::engineName( 'SQLServer' ) );
        $this->assertSame( 'mongodb', CjwNewsletterDbSchema::engineName( 'mongo' ) );
        $this->assertSame( 'mongodb', CjwNewsletterDbSchema::engineName( 'mongodb' ) );
    }

    /**
     * Readings of the same tables that differ only in what an engine keeps: no default and NULL are the same
     * everywhere; MySQL 8 reads tinyint back without its display width; PostgreSQL, SQL Server and Oracle have one
     * integer and one text family (tinyint is created as smallint or int, text as a large text type).
     */
    public function testCanonicalFormsOfTheEnginesReadings()
    {
        $dba = array( 't' => array( 'fields' => array(
            'a' => array( 'length' => 4, 'type' => 'tinyint', 'not_null' => '1', 'default' => '0' ),
            'b' => array( 'type' => 'text', 'default' => null ),
            'c' => array( 'length' => 255, 'type' => 'varchar', 'not_null' => '1', 'default' => '' ) ), 'indexes' => array() ) );
        $mysql = array( 't' => array( 'fields' => array(
            'a' => array( 'type' => 'tinyint', 'not_null' => '1', 'default' => '0' ),
            'b' => array( 'type' => 'text', 'default' => false ),
            'c' => array( 'length' => 255, 'type' => 'varchar', 'not_null' => '1', 'default' => '' ) ), 'indexes' => array() ) );
        $this->assertEquals( CjwNewsletterDbSchema::canonical( 'mysql', $dba ), CjwNewsletterDbSchema::canonical( 'mysql', $mysql ) );
        $wide = array( 't' => array( 'fields' => array(
            'a' => array( 'type' => 'int', 'length' => 6, 'not_null' => '1', 'default' => 0 ),
            'b' => array( 'type' => 'longtext', 'default' => null ),
            'c' => array( 'length' => 255, 'type' => 'varchar', 'not_null' => '1', 'default' => '' ) ), 'indexes' => array() ) );
        foreach ( array( 'postgresql', 'sqlserver', 'oracle' ) as $engine )
            $this->assertEquals( CjwNewsletterDbSchema::canonical( $engine, $dba ), CjwNewsletterDbSchema::canonical( $engine, $wide ), $engine );
        // a different length of a text column still differs
        $other = $mysql;
        $other['t']['fields']['c']['length'] = 100;
        $this->assertNotEquals( CjwNewsletterDbSchema::canonical( 'mysql', $dba ), CjwNewsletterDbSchema::canonical( 'mysql', $other ) );
    }

    public function testMongoUpdateFilesAreValid()
    {
        foreach ( CjwNewsletterDbSchema::allUpdateFiles( 'mongodb', self::base() ) as $file )
        {
            $json = json_decode( file_get_contents( $file['path'] ), true );
            $this->assertIsArray( $json, $file['path'] );
            $this->assertSame( array(), CjwNewsletterDbSchema::mongoUpdateErrors( $json ), $file['path'] );
        }
        $this->assertSame( array(), CjwNewsletterDbSchema::mongoUpdateErrors( array(
            'collections' => array( array( 'name' => 'cjwnl_x', 'indexes' => array( array( 'keys' => array( 'a' => 1 ), 'options' => array( 'name' => 'cjwnl_x_a' ) ) ) ) ),
            'fields' => array( array( 'collection' => 'cjwnl_x', 'field' => 'b', 'default' => 0 ) ) ) ) );
        $this->assertNotEmpty( CjwNewsletterDbSchema::mongoUpdateErrors( array( 'fields' => array( array( 'collection' => 'cjwnl_x' ) ) ) ) );
        $this->assertNotEmpty( CjwNewsletterDbSchema::mongoUpdateErrors( array( 'unknown' => array() ) ) );
    }
}
