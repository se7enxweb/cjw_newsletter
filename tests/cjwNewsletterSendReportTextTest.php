<?php
/**
 * The text of the send report mail. No kernel, no database server:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSendReportTextTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/statistics/cjwnewslettersendreport.php';

class cjwNewsletterSendReportTextTest extends TestCase
{
    const URL = 'https://admin.example.org/newsletter/statistics/send/12?token=a@b';

    // The kernel-free stand-in for ezpI18n::tr(): the source text with the %name parameters substituted.
    private function tr()
    {
        return function ( $source, $params ) {
            return strtr( $source, (array)$params );
        };
    }

    // tracking_mode: 0 off, 1 anonymous, 2 person
    private function report( $mode, array $o = array() )
    {
        return $o + array(
            'edition' => array( 'name' => 'Autumn news', 'node_id' => 77 ),
            'list' => array( 'name' => 'Customers', 'node_id' => 70 ),
            'finished' => 1700000000,
            'tracking_mode' => $mode,
            'sent' => 1000, 'delivered' => 980, 'bounced' => 20, 'bounce_rate' => 2.0,
            'unsubscribes' => 4, 'unsubscribe_rate' => 0.4,
            'opens' => 300, 'unique_opens' => 210, 'clicks' => 80, 'unique_clicks' => 55,
            'open_rate' => 21.4, 'click_rate' => 5.6,
            'links' => array(),
        );
    }

    private function link( $url, $clicks )
    {
        return array( 'id' => 1, 'url' => $url, 'position' => 1, 'clicks' => $clicks, 'unique_clicks' => 0 );
    }

    private function text( array $report, $topLinks = 5 )
    {
        return CjwNewsletterSendReport::text( $report, self::URL, $this->tr(), $topLinks );
    }

    public function testSubjectNamesEditionAndList()
    {
        $r = $this->text( $this->report( 0 ) );
        $this->assertSame( 'Report: Autumn news (Customers)', $r['subject'] );
        $this->assertStringContainsString( 'Autumn news', $r['text'] );
        $this->assertStringContainsString( 'Customers', $r['text'] );
        $this->assertStringContainsString( date( 'Y-m-d H:i', 1700000000 ), $r['text'] );
        $this->assertStringContainsString( 'can still change', $r['text'] );
    }

    public function testAnonymousTrackingShowsTotalsAndConsentSentence()
    {
        $r = $this->text( $this->report( 1 ) );
        $t = $r['text'];
        $this->assertStringContainsString( 'Sent: 1000', $t );
        $this->assertStringContainsString( 'Bounced: 20 (2.0%)', $t );
        $this->assertStringContainsString( 'Opens: 300', $t );
        $this->assertStringContainsString( 'Clicks: 80', $t );
        $this->assertStringContainsString( 'Unique opens and clicks are counted only for subscribers who agreed to statistics.', $t );
        $this->assertStringNotContainsString( 'Unique opens:', $t );
        $this->assertStringNotContainsString( 'were not counted', $t );
    }

    public function testNoTrackingSaysNotCountedAndHasNoOpenNumbers()
    {
        $t = $this->text( $this->report( 0 ) )['text'];
        $this->assertStringContainsString( 'Sent: 1000', $t );
        $this->assertStringContainsString( 'Delivered: 980', $t );
        $this->assertStringContainsString( 'Bounced: 20 (2.0%)', $t );
        $this->assertStringContainsString( 'Unsubscribes since the send: 4 (0.4%)', $t );
        $this->assertStringContainsString( 'Opens and clicks were not counted for this send.', $t );
        $this->assertStringNotContainsString( 'Opens:', $t );
        $this->assertStringNotContainsString( 'Clicks:', $t );
        $this->assertStringNotContainsString( '300', $t );
        $this->assertStringNotContainsString( 'Top links', $t );
    }

    public function testPersonModeShowsUniqueFiguresWithRates()
    {
        $t = $this->text( $this->report( 2 ) )['text'];
        $this->assertStringContainsString( 'Unique opens: 210 (21.4%)', $t );
        $this->assertStringContainsString( 'Unique clicks: 55 (5.6%)', $t );
        $this->assertStringNotContainsString( 'agreed to statistics', $t );
    }

    public function testTextEndsWithTheReportLink()
    {
        $t = $this->text( $this->report( 1 ) )['text'];
        $this->assertStringEndsWith( 'Report: ' . self::URL, rtrim( $t ) );
    }

    public function testNoPersonalDataInSubjectOrText()
    {
        $report = $this->report( 2, array( 'links' => array( $this->link( 'https://example.net/page', 9 ) ) ) );
        $r = $this->text( $report );
        $all = $r['subject'] . "\n" . str_replace( self::URL, '', $r['text'] );
        $this->assertStringNotContainsString( '@', $all );
    }

    public function testTopLinksLimitAndOnlyClickedLinks()
    {
        $links = array();
        for ( $i = 1; $i <= 7; $i++ )
            $links[] = $this->link( 'https://example.net/p' . $i, 100 - $i );
        $links[] = $this->link( 'https://example.net/unclicked', 0 );
        $t = $this->text( $this->report( 1, array( 'links' => $links ) ), 3 )['text'];
        $this->assertStringContainsString( 'Top links', $t );
        $this->assertStringContainsString( 'https://example.net/p1', $t );
        $this->assertStringContainsString( 'https://example.net/p3', $t );
        $this->assertStringNotContainsString( 'https://example.net/p4', $t );

        $t = $this->text( $this->report( 1, array( 'links' => array( $this->link( 'https://example.net/zero', 0 ) ) ) ) )['text'];
        $this->assertStringNotContainsString( 'Top links', $t );
        $this->assertStringNotContainsString( 'zero', $t );
    }

    public function testTopLinksZeroLeavesOutTheSection()
    {
        $report = $this->report( 1, array( 'links' => array( $this->link( 'https://example.net/a', 5 ) ) ) );
        $t = $this->text( $report, 0 )['text'];
        $this->assertStringNotContainsString( 'Top links', $t );
        $this->assertStringNotContainsString( 'https://example.net/a', $t );
    }

    public function testLongUrlIsShortenedWithOneEllipsis()
    {
        $long = 'https://example.net/' . str_repeat( 'ä', 150 );
        $report = $this->report( 1, array( 'links' => array( $this->link( $long, 5 ) ) ) );
        $t = $this->text( $report )['text'];
        $shortened = 'https://example.net/' . str_repeat( 'ä', 79 ) . '…';
        $this->assertSame( 100, mb_strlen( $shortened ) );
        $this->assertStringContainsString( $shortened, $t );
        $this->assertStringNotContainsString( str_repeat( 'ä', 80 ), $t );

        $exact = 'https://example.net/' . str_repeat( 'b', 80 );
        $report = $this->report( 1, array( 'links' => array( $this->link( $exact, 5 ) ) ) );
        $this->assertStringContainsString( $exact, $this->text( $report )['text'] );
    }
}
