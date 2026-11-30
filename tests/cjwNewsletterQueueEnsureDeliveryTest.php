<?php
/**
 * One active delivery job per send: queued when the send has none, not again while one waits or runs, again after
 * the last one ended (a send reopened for a retry), never while the last one is dead. Kernel-free, with the test queue:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterQueueEnsureDeliveryTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures/queue/cjwNewsletterFakeQueue.php';
require_once dirname( __DIR__ ) . '/classes/queue/cjwnewsletterqueuedelivery.php';

class cjwNewsletterQueueEnsureDeliveryTest extends TestCase
{
    /** @var cjwNewsletterFakeQueue */
    private $queue;

    protected function setUp(): void
    {
        CjwNewsletterQueueDelivery::reset();
        CjwNewsletterQueueDelivery::$settings = array( 'QueueDelivery' => 'enabled' );
        CjwNewsletterQueueDelivery::$activeExtensions = array( 'expqueue' );
        CjwNewsletterQueueDelivery::$installed = true;
        CjwNewsletterQueueDelivery::$now = 1764500000;
        CjwNewsletterQueueDelivery::$queue = $this->queue = new cjwNewsletterFakeQueue();
        CjwNewsletterQueueDelivery::$logger = function ( $message ) {};
    }

    protected function tearDown(): void
    {
        CjwNewsletterQueueDelivery::reset();
    }

    public function testNoJobQueuesOne()
    {
        $uuid = CjwNewsletterQueueDelivery::ensureDelivery( new cjwNewsletterFakeSend( array( 'id' => 7 ) ) );
        $this->assertNotNull( $uuid );
        $this->assertCount( 1, $this->queue->enqueued );
        $job = $this->queue->enqueued[0];
        $this->assertSame( 'cjw_newsletter.deliver_send', $job['type'] );
        $this->assertSame( array( 'send_id' => 7 ), $job['payload'], 'ids only' );
        $this->assertSame( 'cjw_newsletter:send:7', $job['options']['external_ref'] );
        $this->assertSame( 'bulk', $job['options']['class'] );
        $this->assertSame( 'cjw_newsletter.file', $job['options']['resource'] );
        $this->assertSame( 'cjwnl-send:7:1764500000', $job['options']['idempotency_key'] );
        $this->assertSame( 1, $this->queue->locks, 'checked and queued under the dispatcher lock' );
    }

    public function testActiveJobQueuesNothing()
    {
        $send = new cjwNewsletterFakeSend( array( 'id' => 7 ) );
        CjwNewsletterQueueDelivery::ensureDelivery( $send );
        foreach ( array( 'ready', 'queued', 'running', 'retry', 'held' ) as $state )
        {
            $this->queue->jobs[0]['state'] = $state;
            $this->assertNull( CjwNewsletterQueueDelivery::ensureDelivery( $send ), $state );
        }
        $this->assertCount( 1, $this->queue->enqueued );
    }

    public function testDoneJobQueuesANewOneForAReopenedSend()
    {
        $send = new cjwNewsletterFakeSend( array( 'id' => 7 ) );
        CjwNewsletterQueueDelivery::ensureDelivery( $send );
        $this->queue->jobs[0]['state'] = 'done';
        CjwNewsletterQueueDelivery::$now += 3600;
        $this->assertNotNull( CjwNewsletterQueueDelivery::ensureDelivery( $send ) );
        $this->assertCount( 2, $this->queue->enqueued );
        $this->assertSame( 'cjwnl-send:7:1764503600', $this->queue->enqueued[1]['options']['idempotency_key'] );
    }

    public function testDeadJobQueuesNothing()
    {
        $send = new cjwNewsletterFakeSend( array( 'id' => 7 ) );
        CjwNewsletterQueueDelivery::ensureDelivery( $send );
        $this->queue->jobs[0]['state'] = 'dead';
        $this->assertNull( CjwNewsletterQueueDelivery::ensureDelivery( $send ) );
        $this->assertCount( 1, $this->queue->enqueued );
    }

    public function testSeriesStepSendIsInteractive()
    {
        CjwNewsletterQueueDelivery::ensureDelivery( new cjwNewsletterFakeSend( array( 'id' => 9, 'series_step_id' => 3, 'throttle_transport' => 'smtp' ) ) );
        $this->assertSame( 'interactive', $this->queue->enqueued[0]['options']['class'] );
        $this->assertSame( 'cjw_newsletter.smtp', $this->queue->enqueued[0]['options']['resource'] );
    }

    public function testClassesFollowTheSettings()
    {
        CjwNewsletterQueueDelivery::$settings = array( 'QueueDelivery' => 'enabled', 'EditionClass' => 'editorial' );
        CjwNewsletterQueueDelivery::ensureDelivery( new cjwNewsletterFakeSend( array( 'id' => 7 ) ) );
        $this->assertSame( 'editorial', $this->queue->enqueued[0]['options']['class'] );
    }

    public function testNotInEffectQueuesNothing()
    {
        CjwNewsletterQueueDelivery::$settings = array( 'QueueDelivery' => 'disabled' );
        $this->assertNull( CjwNewsletterQueueDelivery::ensureDelivery( new cjwNewsletterFakeSend( array( 'id' => 7 ) ) ) );
        $this->assertCount( 0, $this->queue->enqueued );
    }

    public function testARefusingQueueIsLoggedNotThrown()
    {
        $lines = array();
        CjwNewsletterQueueDelivery::$logger = function ( $message ) use ( &$lines ) { $lines[] = $message; };
        $this->queue->refuse = 'quota reached';
        $this->assertNull( CjwNewsletterQueueDelivery::ensureDelivery( new cjwNewsletterFakeSend( array( 'id' => 7 ) ) ) );
        $this->assertCount( 1, $lines );
        $this->assertStringContainsString( 'quota reached', $lines[0] );
    }
}
