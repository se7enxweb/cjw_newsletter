<?php
/**
 * What the cron part that sends the queue does for one open send while the queue delivery is in effect: stale claims
 * become unknown, a send whose delivery job is dead waits for an administrator, else the send gets its job. Kernel-free,
 * with the test queue:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterQueueDispatchTest.php
 *
 * The runner itself in the three modes is covered by cjwNewsletterQueueDispatchLiveTest.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures/queue/cjwNewsletterFakeQueue.php';
require_once dirname( __DIR__ ) . '/classes/queue/cjwnewsletterqueuedelivery.php';

class cjwNewsletterQueueDispatchTest extends TestCase
{
    /** @var cjwNewsletterFakeQueue */
    private $queue;
    private $stale = array();

    protected function setUp(): void
    {
        CjwNewsletterQueueDelivery::reset();
        CjwNewsletterQueueDelivery::$settings = array( 'QueueDelivery' => 'enabled', 'ClaimTimeout' => '600' );
        CjwNewsletterQueueDelivery::$activeExtensions = array( 'expqueue' );
        CjwNewsletterQueueDelivery::$installed = true;
        CjwNewsletterQueueDelivery::$now = 1764500000;
        CjwNewsletterQueueDelivery::$queue = $this->queue = new cjwNewsletterFakeQueue();
        CjwNewsletterQueueDelivery::$logger = function ( $message ) {};
        $this->stale = array();
        CjwNewsletterQueueDelivery::$staleMarker = function ( $sendId, $now, $timeout ) {
            $this->stale[] = array( $sendId, $now, $timeout );
            return 0;
        };
    }

    protected function tearDown(): void
    {
        CjwNewsletterQueueDelivery::reset();
    }

    public function testOpenSendGetsItsJobOnce()
    {
        $send = new cjwNewsletterFakeSend( array( 'id' => 21 ) );
        $this->assertSame( 'queued', CjwNewsletterQueueDelivery::dispatch( $send, 1764500000 ) );
        $this->assertSame( 'active', CjwNewsletterQueueDelivery::dispatch( $send, 1764500060 ) );
        $this->assertCount( 1, $this->queue->ofType( 'cjw_newsletter.deliver_send' ) );
        $this->assertSame( array( array( 21, 1764500000, 600 ), array( 21, 1764500060, 600 ) ), $this->stale, 'stale claims are marked first, every time' );
    }

    public function testALostJobIsQueuedAgain()
    {
        $send = new cjwNewsletterFakeSend( array( 'id' => 21 ) );
        CjwNewsletterQueueDelivery::dispatch( $send, 1764500000 );
        $this->queue->jobs[0]['state'] = 'cancelled';
        $this->assertSame( 'queued', CjwNewsletterQueueDelivery::dispatch( $send, 1764500060 ) );
        $this->assertCount( 2, $this->queue->ofType( 'cjw_newsletter.deliver_send' ) );
    }

    public function testDeadJobWaitsForAnAdministrator()
    {
        $send = new cjwNewsletterFakeSend( array( 'id' => 21 ) );
        CjwNewsletterQueueDelivery::dispatch( $send, 1764500000 );
        $this->queue->jobs[0]['state'] = 'dead';
        $this->assertSame( 'dead', CjwNewsletterQueueDelivery::dispatch( $send, 1764500060 ) );
        $this->assertCount( 1, $this->queue->enqueued );
        // an administrator retries the dead job in the job queue: it is active again
        $this->queue->jobs[0]['state'] = 'ready';
        $this->assertSame( 'active', CjwNewsletterQueueDelivery::dispatch( $send, 1764500120 ) );
    }

    public function testARefusingQueueIsReported()
    {
        $this->queue->refuse = 'the queue is busy';
        $this->assertSame( 'failed', CjwNewsletterQueueDelivery::dispatch( new cjwNewsletterFakeSend( array( 'id' => 21 ) ), 1764500000 ) );
    }
}
