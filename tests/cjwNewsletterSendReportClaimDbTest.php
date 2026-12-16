<?php
/**
 * The claim of the send report on a throwaway database: of two runs that claim the same send, only the first
 * goes on. The extension is not active in the test siteaccess, so the class installs the newsletter tables from
 * share/db_schema.dba.
 *
 *   EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... vendor/bin/phpunit --no-coverage --group database \
 *       extension/cjw_newsletter/tests/cjwNewsletterSendReportClaimDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

/**
 * @group database
 */
#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class cjwNewsletterSendReportClaimDbTest extends ezpDatabaseTestCase
{
    private static $installedIn = '';

    protected function setUp(): void
    {
        parent::setUp();
        $name = ezpThrowawayDatabase::currentName();
        if ( self::$installedIn !== $name )
        {
            $db = eZDB::instance();
            $definition = eZDbSchema::read( dirname( __DIR__ ) . '/share/db_schema.dba', true );
            $schema = ( is_array( $definition ) && isset( $definition['schema'] ) ) ? $definition['schema'] : $definition;
            $dbSchema = eZDbSchema::instance( array( 'instance' => $db, 'type' => 'mysql', 'schema' => $schema ) );
            $this->assertNotFalse( $dbSchema, 'the newsletter schema could not be read' );
            $this->assertNotFalse( $dbSchema->insertSchema( array( 'schema' => true, 'data' => false, 'table_type' => 'innodb' ) ), 'the newsletter tables could not be made' );
            self::$installedIn = $name;
        }
        eZDB::instance()->query( 'DELETE FROM cjwnl_edition_send' );
    }

    private function send()
    {
        $send = new CjwNewsletterEditionSend( array( 'status' => 3, 'channel' => 'email', 'report_sent' => 0 ) );
        $send->store();
        return (int)$send->attribute( 'id' );
    }

    private function reportSent( $id )
    {
        $rows = eZDB::instance()->arrayQuery( 'SELECT report_sent FROM cjwnl_edition_send WHERE id = ' . (int)$id );
        return (int)$rows[0]['report_sent'];
    }

    public function testOnlyTheFirstClaimWins()
    {
        $id = $this->send();
        $this->assertTrue( CjwNewsletterSendReport::claim( $id, 1000 ) );
        $this->assertFalse( CjwNewsletterSendReport::claim( $id, 1001 ) );
        $this->assertSame( 1000, $this->reportSent( $id ), 'the first timestamp stays' );
    }

    public function testSecondClaimInTheSameSecondLoses()
    {
        $id = $this->send();
        $this->assertTrue( CjwNewsletterSendReport::claim( $id, 1000 ) );
        $this->assertFalse( CjwNewsletterSendReport::claim( $id, 1000 ) );
        $this->assertSame( 1000, $this->reportSent( $id ) );
    }

    public function testClaimTouchesOnlyItsSend()
    {
        $a = $this->send();
        $b = $this->send();
        $this->assertTrue( CjwNewsletterSendReport::claim( $a, 1000 ) );
        $this->assertSame( 0, $this->reportSent( $b ) );
        $this->assertSame( 1000, $this->reportSent( $a ), 'no marker is left behind' );
        $this->assertTrue( CjwNewsletterSendReport::claim( $b, 1000 ) );
    }

    public function testUnknownSendIsNotClaimed()
    {
        $this->assertFalse( CjwNewsletterSendReport::claim( 987654, 1000 ) );
    }
}
