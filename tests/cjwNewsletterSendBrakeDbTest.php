<?php
/**
 * The send brake on a throwaway database: the kind of a bounce kept on the send item and the brake event rows.
 * The extension is not active in the test siteaccess, so the class installs the newsletter tables from
 * share/db_schema.dba.
 *
 *   EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... vendor/bin/phpunit --no-coverage --group database \
 *       extension/cjw_newsletter/tests/cjwNewsletterSendBrakeDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

/**
 * @group database
 */
#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class cjwNewsletterSendBrakeDbTest extends ezpDatabaseTestCase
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
        eZDB::instance()->query( 'DELETE FROM cjwnl_edition_send_item' );
        eZDB::instance()->query( 'DELETE FROM cjwnl_send_brake' );
    }

    private function item( $n = 1 )
    {
        $item = new CjwNewsletterEditionSendItem( array( 'edition_send_id' => 7, 'newsletter_user_id' => 0,
            'output_format_id' => 0, 'subscription_id' => 0, 'hash' => 'brake-test-' . $n ) );
        $item->setAttribute( 'status', CjwNewsletterEditionSendItem::STATUS_NEW );
        $item->store();
        return $item;
    }

    private function kindOf( $item )
    {
        $fresh = CjwNewsletterEditionSendItem::fetchByHash( $item->attribute( 'hash' ) );
        $this->assertIsObject( $fresh );
        return (string)$fresh->attribute( 'bounce_kind' );
    }

    public function testHandleRecordsTheKind()
    {
        $item = $this->item();
        CjwNewsletterBounce::handle( array( 'kind' => 'soft' ), $item );
        $this->assertSame( 'soft', $this->kindOf( $item ) );
        CjwNewsletterBounce::handle( array( 'kind' => 'hard' ), $item );
        $this->assertSame( 'hard', $this->kindOf( $item ) );
        CjwNewsletterBounce::handle( array( 'kind' => 'soft' ), $item );
        $this->assertSame( 'hard', $this->kindOf( $item ), 'a soft bounce never overwrites a hard one' );
        CjwNewsletterBounce::handle( array( 'kind' => 'complaint' ), $item );
        $this->assertSame( 'complaint', $this->kindOf( $item ) );
        CjwNewsletterBounce::handle( array( 'kind' => 'hard' ), $item );
        $this->assertSame( 'complaint', $this->kindOf( $item ), 'a complaint stays' );
    }

    public function testDelayAndAutoreplyLeaveTheKindAlone()
    {
        $item = $this->item( 2 );
        CjwNewsletterBounce::handle( array( 'kind' => 'delay' ), $item );
        CjwNewsletterBounce::handle( array( 'kind' => 'autoreply' ), $item );
        $this->assertSame( '', $this->kindOf( $item ) );
    }

    public function testSendFailedRecordsHard()
    {
        $item = $this->item( 3 );
        $this->assertTrue( CjwNewsletterBounce::sendFailed( $item, array( 'send_error' => '550 5.1.1 unknown user' ) ) );
        $fresh = CjwNewsletterEditionSendItem::fetchByHash( 'brake-test-3' );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_ABORT, (int)$fresh->attribute( 'status' ) );
        $this->assertSame( 'hard', (string)$fresh->attribute( 'bounce_kind' ) );
    }

    public function testSendBrakeRowRoundTrip()
    {
        $row = CjwNewsletterSendBrake::create( array( 'edition_send_id' => 7, 'kind' => 'hard', 'rate_text' => '6.0',
            'threshold_text' => '5', 'sent_count' => 200, 'event_count' => 12, 'tripped' => time() ) );
        $row->store();
        $open = CjwNewsletterSendBrake::fetchOpen( 7 );
        $this->assertNotNull( $open );
        $this->assertSame( 'hard', (string)$open->attribute( 'kind' ) );
        $open->setAttribute( 'resumed', time() );
        $open->store();
        $this->assertNull( CjwNewsletterSendBrake::fetchOpen( 7 ) );
        $this->assertCount( 1, CjwNewsletterSendBrake::fetchListBySend( 7 ) );
    }

    private function trip( $sendId = 7 )
    {
        CjwNewsletterSendBrake::create( array( 'edition_send_id' => $sendId, 'kind' => 'hard', 'rate_text' => '20.0',
            'threshold_text' => '5', 'sent_count' => 20, 'event_count' => 4, 'tripped' => 1500 ) )->store();
    }

    public function testResumeSetsTheFields()
    {
        $this->trip();
        CjwNewsletterBrake::$now = 2000;
        try
        {
            $this->assertTrue( CjwNewsletterBrake::resume( 7, 14, 'list cleaned' ) );
        }
        finally
        {
            CjwNewsletterBrake::$now = null;
        }
        $this->assertNull( CjwNewsletterSendBrake::fetchOpen( 7 ) );
        $row = CjwNewsletterSendBrake::fetchListBySend( 7 )[0];
        $this->assertSame( 2000, (int)$row->attribute( 'resumed' ) );
        $this->assertSame( 14, (int)$row->attribute( 'resumed_by' ) );
        $this->assertSame( 'list cleaned', (string)$row->attribute( 'note' ) );
    }

    public function testResumeCutsALongNoteToTheColumnWidth()
    {
        $this->trip();
        $this->assertTrue( CjwNewsletterBrake::resume( 7, 14, str_repeat( "\u{e4}", 300 ) ) );
        $row = CjwNewsletterSendBrake::fetchListBySend( 7 )[0];
        $this->assertSame( str_repeat( "\u{e4}", 255 ), (string)$row->attribute( 'note' ) );
    }

    public function testResumeWithoutAnOpenPauseReturnsFalse()
    {
        $this->assertFalse( CjwNewsletterBrake::resume( 7, 14, '' ) );
        $this->trip( 8 );
        $this->assertFalse( CjwNewsletterBrake::resume( 7, 14, '' ), 'another send is not resumed' );
        $this->assertNotNull( CjwNewsletterSendBrake::fetchOpen( 8 ) );
    }

    public function testResumeWithoutPermissionKeepsTheSendPaused()
    {
        $this->trip();
        $this->assertSame( 'denied', CjwNewsletterBrake::resumeRequest( 7, 14, '', false ) );
        $this->assertNotNull( CjwNewsletterSendBrake::fetchOpen( 7 ) );
        $this->assertSame( 'resumed', CjwNewsletterBrake::resumeRequest( 7, 14, '', true ) );
        $this->assertNull( CjwNewsletterSendBrake::fetchOpen( 7 ) );
        $this->assertSame( 'none', CjwNewsletterBrake::resumeRequest( 7, 14, '', true ) );
    }

    public function testPausingAgainAfterAResumeCountsOnlyLaterMails()
    {
        $db = new CjwNewsletterSegmentEzDb();
        $settings = array( 'enabled' => true, 'minSent' => 10, 'minEvents' => 2, 'hardRate' => 5.0, 'complaintRate' => 0.3 );
        $insert = function ( $n, $hard, $processed ) {
            for ( $i = 0; $i < $n; $i++ )
                eZDB::instance()->query( 'INSERT INTO cjwnl_edition_send_item ( edition_send_id, newsletter_user_id, output_format_id, subscription_id, hash, status, bounce_kind, processed ) VALUES ( 7, 0, 0, 0, '
                    . "'" . $processed . '-' . $i . '-' . $hard . "', 1, '" . ( $i < $hard ? 'hard' : '' ) . "', " . $processed . ' )' );
        };
        $insert( 20, 4, 1000 );
        $this->trip();
        CjwNewsletterBrake::$now = 2000;
        try
        {
            CjwNewsletterBrake::resume( 7, 14, '' );
        }
        finally
        {
            CjwNewsletterBrake::$now = null;
        }
        $this->assertSame( 2000, CjwNewsletterBrake::windowStart( $db, 7 ) );
        // the old bounces (also a late bounce of an old mail) do not count
        $this->assertSame( array( 'sent' => 0, 'hard' => 0, 'complaint' => 0 ), CjwNewsletterBrake::counts( $db, 7, 2000 ) );
        $this->assertNull( CjwNewsletterBrake::evaluate( CjwNewsletterBrake::counts( $db, 7, 2000 ), $settings ) );
        // mails after the resume count on their own
        $insert( 20, 3, 2500 );
        $counts = CjwNewsletterBrake::counts( $db, 7, CjwNewsletterBrake::windowStart( $db, 7 ) );
        $this->assertSame( array( 'sent' => 20, 'hard' => 3, 'complaint' => 0 ), $counts );
        $trip = CjwNewsletterBrake::evaluate( $counts, $settings );
        $this->assertSame( 'hard', $trip['kind'] );
        $this->assertSame( '15.0', $trip['rate'] );
    }
}
