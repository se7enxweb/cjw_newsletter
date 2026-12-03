<?php
/**
 * The figures of a send from its item counts, and when a send is complete: items being sent (claimed by a batch) and
 * items of unknown outcome are counted on their own, and a send without them gives the figures it always gave.
 * Kernel-free (the counts are passed in):
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSendStatisticTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/cjwnewslettereditionsend.php';

class cjwNewsletterSendStatisticTest extends TestCase
{
    public function testFiguresWithoutTheNewStatesAreUnchanged()
    {
        // 10 items: 4 new, 3 sent, 3 aborted, 1 of them bounced
        $s = CjwNewsletterEditionSend::statisticFrom( 10, 4, 3, 0, 0, 1 );
        $this->assertSame( 10, $s['items_count'] );
        $this->assertSame( 4, $s['items_not_send'] );
        $this->assertSame( 3, $s['items_send'] );
        $this->assertSame( 3, $s['items_abort'] );
        $this->assertSame( 30.0, (float)$s['items_send_in_percent'] );
        $this->assertSame( 1, $s['items_bounced'] );
        $this->assertSame( 0, $s['items_sending'] );
        $this->assertSame( 0, $s['items_unknown'] );
        $this->assertFalse( CjwNewsletterEditionSend::completeFrom( $s ) );
        $this->assertTrue( CjwNewsletterEditionSend::completeFrom( CjwNewsletterEditionSend::statisticFrom( 10, 0, 7, 0, 0, 0 ) ) );
    }

    public function testSendingAndUnknownAreNotAborted()
    {
        // 10 items: 3 sent, 2 being sent, 1 unknown, 4 new
        $s = CjwNewsletterEditionSend::statisticFrom( 10, 4, 3, 2, 1, 0 );
        $this->assertSame( 0, $s['items_abort'] );
        $this->assertSame( 2, $s['items_sending'] );
        $this->assertSame( 1, $s['items_unknown'] );
    }

    public function testComplete()
    {
        $this->assertFalse( CjwNewsletterEditionSend::completeFrom( CjwNewsletterEditionSend::statisticFrom( 10, 0, 8, 1, 1, 0 ) ), 'one item is still being sent' );
        $this->assertFalse( CjwNewsletterEditionSend::completeFrom( CjwNewsletterEditionSend::statisticFrom( 10, 1, 8, 0, 1, 0 ) ), 'one item is new' );
        $this->assertTrue( CjwNewsletterEditionSend::completeFrom( CjwNewsletterEditionSend::statisticFrom( 10, 0, 8, 0, 1, 0 ) ), 'sent, aborted and unknown only' );
        $this->assertTrue( CjwNewsletterEditionSend::completeFrom( CjwNewsletterEditionSend::statisticFrom( 0, 0, 0, 0, 0, 0 ) ), 'no items' );
    }

    public function testItemStates()
    {
        $this->assertSame( 2, CjwNewsletterEditionSendItem::STATUS_SENDING );
        $this->assertSame( 3, CjwNewsletterEditionSendItem::STATUS_UNKNOWN );
    }
}
