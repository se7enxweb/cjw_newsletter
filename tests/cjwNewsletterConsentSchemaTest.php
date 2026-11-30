<?php
/**
 * The two consent columns of cjwnl_subscription in every schema file, in the 5.0 update of every engine, in
 * share/db_schema.dba and in the persistent definition; the SQLite update applied to the table without them gives the
 * table of the schema file and fails on a second run. Without the kernel (a throwaway SQLite database in memory):
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterConsentSchemaTest.php
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

class cjwNewsletterConsentSchemaTest extends TestCase
{
    const COLUMNS = array( 'consent_version' => 64, 'consent_channel' => 16 );

    protected static function ext()
    {
        return dirname( __DIR__ );
    }

    protected static function update( $engine )
    {
        return self::ext() . "/update/database/$engine/5.0/dbupdate-4.3.4-to-5.0.0.sql";
    }

    /** @return string the CREATE TABLE cjwnl_subscription statement of a schema file */
    protected static function table( $engine )
    {
        $sql = file_get_contents( self::ext() . "/sql/$engine/schema.sql" );
        preg_match( '/CREATE TABLE cjwnl_subscription \((.*?)\n\)[^;]*;/s', $sql, $m );
        return isset( $m[0] ) ? $m[0] : '';
    }

    public function testEverySchemaFileHasTheColumns()
    {
        foreach ( array( 'mysql' => 'varchar(%d) NOT NULL DEFAULT \'\'', 'sqlite' => 'varchar(%d) NOT NULL DEFAULT \'\'',
                         'postgresql' => 'character varying(%d) DEFAULT \'\'::character varying NOT NULL' ) as $engine => $type )
        {
            $table = self::table( $engine );
            $this->assertNotSame( '', $table, "$engine: the table" );
            foreach ( self::COLUMNS as $column => $length )
                $this->assertStringContainsString( $column . ' ' . sprintf( $type, $length ), $table, "$engine: $column" );
        }
    }

    public function testEveryUpdateAddsTheColumnsOnce()
    {
        foreach ( array( 'mysql', 'postgresql', 'sqlite' ) as $engine )
        {
            $this->assertFileExists( self::update( $engine ) );
            $sql = file_get_contents( self::update( $engine ) );
            foreach ( array_keys( self::COLUMNS ) as $column )
                $this->assertMatchesRegularExpression( "/ALTER TABLE cjwnl_subscription ADD COLUMN $column /", $sql, "$engine: $column" );
            $this->assertStringNotContainsString( 'IF NOT EXISTS', preg_replace( '/--[^\n]*/', '', $sql ), "$engine: runs once" );
            $this->assertStringNotContainsString( '`', $sql, "$engine: no backticks" );
        }
    }

    public function testTheDbaHasTheColumns()
    {
        $schema = null;
        include self::ext() . '/share/db_schema.dba';
        $this->assertIsArray( $schema );
        foreach ( self::COLUMNS as $column => $length )
            $this->assertSame( array( 'length' => $length, 'type' => 'varchar', 'not_null' => '1', 'default' => '' ),
                               $schema['cjwnl_subscription']['fields'][$column], $column );
    }

    public function testThePersistentDefinitionHasTheColumns()
    {
        $source = file_get_contents( self::ext() . '/classes/cjwnewslettersubscription.php' );
        foreach ( array_keys( self::COLUMNS ) as $column )
            $this->assertMatchesRegularExpression( "/'$column' => array\\( 'name' => '[A-Za-z]+',\\s*'datatype' => 'string',\\s*'default' => '',/", $source, $column );
    }

    public function testSqliteUpdateGivesTheTableOfTheSchemaFileAndFailsOnASecondRun()
    {
        if ( !class_exists( 'SQLite3' ) )
            $this->markTestSkipped( 'the sqlite3 extension of PHP is missing' );
        $new = self::table( 'sqlite' );
        $old = preg_replace( "/,\n  consent_version [^\n]*\n  consent_channel [^\n]*/", '', $new );
        $this->assertNotSame( $new, $old, 'the table without the columns' );
        $db = new SQLite3( ':memory:' );
        $db->enableExceptions( true );
        $db->exec( $old );
        $db->exec( "INSERT INTO cjwnl_subscription ( list_contentobject_id, newsletter_user_id, hash ) VALUES ( 5, 6, 'h' )" );
        $db->exec( file_get_contents( self::update( 'sqlite' ) ) );
        $columns = array();
        $result = $db->query( 'PRAGMA table_info( cjwnl_subscription )' );
        while ( $row = $result->fetchArray( SQLITE3_ASSOC ) )
            $columns[] = $row['name'];
        $fresh = new SQLite3( ':memory:' );
        $fresh->exec( $new );
        $expected = array();
        $result = $fresh->query( 'PRAGMA table_info( cjwnl_subscription )' );
        while ( $row = $result->fetchArray( SQLITE3_ASSOC ) )
            $expected[] = $row['name'];
        $this->assertSame( $expected, $columns );
        $this->assertSame( array( 'consent_version' => '', 'consent_channel' => '' ),
                           $db->querySingle( 'SELECT consent_version, consent_channel FROM cjwnl_subscription', true ), 'the row keeps empty values' );
        $failed = false;
        try
        {
            $db->exec( file_get_contents( self::update( 'sqlite' ) ) );
        }
        catch ( Exception $e )
        {
            $failed = true;
        }
        $this->assertTrue( $failed, 'a second run fails' );
    }
}
