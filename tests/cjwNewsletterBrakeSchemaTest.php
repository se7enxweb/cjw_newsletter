<?php
/**
 * The brake schema: the bounce kind column and the brake event table are in the .dba, the three schema files and the
 * unreleased upgrade file of each engine. No kernel, no database server:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterBrakeSchemaTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/segments/cjwnewslettersegmentdb.php';
require_once __DIR__ . '/fixtures/segments/cjwnewslettersegmentsqlitedb.php';

class cjwNewsletterBrakeSchemaTest extends TestCase
{
    private static $columns = array( 'id', 'edition_send_id', 'kind', 'rate_text', 'threshold_text', 'sent_count',
        'event_count', 'window_start', 'tripped', 'alerted', 'resumed', 'resumed_by', 'note' );

    private static function ext()
    {
        return dirname( __DIR__ );
    }

    private static function dba()
    {
        $schema = null;
        include self::ext() . '/share/db_schema.dba';
        return $schema;
    }

    private static function read( $relative )
    {
        $content = file_get_contents( self::ext() . '/' . $relative );
        self::assertNotFalse( $content, $relative );
        return $content;
    }

    /**
     * The unreleased upgrade file of an engine that carries $needle: its target version is not yet in extension.xml.
     * Several unreleased versions can be pending at once, so the newest one is not necessarily it.
     */
    private static function upgradeFile( $engine, $needle )
    {
        preg_match( '#<version>([^<]+)</version>#', self::read( 'extension.xml' ), $m );
        $released = $m[1];
        $found = array();
        foreach ( glob( self::ext() . "/update/database/$engine/*/dbupdate-*-to-*.sql" ) as $file )
        {
            if ( preg_match( '/dbupdate-(.+)-to-(.+)\.sql$/', $file, $f ) && version_compare( $f[2], $released, '>' )
                 && strpos( (string)file_get_contents( $file ), $needle ) !== false )
                $found[] = $file;
        }
        self::assertCount( 1, $found, "$engine: exactly one upgrade file newer than $released has $needle" );
        return file_get_contents( $found[0] );
    }

    private static function tableBlock( $sql, $table )
    {
        $sql = preg_replace( '/--[^\n]*/', '', $sql );
        self::assertSame( 1, preg_match( '/CREATE TABLE (?:IF NOT EXISTS )?' . $table . ' \((.*?)\n\)[^;]*;/s', $sql, $m ), "CREATE TABLE $table ( present" );
        return $m[1];
    }

    private static function columnNames( $block )
    {
        $names = array();
        foreach ( explode( "\n", $block ) as $line )
        {
            $line = trim( $line, " \t\r," );
            if ( $line === '' || preg_match( '/^(PRIMARY|KEY|UNIQUE|CONSTRAINT|INDEX)\b/i', $line ) )
                continue;
            if ( preg_match( '/^[`"]?(\w+)[`"]?\s+\w/', $line, $c ) )
                $names[] = $c[1];
        }
        return $names;
    }

    public function testDbaHasTheColumnAndTheTable()
    {
        $dba = self::dba();
        $kind = $dba['cjwnl_edition_send_item']['fields']['bounce_kind'];
        $this->assertSame( 16, $kind['length'] );
        $this->assertSame( '', $kind['default'] );
        $this->assertSame( self::$columns, array_keys( $dba['cjwnl_send_brake']['fields'] ) );
        $this->assertSame( array( 'edition_send_id' ), $dba['cjwnl_send_brake']['indexes']['cjwnl_send_brake__edition_send_id']['fields'] );
    }

    public function testEverySchemaFileHasThem()
    {
        foreach ( array( 'mysql', 'postgresql', 'sqlite' ) as $engine )
        {
            $sql = self::read( "sql/$engine/schema.sql" );
            $this->assertEqualsCanonicalizing( self::$columns, self::columnNames( self::tableBlock( $sql, 'cjwnl_send_brake' ) ), "$engine: columns of cjwnl_send_brake" );
            $this->assertContains( 'bounce_kind', self::columnNames( self::tableBlock( $sql, 'cjwnl_edition_send_item' ) ), "$engine: bounce_kind" );
        }
    }

    public function testEveryUpgradeFileAddsThem()
    {
        foreach ( array( 'mysql', 'postgresql', 'sqlite' ) as $engine )
        {
            $sql = self::upgradeFile( $engine, 'CREATE TABLE cjwnl_send_brake' );
            $this->assertMatchesRegularExpression( '/ALTER TABLE cjwnl_edition_send_item ADD COLUMN bounce_kind /', $sql, $engine );
            $this->assertMatchesRegularExpression( '/CREATE TABLE cjwnl_send_brake \(/', $sql, $engine );
            $this->assertDoesNotMatchRegularExpression( '/IF NOT EXISTS/i', preg_replace( '/--[^\n]*/', '', $sql ), $engine );
        }
    }

    public function testSqliteHelperLoadsTheSchema()
    {
        $db = new CjwNewsletterSegmentSqliteDb();
        $rows = $db->rows( 'SELECT COUNT(*) AS c FROM cjwnl_send_brake' );
        $this->assertEquals( 0, $rows[0]['c'] );
        $db->addItem( array( 'bounce_kind' => 'hard' ) );
        $rows = $db->rows( 'SELECT bounce_kind FROM cjwnl_edition_send_item' );
        $this->assertSame( 'hard', $rows[0]['bounce_kind'] );
    }

    public function testUpgradeRunsOnAnOldSqliteSchema()
    {
        $sql = self::read( 'sql/sqlite/schema.sql' );
        $sql = preg_replace( '/CREATE TABLE cjwnl_send_brake \(.*?\n\);\n(?:CREATE[^\n]*cjwnl_send_brake[^\n]*\n)*/s', '', $sql );
        $sql = preg_replace( '/^\s*bounce_kind [^\n]*\n/m', '', $sql );
        // The send report's column follows in the same upgrade file, so the old schema lacks it as well.
        $sql = preg_replace( '/^\s*report_sent [^\n]*\n/m', '', $sql );
        $sql = str_replace( ",\n);", "\n);", $sql );
        $this->assertStringNotContainsString( 'cjwnl_send_brake', $sql );
        $this->assertStringNotContainsString( 'bounce_kind', $sql );
        $pdo = new PDO( 'sqlite::memory:' );
        $pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
        $pdo->exec( $sql );
        $pdo->exec( "INSERT INTO cjwnl_edition_send_item ( edition_send_id, hash ) VALUES ( 1, 'x' )" );
        // The current schema already has the other columns of the upgrade file, so only the new statements run.
        $upgrade = self::upgradeFile( 'sqlite', 'ADD COLUMN bounce_kind' );
        $pdo->exec( substr( $upgrade, strpos( $upgrade, 'ALTER TABLE cjwnl_edition_send_item ADD COLUMN bounce_kind' ) ) );
        $pdo->exec( "INSERT INTO cjwnl_send_brake ( edition_send_id, kind ) VALUES ( 1, 'hard' )" );
        $this->assertSame( 1, (int)$pdo->query( 'SELECT COUNT(*) FROM cjwnl_send_brake' )->fetchColumn() );
        $this->assertSame( '', $pdo->query( 'SELECT bounce_kind FROM cjwnl_edition_send_item' )->fetchColumn() );
    }

    public function testStrongerBounceKind()
    {
        $this->assertSame( 'soft', CjwNewsletterEditionSendItem::strongerBounceKind( '', 'soft' ) );
        $this->assertSame( 'hard', CjwNewsletterEditionSendItem::strongerBounceKind( 'soft', 'hard' ) );
        $this->assertSame( 'hard', CjwNewsletterEditionSendItem::strongerBounceKind( 'hard', 'soft' ) );
        $this->assertSame( 'complaint', CjwNewsletterEditionSendItem::strongerBounceKind( 'hard', 'complaint' ) );
        $this->assertSame( 'complaint', CjwNewsletterEditionSendItem::strongerBounceKind( 'complaint', 'hard' ) );
        $this->assertSame( '', CjwNewsletterEditionSendItem::strongerBounceKind( '', 'nonsense' ) );
        $this->assertSame( 'soft', CjwNewsletterEditionSendItem::strongerBounceKind( 'soft', 'delay' ) );
    }
}
