<?php
/**
 * When the delivery job of a send runs next, from the state of the send after a batch: done, a minute later when
 * held back, at once while items are due, else at the end of the pause, the start of the next throttle window, the
 * end of the pause between batches or the earliest retry. Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterDeliverDeferTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/queue/cjwnewsletterdeliveryschedule.php';

class cjwNewsletterDeliverDeferTest extends TestCase
{
    private static function at( $time )
    {
        return (int)gmmktime( (int)substr( $time, 0, 2 ), (int)substr( $time, 3, 2 ), (int)substr( $time, 6, 2 ), 11, 30, 2026 );
    }

    private static function next( array $state, $now )
    {
        return CjwNewsletterDeliverySchedule::nextRun( $state, self::at( $now ) );
    }

    public function testAbortedIsDone()
    {
        $this->assertNull( self::next( array( 'aborted' => true, 'due_now' => 10 ), '12:00:00' ) );
    }

    public function testCompleteIsDone()
    {
        $this->assertNull( self::next( array( 'complete' => true ), '12:00:00' ) );
    }

    public function testHeldWaitsAMinute()
    {
        $this->assertSame( 60, self::next( array( 'held' => true, 'due_now' => 10 ), '12:00:00' ) );
    }

    public function testDueNowRunsAtOnce()
    {
        $this->assertSame( 1, self::next( array( 'due_now' => 10 ), '12:00:00' ) );
    }

    public function testThrottledWaitsForTheNextWindow()
    {
        $this->assertSame( 30, self::next( array( 'due_now' => 10, 'throttled' => true, 'window_start_next' => self::at( '12:01:00' ) ), '12:00:30' ) );
    }

    public function testPausedTransportWaitsForTheEndOfThePause()
    {
        $this->assertSame( 300, self::next( array( 'due_now' => 10, 'paused_until' => self::at( '12:05:00' ) ), '12:00:00' ) );
    }

    public function testOnlyRetriesLeftWaitsForTheEarliest()
    {
        $this->assertSame( 1800, self::next( array( 'due_now' => 0, 'earliest_retry' => self::at( '14:30:00' ) ), '14:00:00' ) );
    }

    public function testPauseBetweenBatches()
    {
        $this->assertSame( 30, self::next( array( 'due_now' => 10, 'last_batch_finished' => self::at( '12:00:10' ), 'pause_between' => 60 ), '12:00:40' ) );
        $this->assertSame( 1, self::next( array( 'due_now' => 10, 'last_batch_finished' => self::at( '12:00:10' ), 'pause_between' => 60 ), '12:01:10' ) );
    }

    public function testTheEarliestBlockerWins()
    {
        $this->assertSame( 20, self::next( array( 'due_now' => 10, 'throttled' => true, 'window_start_next' => self::at( '12:01:00' ),
            'last_batch_finished' => self::at( '12:00:00' ), 'pause_between' => 60 ), '12:00:40' ) );
    }

    public function testItemsClaimedElsewhereAreWaitedFor()
    {
        $this->assertSame( 60, self::next( array( 'due_now' => 0, 'sending' => 3 ), '12:00:00' ) );
    }

    public function testNothingLeftIsDone()
    {
        $this->assertNull( self::next( array( 'due_now' => 0 ), '12:00:00' ) );
    }
}
