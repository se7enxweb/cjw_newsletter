<?php
/**
 * The brake alert, the resume and the send report go through the notification bridge and keep their previous path
 * when the bridge cannot take the event. No kernel, no database server:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterNotificationFallbackTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/segments/cjwnewslettersegmentdb.php';
require_once dirname( __DIR__ ) . '/classes/deliverability/cjwnewsletterbrake.php';
require_once dirname( __DIR__ ) . '/classes/deliverability/cjwnewslettereditorrecipients.php';
require_once dirname( __DIR__ ) . '/classes/deliverability/cjwnewslettereditormail.php';
require_once dirname( __DIR__ ) . '/classes/deliverability/cjwnewsletterbrakeguard.php';
require_once dirname( __DIR__ ) . '/classes/statistics/cjwnewslettersendreport.php';
require_once dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotifications.php';
require_once dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotificationtexts.php';
require_once dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotificationhooks.php';
require_once __DIR__ . '/fixtures/segments/cjwnewslettersegmentsqlitedb.php';

class cjwNewsletterFallbackSend
{
    private $data;

    public function __construct( array $data )
    {
        $this->data = $data;
    }

    public function attribute( $name )
    {
        return $this->data[$name];
    }
}

class cjwNewsletterFallbackRow
{
    public $values = array();
    public $stored = 0;

    public function setAttribute( $name, $value )
    {
        $this->values[$name] = $value;
    }

    public function store()
    {
        $this->stored++;
    }
}

class cjwNewsletterNotificationFallbackTest extends TestCase
{
    /** @var CjwNewsletterSegmentSqliteDb */
    private $db;
    private $rows = array();
    private $mails = array();
    private $log = array();
    /** @var array the calls of the notification sender: type, recipients, data, options */
    private $calls = array();
    /** @var mixed what the sender answers */
    private $answer;

    protected function setUp(): void
    {
        $this->db = new CjwNewsletterSegmentSqliteDb();
        $this->rows = $this->mails = $this->log = $this->calls = array();
        $this->answer = array( 'empty' => false, 'skipped' => array() );

        CjwNewsletterNotifications::reset();
        CjwNewsletterNotifications::$available = true;
        CjwNewsletterNotifications::$anonymousId = 10;
        CjwNewsletterNotifications::$channels = function () { return array( 'system' ); };
        CjwNewsletterNotifications::$log = function ( $line ) { $this->log[] = $line; };
        CjwNewsletterNotifications::$sender = function ( $type, $recipients, $data, $options ) {
            $this->calls[] = array( $type, $recipients, $data, $options );
            if ( $this->answer instanceof Throwable )
                throw $this->answer;
            return $this->answer;
        };

        CjwNewsletterBrake::$settings = array( 'Brake' => 'enabled', 'BrakeMinSent' => '10', 'BrakeMinEvents' => '2',
            'BrakeHardBounceRate' => '5', 'BrakeCheckEvery' => '3', 'BrakeAlertUserIds' => array( '1' ), 'BrakeAlertCreator' => 'enabled' );
        CjwNewsletterEditorRecipients::$lookup = array(
            'user' => function ( $id ) { return in_array( $id, array( 1, 2, 5, 9 ), true ) ? true : null; },
            'policy' => function () { return true; },
            'members' => function () { return array(); },
            'anonymous' => function () { return 10; },
        );
        CjwNewsletterEditorMail::$addressLookup = function ( $id ) { return 'editor' . $id . '@example.org'; };
        CjwNewsletterEditorMail::$sender = function ( $address, $subject, $text ) { $this->mails[] = $address; return true; };

        CjwNewsletterBrakeGuard::$db = $this->db;
        CjwNewsletterBrakeGuard::$now = 5000;
        CjwNewsletterBrakeGuard::$openLookup = function () { return false; };
        CjwNewsletterBrakeGuard::$recorder = function ( array $row ) { $this->rows[] = $row; };
        CjwNewsletterBrakeGuard::$alertMarker = function ( $sendId, $time ) {
            foreach ( $this->rows as $i => $row )
                $this->rows[$i]['alerted'] = $time;
        };
        CjwNewsletterBrakeGuard::$renderer = function ( array $vars ) { return array( 'Send paused', 'text' ); };
        CjwNewsletterBrakeGuard::$names = function () { return 'Name'; };
        CjwNewsletterBrakeGuard::$logger = function ( $line ) { $this->log[] = $line; };
        CjwNewsletterBrakeGuard::reset();

        CjwNewsletterBrake::$now = 7000;
        CjwNewsletterNotificationHooks::$sendLookup = function ( $sendId ) { return self::send( $sendId ); };

        CjwNewsletterSendReport::resetSeams();
        CjwNewsletterSendReport::$db = $this->db;
        CjwNewsletterSendReport::$now = 1000000;
        CjwNewsletterSendReport::$settings = CjwNewsletterSendReport::normalizeSettings( array(
            'Report' => 'enabled', 'RecipientUserIds' => array( '5' ), 'IncludeCreator' => 'enabled' ) );
        CjwNewsletterSendReport::$logger = function ( $line ) { $this->log[] = $line; };
        CjwNewsletterSendReport::$claim = function ( $sendId, $now ) { return true; };
        CjwNewsletterSendReport::$reportOf = function ( $sendId ) {
            return array( 'creator_id' => 9, 'url' => 'https://example.org/newsletter/report/' . $sendId, 'report' => array(
                'edition' => array( 'name' => 'Edition', 'object_id' => 31 ), 'list' => array( 'name' => 'List', 'object_id' => 32 ),
                'finished' => 900000, 'sent' => 10, 'delivered' => 9, 'bounced' => 1, 'bounce_rate' => 10.0,
                'unsubscribes' => 2, 'unsubscribe_rate' => 0.0, 'unique_opens' => 4, 'unique_clicks' => 3,
                'open_rate' => 40.0, 'click_rate' => 30.0, 'tracking_mode' => 2, 'links' => array() ) );
        };
        CjwNewsletterSendReport::$translator = function ( $source, $params ) { return strtr( $source, $params ); };
        CjwNewsletterSendReport::$mailer = function ( array $ids, $subject, $text ) {
            foreach ( $ids as $id )
                $this->mails[] = $id;
            return count( $ids );
        };
    }

    protected function tearDown(): void
    {
        CjwNewsletterNotifications::reset();
        CjwNewsletterNotificationHooks::$sendLookup = null;
        CjwNewsletterBrake::$settings = CjwNewsletterBrake::$now = CjwNewsletterBrake::$openRow = null;
        CjwNewsletterEditorRecipients::$lookup = null;
        CjwNewsletterEditorMail::$sender = CjwNewsletterEditorMail::$addressLookup = null;
        CjwNewsletterBrakeGuard::$db = CjwNewsletterBrakeGuard::$now = CjwNewsletterBrakeGuard::$openLookup = null;
        CjwNewsletterBrakeGuard::$recorder = CjwNewsletterBrakeGuard::$alertMarker = CjwNewsletterBrakeGuard::$renderer = null;
        CjwNewsletterBrakeGuard::$names = CjwNewsletterBrakeGuard::$logger = null;
        CjwNewsletterBrakeGuard::reset();
        CjwNewsletterSendReport::resetSeams();
    }

    private static function send( $id = 7, $creator = 2 )
    {
        return new cjwNewsletterFallbackSend( array( 'id' => $id, 'creator_id' => $creator,
            'edition_contentobject_id' => 31, 'list_contentobject_id' => 32 ) );
    }

    private function items( $sent, $hard )
    {
        for ( $i = 0; $i < $sent; $i++ )
            $this->db->insert( 'cjwnl_edition_send_item', array( 'edition_send_id' => 7, 'status' => 1,
                'bounce_kind' => $i < $hard ? 'hard' : '', 'processed' => 1000 + $i ) );
    }

    private function sendRow( $creatorFinished = null )
    {
        return $this->db->addSend( array( 'status' => 3, 'channel' => 'email', 'series_step_id' => 0,
            'report_sent' => 0, 'mailqueue_process_finished' => 1000000 - 25 * 3600 ) );
    }

    private function openRow()
    {
        $row = new cjwNewsletterFallbackRow();
        CjwNewsletterBrake::$openRow = function () use ( $row ) { return $row; };
        return $row;
    }

    // Brake

    public function testBrakeTripNotifiesAndSendsNoMail()
    {
        $this->items( 20, 4 );
        $this->assertFalse( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        $this->assertCount( 1, $this->calls );
        list( $type, $recipients, $data, $options ) = $this->calls[0];
        $this->assertSame( 'newsletter.send_paused', $type );
        $this->assertSame( array( 1, 2 ), $recipients );
        $this->assertSame( array( 'send_id', 'edition_id', 'list_id', 'kind', 'rate', 'threshold', 'sent', 'events' ), array_keys( $data ) );
        $this->assertSame( 7, $data['send_id'] );
        $this->assertSame( 31, $data['edition_id'] );
        $this->assertSame( 'hard', $data['kind'] );
        $this->assertSame( 'send:7', $options['reference'] );
        // A later pause of the same send must not be swallowed as a duplicate: the trip time is part of the key.
        $this->assertSame( 'send_paused:7:5000', $options['eventKey'] );
        $this->assertSame( array(), $this->mails );
        $this->assertCount( 1, $this->rows );
        $this->assertSame( 5000, $this->rows[0]['alerted'] );
    }

    public function testBrakeTripWithoutServiceMailsAsBefore()
    {
        CjwNewsletterNotifications::$available = false;
        $this->items( 20, 4 );
        $this->assertFalse( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array( 'editor1@example.org', 'editor2@example.org' ), $this->mails );
        $this->assertSame( 5000, $this->rows[0]['alerted'] );
    }

    public function testBrakeTripWithTheBridgeUnseamedAndNoServiceMailsAsBefore()
    {
        // "no service" is the case under test: on a kernel that has the notification service (the CI legs, a live
        // installation) the unseamed bridge finds it and rightly hands the alert over
        if ( class_exists( 'expUserNotificationService' ) )
            $this->markTestSkipped( 'the kernel has the notification service' );
        CjwNewsletterNotifications::$available = null;
        CjwNewsletterNotifications::$settings = array();
        $this->items( 20, 4 );
        $this->assertFalse( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        $this->assertSame( array(), $this->calls );
        $this->assertCount( 2, $this->mails );
    }

    public function testBrakeTripWithSwitchedOffNotificationsMailsAsBefore()
    {
        CjwNewsletterNotifications::$available = null;
        CjwNewsletterNotifications::$settings = array( 'Notifications' => 'disabled' );
        $this->items( 20, 4 );
        CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() );
        $this->assertSame( array(), $this->calls );
        $this->assertCount( 2, $this->mails );
    }

    public function testBrakeServiceFailureMailsOnceAndNeverTwice()
    {
        $this->answer = array( 'empty' => true, 'skipped' => array() );
        $this->items( 20, 4 );
        $this->assertFalse( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        $this->assertCount( 1, $this->calls );
        $this->assertCount( 2, $this->mails );
        $this->assertSame( 5000, $this->rows[0]['alerted'] );
    }

    public function testBrakeServiceThrowingMailsOnce()
    {
        $this->answer = new RuntimeException( 'boom' );
        $this->items( 20, 4 );
        $this->assertFalse( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        $this->assertCount( 2, $this->mails );
    }

    public function testBrakeWithoutRecipientNeitherNotifiesNorMails()
    {
        CjwNewsletterBrake::$settings['BrakeAlertUserIds'] = array();
        CjwNewsletterBrake::$settings['BrakeAlertCreator'] = 'disabled';
        $this->items( 20, 4 );
        CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() );
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array(), $this->mails );
        $this->assertSame( 0, $this->rows[0]['alerted'] );
    }

    // Resume

    public function testResumeOnTheAdminPageLeavesOutTheResumer()
    {
        $row = $this->openRow();
        $this->assertTrue( CjwNewsletterBrake::resume( 7, 2, 'checked' ) );
        $this->assertSame( 1, $row->stored );
        $this->assertCount( 1, $this->calls );
        list( $type, $recipients, $data, $options ) = $this->calls[0];
        $this->assertSame( 'newsletter.send_resumed', $type );
        $this->assertSame( array( 1 ), $recipients );
        $this->assertSame( array( 'send_id' => 7, 'edition_id' => 31, 'list_id' => 32, 'by_console' => false ), $data );
        $this->assertSame( 31, $options['contentObjectId'] );
        $this->assertSame( array(), $this->mails );
    }

    public function testResumeFromTheConsoleTellsAllAlertRecipients()
    {
        $this->openRow();
        $this->assertTrue( CjwNewsletterBrake::resume( 7, 0, '' ) );
        $this->assertCount( 1, $this->calls );
        $this->assertSame( array( 1, 2 ), $this->calls[0][1] );
        $this->assertTrue( $this->calls[0][2]['by_console'] );
        $this->assertSame( array(), $this->mails );
    }

    public function testResumeWithoutServiceStaysQuiet()
    {
        CjwNewsletterNotifications::$available = false;
        $row = $this->openRow();
        $this->assertTrue( CjwNewsletterBrake::resume( 7, 2, '' ) );
        $this->assertSame( 1, $row->stored );
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array(), $this->mails );
    }

    public function testResumeSurvivesAFailingService()
    {
        $this->answer = new RuntimeException( 'boom' );
        $this->openRow();
        $this->assertTrue( CjwNewsletterBrake::resume( 7, 2, '' ) );
        $this->assertSame( array(), $this->mails );
        $this->assertStringNotContainsString( '@', implode( "\n", $this->log ) );
    }

    public function testResumeSurvivesAFailingLookup()
    {
        $this->openRow();
        CjwNewsletterNotificationHooks::$sendLookup = function () { throw new RuntimeException( 'boom' ); };
        $this->assertTrue( CjwNewsletterBrake::resume( 7, 2, '' ) );
        $this->assertSame( array(), $this->calls );
    }

    public function testResumeOfAMissingSendNotifiesNobody()
    {
        $this->openRow();
        CjwNewsletterNotificationHooks::$sendLookup = function () { return null; };
        $this->assertTrue( CjwNewsletterBrake::resume( 7, 2, '' ) );
        $this->assertSame( array(), $this->calls );
    }

    public function testResumeWithoutOpenPauseDoesNothing()
    {
        CjwNewsletterBrake::$openRow = function () { return null; };
        $this->assertFalse( CjwNewsletterBrake::resume( 7, 2, '' ) );
        $this->assertSame( array(), $this->calls );
    }

    // Report

    public function testReportDueNotifiesAndSendsNoMail()
    {
        $id = $this->sendRow();
        $totals = CjwNewsletterSendReport::runDue();
        $this->assertSame( array( 'due' => 1, 'sent' => 1, 'no_recipient' => 0, 'failed' => 0 ), $totals );
        $this->assertCount( 1, $this->calls );
        list( $type, $recipients, $data, $options ) = $this->calls[0];
        $this->assertSame( 'newsletter.send_report', $type );
        $this->assertSame( array( 5, 9 ), $recipients );
        $this->assertSame( array( 'send_id' => $id, 'edition_id' => 31, 'list_id' => 32, 'sent' => 10, 'delivered' => 9,
            'bounced' => 1, 'unique_opens' => 4, 'unique_clicks' => 3, 'unsubscribes' => 2, 'tracking_mode' => 2 ), $data );
        $this->assertSame( 'send:' . $id, $options['reference'] );
        $this->assertSame( array(), $this->mails );
    }

    public function testReportOffDoesNothingAtAll()
    {
        $this->sendRow();
        CjwNewsletterSendReport::$settings['report'] = false;
        $totals = CjwNewsletterSendReport::runDue();
        $this->assertSame( array( 'due' => 0, 'sent' => 0, 'no_recipient' => 0, 'failed' => 0 ), $totals );
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array(), $this->mails );
    }

    public function testReportWithoutServiceMailsAsBefore()
    {
        CjwNewsletterNotifications::$available = false;
        $this->sendRow();
        $totals = CjwNewsletterSendReport::runDue();
        $this->assertSame( 1, $totals['sent'] );
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array( 5, 9 ), $this->mails );
    }

    public function testReportServiceFailureMailsOnceAndNeverTwice()
    {
        $this->answer = array( 'empty' => true, 'skipped' => array() );
        $this->sendRow();
        $totals = CjwNewsletterSendReport::runDue();
        $this->assertSame( 1, $totals['sent'] );
        $this->assertCount( 1, $this->calls );
        $this->assertSame( array( 5, 9 ), $this->mails );
    }

    public function testReportServiceThrowingMailsOnce()
    {
        $this->answer = new RuntimeException( 'boom' );
        $this->sendRow();
        $totals = CjwNewsletterSendReport::runDue();
        $this->assertSame( 1, $totals['sent'] );
        $this->assertSame( array( 5, 9 ), $this->mails );
    }

    public function testReportDryRunTouchesNeitherPath()
    {
        $this->sendRow();
        CjwNewsletterSendReport::runDue( null, true );
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array(), $this->mails );
    }
}
