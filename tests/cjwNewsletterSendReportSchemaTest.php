<?php
/**
 * The send report claim column: cjwnl_edition_send.report_sent is in the .dba, the three schema files and the
 * unreleased upgrade file of each engine. No kernel, no database server:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSendReportSchemaTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/segments/cjwnewslettersegmentdb.php';
require_once __DIR__ . '/fixtures/segments/cjwnewslettersegmentsqlitedb.php';

class cjwNewsletterSendReportSchemaTest extends TestCase
{
    private static function ext()
    {
        return dirname( __DIR__ );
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

    public function testDbaHasTheColumn()
    {
        $schema = null;
        include self::ext() . '/share/db_schema.dba';
        $column = $schema['cjwnl_edition_send']['fields']['report_sent'];
        $this->assertSame( 0, $column['default'] );
        $this->assertSame( 'int', $column['type'] );
        $this->assertSame( '1', $column['not_null'] );
    }

    public function testSchemaFilesHaveTheColumn()
    {
        foreach ( array( 'mysql', 'postgresql', 'sqlite' ) as $engine )
        {
            $sql = preg_replace( '/--[^\n]*/', '', self::read( "sql/$engine/schema.sql" ) );
            $this->assertSame( 1, preg_match( '/CREATE TABLE (?:IF NOT EXISTS )?cjwnl_edition_send \((.*?)\n\)[^;]*;/s', $sql, $m ), "$engine: table block" );
            $this->assertSame( 1, preg_match( '/^\s*report_sent\s/m', $m[1] ), "$engine: report_sent line" );
        }
    }

    public function testUpgradeFilesAddTheColumnOnce()
    {
        foreach ( array( 'mysql', 'postgresql', 'sqlite' ) as $engine )
        {
            $sql = preg_replace( '/--[^\n]*/', '', self::upgradeFile( $engine, 'ADD COLUMN report_sent' ) );
            $this->assertSame( 1, preg_match_all( '/ALTER TABLE cjwnl_edition_send ADD COLUMN report_sent /', $sql ), $engine );
            $this->assertDoesNotMatchRegularExpression( '/IF NOT EXISTS/i', $sql, $engine );
        }
    }

    public function testSqliteHelperHasTheColumn()
    {
        $db = new CjwNewsletterSegmentSqliteDb();
        $db->addSend( array( 'report_sent' => 5 ) );
        $rows = $db->rows( 'SELECT report_sent FROM cjwnl_edition_send' );
        $this->assertEquals( 5, $rows[0]['report_sent'] );
    }

    public function testPersistentClassKnowsTheColumn()
    {
        $this->assertMatchesRegularExpression( "/'report_sent' => array\( 'name' => 'ReportSent', 'datatype' => 'integer', 'default' => 0/", self::read( 'classes/cjwnewslettereditionsend.php' ) );
    }
}
