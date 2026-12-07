<?php
/**
 * The brake rules: settings, the counts of a send in a window, the decision. No kernel, no database server:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterBrakeTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/segments/cjwnewslettersegmentdb.php';
require_once dirname( __DIR__ ) . '/classes/deliverability/cjwnewsletterbrake.php';
require_once __DIR__ . '/fixtures/segments/cjwnewslettersegmentsqlitedb.php';

class cjwNewsletterBrakeTest extends TestCase
{
    protected function tearDown(): void
    {
        CjwNewsletterBrake::$settings = null;
    }

    private static function on( array $override = array() )
    {
        CjwNewsletterBrake::$settings = $override + array( 'Brake' => 'enabled' );
        return CjwNewsletterBrake::settings();
    }

    private static function item( CjwNewsletterSegmentSqliteDb $db, $status, $kind, $processed, $send = 7 )
    {
        $db->insert( 'cjwnl_edition_send_item', array( 'edition_send_id' => $send, 'status' => $status,
            'bounce_kind' => $kind, 'processed' => $processed ) );
    }

    public function testDefaults()
    {
        CjwNewsletterBrake::$settings = array();
        $s = CjwNewsletterBrake::settings();
        $this->assertFalse( $s['enabled'] );
        $this->assertSame( 200, $s['minSent'] );
        $this->assertSame( 2, $s['minEvents'] );
        $this->assertEquals( 5, $s['hardRate'] );
        $this->assertEquals( 0.3, $s['complaintRate'] );
        $this->assertSame( 50, $s['checkEvery'] );
        $this->assertSame( array(), $s['alertUserIds'] );
        $this->assertTrue( $s['alertCreator'] );
    }

    public function testConfiguredValues()
    {
        $s = self::on( array( 'BrakeHardBounceRate' => '2.5', 'BrakeMinSent' => '100', 'BrakeAlertUserIds' => array( '14', 'x', '14', '-3' ),
            'BrakeAlertGroupIds' => array( '12' ), 'BrakeAlertCreator' => 'disabled' ) );
        $this->assertTrue( $s['enabled'] );
        $this->assertEquals( 2.5, $s['hardRate'] );
        $this->assertSame( 100, $s['minSent'] );
        $this->assertSame( array( 14 ), $s['alertUserIds'] );
        $this->assertSame( array( 12 ), $s['alertGroupIds'] );
        $this->assertFalse( $s['alertCreator'] );
    }

    public function testInvalidNumbersFallBackToTheDefaults()
    {
        $s = self::on( array( 'BrakeMinSent' => 'many', 'BrakeMinEvents' => '-1', 'BrakeHardBounceRate' => '-5',
            'BrakeComplaintRate' => 'x', 'BrakeCheckEvery' => '0' ) );
        $this->assertSame( 200, $s['minSent'] );
        $this->assertSame( 2, $s['minEvents'] );
        $this->assertEquals( 5, $s['hardRate'] );
        $this->assertEquals( 0.3, $s['complaintRate'] );
        $this->assertSame( 1, $s['checkEvery'] );
    }

    public function testBrakeOff()
    {
        CjwNewsletterBrake::$settings = array();
        $this->assertNull( CjwNewsletterBrake::evaluate( array( 'sent' => 200, 'hard' => 30, 'complaint' => 0 ), CjwNewsletterBrake::settings() ) );
    }

    public function testHardBouncesOverTheThreshold()
    {
        $r = CjwNewsletterBrake::evaluate( array( 'sent' => 200, 'hard' => 12, 'complaint' => 0 ), self::on() );
        $this->assertSame( 'hard', $r['kind'] );
        $this->assertSame( '6.0', $r['rate'] );
        $this->assertEquals( 5, $r['threshold'] );
        $this->assertSame( 200, $r['sent'] );
        $this->assertSame( 12, $r['events'] );
    }

    public function testComplaintsOverTheThreshold()
    {
        $r = CjwNewsletterBrake::evaluate( array( 'sent' => 400, 'hard' => 0, 'complaint' => 2 ), self::on() );
        $this->assertSame( 'complaint', $r['kind'] );
        $this->assertSame( '0.5', $r['rate'] );
        $this->assertEquals( 0.3, $r['threshold'] );
    }

    public function testHardIsCheckedFirst()
    {
        $r = CjwNewsletterBrake::evaluate( array( 'sent' => 200, 'hard' => 12, 'complaint' => 5 ), self::on() );
        $this->assertSame( 'hard', $r['kind'] );
    }

    public function testTooFewMailsYet()
    {
        $this->assertNull( CjwNewsletterBrake::evaluate( array( 'sent' => 50, 'hard' => 5, 'complaint' => 0 ), self::on() ) );
    }

    public function testSoftBouncesOnly()
    {
        $this->assertNull( CjwNewsletterBrake::evaluate( array( 'sent' => 200, 'hard' => 0, 'complaint' => 0 ), self::on() ) );
    }

    public function testASingleComplaint()
    {
        $this->assertNull( CjwNewsletterBrake::evaluate( array( 'sent' => 250, 'hard' => 0, 'complaint' => 1 ), self::on() ) );
    }

    public function testTheRateMustExceedTheThreshold()
    {
        $this->assertNull( CjwNewsletterBrake::evaluate( array( 'sent' => 200, 'hard' => 10, 'complaint' => 0 ), self::on() ) );
    }

    public function testAThresholdOfZeroSwitchesThatKindOff()
    {
        $s = self::on( array( 'BrakeHardBounceRate' => '0' ) );
        $this->assertNull( CjwNewsletterBrake::evaluate( array( 'sent' => 200, 'hard' => 100, 'complaint' => 0 ), $s ) );
        $r = CjwNewsletterBrake::evaluate( array( 'sent' => 400, 'hard' => 100, 'complaint' => 2 ), $s );
        $this->assertSame( 'complaint', $r['kind'] );
    }

    public function testCountsIncludeMailsRefusedAtOnce()
    {
        $db = new CjwNewsletterSegmentSqliteDb();
        self::item( $db, 1, '', 100 );
        self::item( $db, 1, 'hard', 100 );
        self::item( $db, 1, 'complaint', 100 );
        self::item( $db, 1, 'soft', 100 );
        self::item( $db, 9, 'hard', 100 );   // refused at once
        self::item( $db, 0, '', 0 );         // still queued
        self::item( $db, 9, '', 100 );       // failed without a bounce kind
        self::item( $db, 1, 'hard', 100, 8 ); // another send
        $this->assertSame( array( 'sent' => 5, 'hard' => 2, 'complaint' => 1 ), CjwNewsletterBrake::counts( $db, 7, 0 ) );
    }

    public function testCountsOfASendWithoutItems()
    {
        $this->assertSame( array( 'sent' => 0, 'hard' => 0, 'complaint' => 0 ), CjwNewsletterBrake::counts( new CjwNewsletterSegmentSqliteDb(), 7, 0 ) );
    }

    public function testOldBouncesAfterAResume()
    {
        $db = new CjwNewsletterSegmentSqliteDb();
        $this->assertSame( 0, CjwNewsletterBrake::windowStart( $db, 7 ) );
        $db->insert( 'cjwnl_send_brake', array( 'edition_send_id' => 7, 'kind' => 'hard', 'tripped' => 100, 'resumed' => 500 ) );
        $db->insert( 'cjwnl_send_brake', array( 'edition_send_id' => 7, 'kind' => 'hard', 'tripped' => 900, 'resumed' => 0 ) );
        $db->insert( 'cjwnl_send_brake', array( 'edition_send_id' => 8, 'kind' => 'hard', 'tripped' => 100, 'resumed' => 800 ) );
        $this->assertSame( 500, CjwNewsletterBrake::windowStart( $db, 7 ) );

        self::item( $db, 1, 'hard', 400 );  // sent before the resume, bounced after it
        self::item( $db, 1, 'hard', 499 );
        self::item( $db, 1, '', 500 );
        self::item( $db, 1, 'hard', 600 );
        $this->assertSame( array( 'sent' => 2, 'hard' => 1, 'complaint' => 0 ),
            CjwNewsletterBrake::counts( $db, 7, CjwNewsletterBrake::windowStart( $db, 7 ) ) );
    }
}
