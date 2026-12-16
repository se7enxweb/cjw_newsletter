<?php
/**
 * The run of the send report: which sends are reported, to whom, and what happens when nobody can be told. No
 * kernel, no database server:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSendReportRunTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/segments/cjwnewslettersegmentdb.php';
require_once dirname( __DIR__ ) . '/classes/statistics/cjwnewslettersendreport.php';
require_once dirname( __DIR__ ) . '/classes/deliverability/cjwnewslettereditorrecipients.php';
require_once dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotifications.php';
require_once __DIR__ . '/fixtures/segments/cjwnewslettersegmentsqlitedb.php';

class cjwNewsletterSendReportRunTest extends TestCase
{
    const NOW = 1000000;

    /** @var CjwNewsletterSegmentSqliteDb */
    private $db;
    private $mails = array();
    private $log = array();
    private $claims = array();

    protected function setUp(): void
    {
        $this->db = new CjwNewsletterSegmentSqliteDb();
        $this->mails = $this->log = $this->claims = array();
        // the mail path: on a kernel with the notification service the bridge would take the message over
        // (cjwNewsletterNotificationFallbackTest covers that)
        CjwNewsletterNotifications::reset();
        CjwNewsletterNotifications::$available = false;
        CjwNewsletterSendReport::resetSeams();
        CjwNewsletterSendReport::$db = $this->db;
        CjwNewsletterSendReport::$now = self::NOW;
        CjwNewsletterSendReport::$settings = CjwNewsletterSendReport::normalizeSettings( array(
            'Report' => 'enabled', 'RecipientUserIds' => array( '5' ), 'IncludeCreator' => 'enabled' ) );
        CjwNewsletterSendReport::$logger = function ( $line ) { $this->log[] = $line; };
        CjwNewsletterSendReport::$claim = function ( $sendId, $now ) {
            $this->claims[] = $sendId;
            $this->db->exec( 'UPDATE cjwnl_edition_send SET report_sent = ' . (int)$now . ' WHERE id = ' . (int)$sendId . ' AND report_sent = 0' );
            $rows = $this->db->rows( 'SELECT report_sent FROM cjwnl_edition_send WHERE id = ' . (int)$sendId );
            return (int)$rows[0]['report_sent'] === (int)$now;
        };
        CjwNewsletterSendReport::$reportOf = function ( $sendId ) {
            return array( 'creator_id' => 9, 'url' => 'https://example.org/newsletter/report/' . $sendId, 'report' => array(
                'edition' => array( 'name' => 'Edition' ), 'list' => array( 'name' => 'List' ), 'finished' => 900000,
                'sent' => 10, 'delivered' => 9, 'bounced' => 1, 'bounce_rate' => 10.0, 'unsubscribes' => 0, 'unsubscribe_rate' => 0.0,
                'tracking_mode' => 0, 'links' => array() ) );
        };
        CjwNewsletterSendReport::$translator = function ( $source, $params ) { return strtr( $source, $params ); };
        CjwNewsletterSendReport::$mailer = function ( array $ids, $subject, $text ) {
            $this->mails[] = array( $ids, $subject, $text );
            return count( $ids );
        };
        CjwNewsletterEditorRecipients::$lookup = array(
            'user' => function ( $id ) { return in_array( $id, array( 5, 9 ), true ) ? true : null; },
            'policy' => function ( $id, $fn ) { return $fn === 'statistics' && $id === 5 || $fn === 'statistics' && $id === 9; },
            'members' => function ( $g ) { return array(); },
            'anonymous' => function () { return 10; } );
    }

    protected function tearDown(): void
    {
        CjwNewsletterSendReport::resetSeams();
        CjwNewsletterEditorRecipients::$lookup = null;
        CjwNewsletterNotifications::reset();
    }

    private function send( array $o = array() )
    {
        return $this->db->addSend( $o + array( 'status' => 3, 'channel' => 'email', 'series_step_id' => 0,
            'report_sent' => 0, 'mailqueue_process_finished' => self::NOW - 25 * 3600 ) );
    }

    public function testDueSendIsReportedToUserAndCreator()
    {
        $id = $this->send();
        $r = CjwNewsletterSendReport::runDue();
        $this->assertSame( array( 'due' => 1, 'sent' => 1, 'no_recipient' => 0, 'failed' => 0 ), $r );
        $this->assertSame( array( 5, 9 ), $this->mails[0][0] );
        $this->assertSame( 'Report: Edition (List)', $this->mails[0][1] );
        $this->assertStringContainsString( 'https://example.org/newsletter/report/' . $id, $this->mails[0][2] );
    }

    public function testReportOffDoesNothing()
    {
        $this->send();
        CjwNewsletterSendReport::$settings['report'] = false;
        $r = CjwNewsletterSendReport::runDue();
        $this->assertSame( array( 'due' => 0, 'sent' => 0, 'no_recipient' => 0, 'failed' => 0 ), $r );
        $this->assertSame( array(), $this->claims );
        $this->assertSame( array(), $this->mails );
    }

    public function testReportOffInDryRunSaysSo()
    {
        $this->send();
        CjwNewsletterSendReport::$settings['report'] = false;
        $lines = array();
        $cli = new class( $lines ) { public $lines; function __construct( &$l ) { $this->lines =& $l; } function output( $t ) { $this->lines[] = $t; } };
        CjwNewsletterSendReport::runDue( $cli, true );
        $this->assertCount( 1, $lines );
        $this->assertStringContainsString( 'off', $lines[0] );
    }

    public function testDryRunClaimsAndSendsNothing()
    {
        $this->send();
        $r = CjwNewsletterSendReport::runDue( null, true );
        $this->assertSame( 1, $r['due'] );
        $this->assertSame( 0, $r['sent'] );
        $this->assertSame( array(), $this->claims );
        $this->assertSame( array(), $this->mails );
    }

    public function testDryRunListsDueSendsWithRecipientCount()
    {
        $id = $this->send();
        $lines = array();
        $cli = new class( $lines ) { public $lines; function __construct( &$l ) { $this->lines =& $l; } function output( $t ) { $this->lines[] = $t; } };
        CjwNewsletterSendReport::runDue( $cli, true );
        $this->assertSame( array( 'Send report: send ' . $id . ' is due, 2 recipient(s)' ), $lines );
        $this->assertSame( array(), $this->claims );
        $this->assertSame( array(), $this->mails );
    }

    public function testSecondRunFindsNothingDue()
    {
        $this->send();
        CjwNewsletterSendReport::runDue();
        $r = CjwNewsletterSendReport::runDue();
        $this->assertSame( 0, $r['due'] );
        $this->assertCount( 1, $this->mails );
    }

    public function testLostClaimSendsNothing()
    {
        $this->send();
        // another run claims between the query of the due ids and our claim
        CjwNewsletterSendReport::$claim = function ( $sendId, $now ) { return false; };
        $r = CjwNewsletterSendReport::runDue();
        $this->assertSame( 0, $r['sent'] );
        $this->assertSame( array(), $this->mails );
    }

    public function testCreatorWithoutPermissionIsLeftOut()
    {
        $this->send();
        CjwNewsletterEditorRecipients::$lookup['policy'] = function ( $id, $fn ) { return $id === 5; };
        CjwNewsletterSendReport::runDue();
        $this->assertSame( array( 5 ), $this->mails[0][0] );
    }

    public function testCreatorLeftOutWhenDisabled()
    {
        $this->send();
        CjwNewsletterSendReport::$settings['include_creator'] = false;
        CjwNewsletterSendReport::runDue();
        $this->assertSame( array( 5 ), $this->mails[0][0] );
    }

    public function testNobodyToSendToKeepsTheClaimAndLogs()
    {
        $id = $this->send();
        CjwNewsletterSendReport::$settings['user_ids'] = array();
        CjwNewsletterSendReport::$settings['include_creator'] = false;
        $r = CjwNewsletterSendReport::runDue();
        $this->assertSame( array( 'due' => 1, 'sent' => 0, 'no_recipient' => 1, 'failed' => 0 ), $r );
        $this->assertSame( array(), $this->mails );
        $this->assertSame( array( $id ), $this->claims );
        $this->assertCount( 1, $this->log );
        $this->assertStringContainsString( (string)$id, $this->log[0] );
        $this->assertSame( array(), CjwNewsletterSendReport::dueSendIds( $this->db, self::NOW, 24, 48 ) );
    }

    public function testMailFailureIsCountedAndNotRetried()
    {
        $this->send();
        CjwNewsletterSendReport::$mailer = function ( array $ids, $subject, $text ) { return 0; };
        $r = CjwNewsletterSendReport::runDue();
        $this->assertSame( 1, $r['failed'] );
        $this->assertSame( 0, CjwNewsletterSendReport::runDue()['due'] );
    }

    public function testExceptionOfOneSendDoesNotStopTheOthers()
    {
        $bad = $this->send( array( 'mailqueue_process_finished' => self::NOW - 26 * 3600 ) );
        $good = $this->send();
        $inner = CjwNewsletterSendReport::$reportOf;
        CjwNewsletterSendReport::$reportOf = function ( $sendId ) use ( $bad, $inner ) {
            if ( $sendId === $bad )
                throw new RuntimeException( 'broken' );
            return $inner( $sendId );
        };
        $r = CjwNewsletterSendReport::runDue();
        $this->assertSame( array( 'due' => 2, 'sent' => 1, 'no_recipient' => 0, 'failed' => 1 ), $r );
        $this->assertStringContainsString( 'broken', implode( "\n", $this->log ) );
    }

    public function testMissingSendCountsAsFailed()
    {
        $this->send();
        CjwNewsletterSendReport::$reportOf = function ( $sendId ) { return null; };
        $this->assertSame( 1, CjwNewsletterSendReport::runDue()['failed'] );
    }
}
