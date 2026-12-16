<?php
/**
 * The settings of the send report and the query of the sends whose report is due. No kernel, no database server:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSendReportDueTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/segments/cjwnewslettersegmentdb.php';
require_once dirname( __DIR__ ) . '/classes/statistics/cjwnewslettersendreport.php';
require_once __DIR__ . '/fixtures/segments/cjwnewslettersegmentsqlitedb.php';

class cjwNewsletterSendReportDueTest extends TestCase
{
    const NOW = 1000000;

    private $db;

    protected function setUp(): void
    {
        $this->db = new CjwNewsletterSegmentSqliteDb();
    }

    private function send( $finishedAgo, array $o = array() )
    {
        return $this->db->addSend( $o + array( 'status' => 3, 'channel' => 'email', 'series_step_id' => 0,
            'test_group_id' => 0, 'report_sent' => 0, 'mailqueue_process_finished' => self::NOW - $finishedAgo ) );
    }

    private function due( $limit = 20 )
    {
        return CjwNewsletterSendReport::dueSendIds( $this->db, self::NOW, 24, 48, $limit );
    }

    public function testDueSendIsFound()
    {
        $id = $this->send( 25 * 3600 );
        $this->assertSame( array( $id ), $this->due() );
    }

    public function testNotYetDue()
    {
        $this->send( 10 * 3600 );
        $this->assertSame( array(), $this->due() );
    }

    public function testOldSendNeverDue()
    {
        $this->send( 30 * 86400 );
        $this->assertSame( array(), $this->due() );
    }

    public function testBoundaries()
    {
        $in = $this->send( 24 * 3600 );
        $this->send( 72 * 3600 );
        $this->assertSame( array( $in ), $this->due() );
    }

    public function testAbortedAndSmsAndSeriesAreLeftOut()
    {
        $this->send( 25 * 3600, array( 'status' => 9 ) );
        $this->send( 25 * 3600, array( 'channel' => 'sms' ) );
        $this->send( 25 * 3600, array( 'series_step_id' => 4 ) );
        $this->send( 25 * 3600, array( 'test_group_id' => 3 ) );
        $this->assertSame( array(), $this->due() );
    }

    public function testEmptyChannelCountsAsEmail()
    {
        $id = $this->send( 25 * 3600, array( 'channel' => '' ) );
        $this->assertSame( array( $id ), $this->due() );
    }

    public function testReportedIsLeftOut()
    {
        $this->send( 25 * 3600, array( 'report_sent' => 7 ) );
        $this->assertSame( array(), $this->due() );
    }

    public function testLimitOldestFirst()
    {
        $expected = array();
        for ( $i = 0; $i < 25; $i++ )
            $expected[] = $this->send( 71 * 3600 - $i * 60 );
        // later ids finished later (smaller "ago"), so the oldest are the first ids
        $expected = array_slice( $expected, 0, 20 );
        $ids = $this->due();
        $this->assertCount( 20, $ids );
        $this->assertSame( $expected, $ids );
    }

    public function testNormalizeSettings()
    {
        $s = CjwNewsletterSendReport::normalizeSettings( array( 'Report' => 'enabled', 'DelayHours' => '0',
            'WindowHours' => 'x', 'TopLinks' => '50' ) );
        $this->assertTrue( $s['report'] );
        $this->assertSame( 24, $s['delay_hours'] );
        $this->assertSame( 48, $s['window_hours'] );
        $this->assertSame( 5, $s['top_links'] );
    }
}
