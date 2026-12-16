<?php
/**
 * The brake at its two checkpoints: a paused send waits, a trip records one row and one alert, the running send is
 * checked every n-th item. No kernel, no database server:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterBrakeHooksTest.php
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
require_once dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotifications.php';
require_once __DIR__ . '/fixtures/segments/cjwnewslettersegmentsqlitedb.php';

class cjwNewsletterBrakeHooksTest extends TestCase
{
    /** @var CjwNewsletterSegmentSqliteDb */
    private $db;
    /** @var array the rows the recorder was given */
    private $rows = array();
    /** @var array the mails sent: address, subject, text */
    private $mails = array();
    /** @var string[] log lines */
    private $log = array();
    /** @var array the variables the renderer got */
    private $vars = array();

    protected function setUp(): void
    {
        $this->db = new CjwNewsletterSegmentSqliteDb();
        $this->rows = $this->mails = $this->log = $this->vars = array();
        // the mail path: on a kernel with the notification service the bridge would take the message over
        // (cjwNewsletterNotificationFallbackTest covers that)
        CjwNewsletterNotifications::reset();
        CjwNewsletterNotifications::$available = false;
        CjwNewsletterBrake::$settings = array( 'Brake' => 'enabled', 'BrakeMinSent' => '10', 'BrakeMinEvents' => '2',
            'BrakeHardBounceRate' => '5', 'BrakeCheckEvery' => '3', 'BrakeAlertUserIds' => array( '1' ), 'BrakeAlertCreator' => 'enabled' );
        CjwNewsletterEditorRecipients::$lookup = array(
            'user' => function ( $id ) { return in_array( $id, array( 1, 2 ), true ) ? true : null; },
            'policy' => function () { return true; },
            'members' => function () { return array(); },
            'anonymous' => function () { return 10; },
        );
        CjwNewsletterEditorMail::$addressLookup = function ( $id ) { return 'editor' . $id . '@example.org'; };
        CjwNewsletterEditorMail::$sender = function ( $address, $subject, $text ) { $this->mails[] = array( $address, $subject, $text ); return true; };
        CjwNewsletterBrakeGuard::$db = $this->db;
        CjwNewsletterBrakeGuard::$now = 5000;
        CjwNewsletterBrakeGuard::$openLookup = function ( $sendId ) {
            foreach ( $this->rows as $row )
                if ( $row['edition_send_id'] === $sendId && $row['resumed'] === 0 )
                    return true;
            return false;
        };
        CjwNewsletterBrakeGuard::$recorder = function ( array $row ) { $this->rows[] = $row; };
        CjwNewsletterBrakeGuard::$alertMarker = function ( $sendId, $time ) {
            foreach ( $this->rows as $i => $row )
                if ( $row['edition_send_id'] === $sendId )
                    $this->rows[$i]['alerted'] = $time;
        };
        CjwNewsletterBrakeGuard::$renderer = function ( array $vars ) {
            $this->vars = $vars;
            return array( 'Send paused: ' . $vars['edition_name'], $vars['edition_name'] . ' / ' . $vars['list_name'] . ': ' . $vars['rate'] . '% of '
                . $vars['sent'] . ' mails, limit ' . $vars['threshold'] . '%, ' . $vars['resume_path'] );
        };
        CjwNewsletterBrakeGuard::$names = function ( $objectId ) { return $objectId === 31 ? 'Spring edition' : 'Customers'; };
        CjwNewsletterBrakeGuard::$logger = function ( $line ) { $this->log[] = $line; };
        CjwNewsletterBrakeGuard::reset();
    }

    protected function tearDown(): void
    {
        CjwNewsletterBrake::$settings = null;
        CjwNewsletterEditorRecipients::$lookup = null;
        CjwNewsletterEditorMail::$sender = null;
        CjwNewsletterEditorMail::$addressLookup = null;
        CjwNewsletterBrakeGuard::$db = CjwNewsletterBrakeGuard::$now = CjwNewsletterBrakeGuard::$openLookup = null;
        CjwNewsletterBrakeGuard::$recorder = CjwNewsletterBrakeGuard::$renderer = CjwNewsletterBrakeGuard::$names = null;
        CjwNewsletterBrakeGuard::$logger = CjwNewsletterBrakeGuard::$alertMarker = null;
        CjwNewsletterBrakeGuard::reset();
        CjwNewsletterNotifications::reset();
    }

    private static function send( $id = 7, $creator = 2 )
    {
        return new cjwNewsletterBrakeHooksSend( array( 'id' => $id, 'creator_id' => $creator, 'edition_contentobject_id' => 31,
            'list_contentobject_id' => 32 ) );
    }

    /** Items of send 7: $sent mails out, of which $hard bounced hard. */
    private function items( $sent, $hard, $send = 7 )
    {
        for ( $i = 0; $i < $sent; $i++ )
            $this->db->insert( 'cjwnl_edition_send_item', array( 'edition_send_id' => $send, 'status' => 1,
                'bounce_kind' => $i < $hard ? 'hard' : '', 'processed' => 1000 + $i ) );
    }

    public function testBrakeOffAllowsAndTouchesNothing()
    {
        CjwNewsletterBrake::$settings = array();
        CjwNewsletterBrakeGuard::$db = null;
        CjwNewsletterBrakeGuard::$openLookup = function () { $this->fail( 'the database was asked' ); };
        $this->assertTrue( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        for ( $i = 0; $i < 10; $i++ )
            $this->assertFalse( CjwNewsletterBrakeGuard::itemBeforeSend( self::send() ) );
        $this->assertSame( array(), $this->rows );
    }

    public function testAPausedSendWaits()
    {
        $this->rows[] = array( 'edition_send_id' => 7, 'resumed' => 0 );
        $this->assertFalse( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        $this->assertCount( 1, $this->rows );
        $this->assertSame( array(), $this->mails );
    }

    public function testBelowTheThresholdAllows()
    {
        $this->items( 20, 1 );
        $this->assertTrue( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        $this->assertSame( array(), $this->rows );
    }

    public function testATripRecordsOneRowAndOneAlert()
    {
        $this->items( 20, 4 );
        $this->assertFalse( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        $this->assertCount( 1, $this->rows );
        $row = $this->rows[0];
        $this->assertSame( 7, $row['edition_send_id'] );
        $this->assertSame( 'hard', $row['kind'] );
        $this->assertSame( '20.0', $row['rate_text'] );
        $this->assertSame( '5', $row['threshold_text'] );
        $this->assertSame( 20, $row['sent_count'] );
        $this->assertSame( 4, $row['event_count'] );
        $this->assertSame( 0, $row['window_start'] );
        $this->assertSame( 5000, $row['tripped'] );
        $this->assertSame( 5000, $row['alerted'] );
        $this->assertSame( 0, $row['resumed'] );
        // the configured user 1 and the creator 2
        $this->assertSame( array( 'editor1@example.org', 'editor2@example.org' ), array_column( $this->mails, 0 ) );
    }

    public function testAFailingStoreSendsNoAlert()
    {
        CjwNewsletterBrakeGuard::$recorder = function ( array $row ) { throw new RuntimeException( 'store failed' ); };
        $this->items( 20, 4 );
        try
        {
            CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() );
            $this->fail( 'the storing error has to surface' );
        }
        catch ( RuntimeException $e )
        {
            $this->assertSame( 'store failed', $e->getMessage() );
        }
        $this->assertSame( array(), $this->mails );
    }

    public function testASecondTripRecordsAndAlertsNothing()
    {
        $this->items( 20, 4 );
        CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() );
        $this->assertFalse( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        $this->assertCount( 1, $this->rows );
        $this->assertCount( 2, $this->mails );
    }

    public function testTheItemHookChecksEveryNthItemAndDefers()
    {
        $this->items( 20, 4 );
        $this->assertFalse( CjwNewsletterBrakeGuard::itemBeforeSend( self::send() ) );
        $this->assertFalse( CjwNewsletterBrakeGuard::itemBeforeSend( self::send() ) );
        $this->assertSame( array(), $this->rows );
        $this->assertTrue( CjwNewsletterBrakeGuard::itemBeforeSend( self::send() ) );
        $this->assertCount( 1, $this->rows );
        $this->assertCount( 2, $this->mails );
        // the pause stays: the next check sees the open row and records nothing
        $this->assertFalse( CjwNewsletterBrakeGuard::itemBeforeSend( self::send() ) );
        $this->assertFalse( CjwNewsletterBrakeGuard::itemBeforeSend( self::send() ) );
        $this->assertTrue( CjwNewsletterBrakeGuard::itemBeforeSend( self::send() ) );
        $this->assertCount( 1, $this->rows );
    }

    public function testTheCountersAreKeptPerSend()
    {
        $this->items( 20, 4, 8 );
        CjwNewsletterBrakeGuard::itemBeforeSend( self::send( 7 ) );
        CjwNewsletterBrakeGuard::itemBeforeSend( self::send( 7 ) );
        $this->assertFalse( CjwNewsletterBrakeGuard::itemBeforeSend( self::send( 8 ) ) );
        $this->assertSame( array(), $this->rows );
    }

    public function testTheWindowStartsAtTheLastResume()
    {
        $this->items( 20, 4 );
        $this->db->insert( 'cjwnl_send_brake', array( 'edition_send_id' => 7, 'resumed' => 3000 ) );
        // all items were processed before the resume: nothing is counted
        $this->assertTrue( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        $this->assertSame( array(), $this->rows );
    }

    public function testNoRecipientIsLoggedAndTheRowHasNoAlertTime()
    {
        CjwNewsletterBrake::$settings['BrakeAlertUserIds'] = array();
        CjwNewsletterBrake::$settings['BrakeAlertCreator'] = 'disabled';
        $this->items( 20, 4 );
        $this->assertFalse( CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() ) );
        $this->assertCount( 1, $this->rows );
        $this->assertSame( 0, $this->rows[0]['alerted'] );
        $this->assertSame( array(), $this->mails );
        $this->assertContains( 'brake: no alert recipient for send 7', $this->log );
    }

    public function testTheAlertNamesEditionListRateAndLinkButNoAddress()
    {
        $this->items( 20, 4 );
        CjwNewsletterBrakeGuard::sendProcessAllowed( self::send() );
        $this->assertSame( 'Spring edition', $this->vars['edition_name'] );
        $this->assertSame( 'Customers', $this->vars['list_name'] );
        $this->assertSame( '20.0', $this->vars['rate'] );
        $this->assertSame( 20, $this->vars['sent'] );
        $this->assertSame( 'newsletter/throttle', $this->vars['resume_path'] );
        foreach ( $this->vars as $value )
            $this->assertStringNotContainsString( '@', (string)$value );
        foreach ( $this->mails as $mail )
            $this->assertStringNotContainsString( '@', $mail[1] . $mail[2] );
    }

    public function testTheTemplateCarriesNoAddressAndNoCopyright()
    {
        $file = dirname( __DIR__ ) . '/design/standard/templates/newsletter/deliverability/mail/brake_alert.tpl';
        $this->assertFileExists( $file );
        $text = file_get_contents( $file );
        $this->assertStringNotContainsString( 'opyright', $text );
        foreach ( array( 'edition_name', 'list_name', 'rate', 'threshold', 'sent', 'resume_url' ) as $variable )
            $this->assertStringContainsString( '$' . $variable, $text );
        $this->assertStringNotContainsString( '@', preg_replace( '/\{\*.*?\*\}/s', '', $text ) );
    }

    public function testPausedSendsBecomeDashboardErrors()
    {
        $problems = CjwNewsletterBrake::problems( array(
            array( 'edition_send_id' => 7, 'kind' => 'hard', 'rate_text' => '20.0', 'sent_count' => 20, 'event_count' => 4 ),
            array( 'edition_send_id' => 9, 'kind' => 'complaint', 'rate_text' => '1.5', 'sent_count' => 400, 'event_count' => 6 ),
        ) );
        $this->assertCount( 2, $problems );
        $this->assertSame( 'error', $problems[0]['level'] );
        $this->assertSame( 'send_paused', $problems[0]['code'] );
        $this->assertSame( 'newsletter/throttle', $problems[0]['url'] );
        $this->assertStringContainsString( '7', $problems[0]['text'] );
        $this->assertStringContainsString( '20.0', $problems[0]['text'] );
        $this->assertStringContainsString( '9', $problems[1]['text'] );
        foreach ( $problems as $problem )
            $this->assertStringNotContainsString( '@', $problem['text'] );
        $this->assertSame( array(), CjwNewsletterBrake::problems( array() ) );
    }

    public function testTheThrottlePageHasThePausedSendsBlock()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
            $this->assertThrottleTemplate( $design );
    }

    private function assertThrottleTemplate( $design )
    {
        $text = file_get_contents( dirname( __DIR__ ) . '/design/' . $design . '/templates/newsletter/deliverability/throttle.tpl' );
        $this->assertStringContainsString( "'Paused sends'|i18n( 'cjw_newsletter/deliverability' )", $text );
        $this->assertStringContainsString( 'foreach $paused_sends', $text );
        $this->assertStringContainsString( 'name="ResumeSendButton"', $text );
        $this->assertStringContainsString( 'name="SendId"', $text );
        // a post form: the form token is added to every one of them
        $this->assertMatchesRegularExpression( '/<form[^>]*method="post"[^>]*>(?:(?!<\/form>).)*ResumeSendButton/s', $text );
        $this->assertStringNotContainsString( '@', preg_replace( '/\{\*.*?\*\}/s', '', $text ) );
    }

    public function testTheThrottleViewChecksThePolicyBeforeResuming()
    {
        $text = file_get_contents( dirname( __DIR__ ) . '/classes/runnable/views/newsletter/throttle.php' );
        $this->assertStringContainsString( "hasAccessTo( 'newsletter', 'deliverability' )", $text );
        $this->assertStringContainsString( 'ResumeSendButton', $text );
        $this->assertStringContainsString( 'CjwNewsletterBrake::resumeRequest(', $text );
    }

    public function testTheStatisticsReportListsThePauseRows()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
            $this->assertReportTemplate( $design );
    }

    private function assertReportTemplate( $design )
    {
        $text = file_get_contents( dirname( __DIR__ ) . '/design/' . $design . '/templates/newsletter/statistics/report.tpl' );
        $this->assertStringContainsString( '$r.brakes', $text );
        $this->assertStringContainsString( "'Sending paused'|i18n(", $text );
        $this->assertStringNotContainsString( '@', preg_replace( '/\{\*.*?\*\}/s', '', $text ) );
    }
}

class cjwNewsletterBrakeHooksSend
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
