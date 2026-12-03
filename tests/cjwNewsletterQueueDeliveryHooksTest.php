<?php
/**
 * The extension point handler of the queue delivery: a send from the send form, a scheduled send, a subscriber who
 * enters a welcome series whose first step is due at once, and a created queue are handed to the job queue; nothing
 * happens when the queue delivery is not in effect or inside an import, and a refusing queue never breaks the
 * request. Kernel-free, with the test queue:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterQueueDeliveryHooksTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures/queue/cjwNewsletterFakeQueue.php';
require_once dirname( __DIR__ ) . '/classes/queue/cjwnewsletterqueuedelivery.php';
require_once dirname( __DIR__ ) . '/classes/queue/cjwnewsletterqueuedeliveryhooks.php';

class cjwNewsletterQueueDeliveryHooksTest extends TestCase
{
    const NOW = 1764504030; // 2026-11-30 12:00:30 UTC

    /** @var cjwNewsletterFakeQueue */
    private $queue;
    private $lines = array();

    protected function setUp(): void
    {
        CjwNewsletterQueueDelivery::reset();
        CjwNewsletterQueueDelivery::$settings = array( 'QueueDelivery' => 'enabled' );
        CjwNewsletterQueueDelivery::$activeExtensions = array( 'expqueue' );
        CjwNewsletterQueueDelivery::$installed = true;
        CjwNewsletterQueueDelivery::$now = self::NOW;
        CjwNewsletterQueueDelivery::$queue = $this->queue = new cjwNewsletterFakeQueue();
        $this->lines = array();
        CjwNewsletterQueueDelivery::$logger = function ( $message ) { $this->lines[] = $message; };
        // the first step of the series of list 347 is due at once, list 348 waits two days, list 349 has none
        CjwNewsletterQueueDeliveryHooks::$firstStepDelay = function ( $listId ) {
            $delays = array( 347 => 0, 348 => 2 );
            return isset( $delays[$listId] ) ? $delays[$listId] : null;
        };
        CjwNewsletterQueueDeliveryHooks::$unknownCount = function () { return 4; };
    }

    protected function tearDown(): void
    {
        CjwNewsletterQueueDelivery::reset();
        CjwNewsletterQueueDeliveryHooks::$firstStepDelay = null;
        CjwNewsletterQueueDeliveryHooks::$unknownCount = null;
    }

    private function subscription( $listId, $status = 2 )
    {
        return new cjwNewsletterFakeSend( array( 'id' => 5, 'list_contentobject_id' => $listId, 'status' => $status, 'newsletter_user_id' => 41 ) );
    }

    public function testSendNowQueuesTheCreation()
    {
        CjwNewsletterQueueDeliveryHooks::sendFormStored( new cjwNewsletterFakeSend( array( 'status' => 0 ) ), null, null );
        $jobs = $this->queue->ofType( 'cjw_newsletter.queue_create' );
        $this->assertCount( 1, $jobs );
        $this->assertArrayNotHasKey( 'not_before', $jobs[0]['options'] );
        $this->assertSame( 'editorial', $jobs[0]['options']['class'] );
        $this->assertSame( array( 'reason' => 'send' ), $jobs[0]['payload'] );
    }

    public function testScheduledSendWaitsForItsTime()
    {
        $at = 1764525600; // 18:00:00
        CjwNewsletterQueueDeliveryHooks::sendFormStored( new cjwNewsletterFakeSend( array( 'status' => 4, 'mailqueue_process_scheduled' => $at ) ), null, null );
        $jobs = $this->queue->ofType( 'cjw_newsletter.queue_create' );
        $this->assertCount( 1, $jobs );
        $this->assertSame( $at, $jobs[0]['options']['not_before'] );
        $this->assertSame( 'cjwnl-create:at:' . $at, $jobs[0]['options']['idempotency_key'] );
    }

    public function testScheduledSendInThePastIsASendNow()
    {
        CjwNewsletterQueueDeliveryHooks::sendFormStored( new cjwNewsletterFakeSend( array( 'status' => 4, 'mailqueue_process_scheduled' => self::NOW - 10 ) ), null, null );
        $jobs = $this->queue->ofType( 'cjw_newsletter.queue_create' );
        $this->assertCount( 1, $jobs );
        $this->assertArrayNotHasKey( 'not_before', $jobs[0]['options'] );
    }

    public function testOtherSendStatesQueueNothing()
    {
        CjwNewsletterQueueDeliveryHooks::sendFormStored( new cjwNewsletterFakeSend( array( 'status' => 9 ) ), null, null );
        $this->assertCount( 0, $this->queue->enqueued );
    }

    public function testSeriesStepDueAtEntry()
    {
        CjwNewsletterQueueDeliveryHooks::subscriptionStatusChanged( $this->subscription( 347 ), 1, false );
        $jobs = $this->queue->ofType( 'cjw_newsletter.queue_create' );
        $this->assertCount( 1, $jobs );
        // the creation of the minute runs at the start of the next minute, after every approval of the minute
        $this->assertSame( 1764504060, $jobs[0]['options']['not_before'] );
        $this->assertSame( 'cjwnl-create:29408400', $jobs[0]['options']['idempotency_key'] );
        $this->assertSame( array( 'reason' => 'series' ), $jobs[0]['payload'] );
    }

    public function testSeriesStepWithADelayQueuesNothing()
    {
        CjwNewsletterQueueDeliveryHooks::subscriptionStatusChanged( $this->subscription( 348 ), 1, false );
        CjwNewsletterQueueDeliveryHooks::subscriptionStatusChanged( $this->subscription( 349 ), 1, false );
        $this->assertCount( 0, $this->queue->enqueued );
    }

    public function testNoEntryQueuesNothing()
    {
        CjwNewsletterQueueDeliveryHooks::subscriptionStatusChanged( $this->subscription( 347, 2 ), 2, false );
        CjwNewsletterQueueDeliveryHooks::subscriptionStatusChanged( $this->subscription( 347, 1 ), 0, false );
        $this->assertCount( 0, $this->queue->enqueued );
    }

    public function testBulkQueuesNothing()
    {
        CjwNewsletterQueueDeliveryHooks::subscriptionStatusChanged( $this->subscription( 347 ), 1, true );
        $this->assertCount( 0, $this->queue->enqueued );
    }

    public function testFiftyApprovalsInAMinuteShareOneKey()
    {
        for ( $i = 0; $i < 50; $i++ )
        {
            CjwNewsletterQueueDelivery::$now = 1764504000 + $i;
            CjwNewsletterQueueDeliveryHooks::subscriptionStatusChanged( $this->subscription( 347 ), 1, false );
        }
        $keys = array_unique( array_column( array_column( $this->queue->ofType( 'cjw_newsletter.queue_create' ), 'options' ), 'idempotency_key' ) );
        $this->assertCount( 1, $keys, 'expqueue returns the waiting job for the same key' );
    }

    public function testCreatedQueueGetsItsDeliveryJob()
    {
        CjwNewsletterQueueDeliveryHooks::sendQueueCreated( new cjwNewsletterFakeSend( array( 'id' => 12 ) ), false );
        $jobs = $this->queue->ofType( 'cjw_newsletter.deliver_send' );
        $this->assertCount( 1, $jobs );
        $this->assertSame( 'cjw_newsletter:send:12', $jobs[0]['options']['external_ref'] );
    }

    public function testNotInEffectDoesNothing()
    {
        CjwNewsletterQueueDelivery::$activeExtensions = array();
        CjwNewsletterQueueDeliveryHooks::sendFormStored( new cjwNewsletterFakeSend( array( 'status' => 0 ) ), null, null );
        CjwNewsletterQueueDeliveryHooks::subscriptionStatusChanged( $this->subscription( 347 ), 1, false );
        CjwNewsletterQueueDeliveryHooks::sendQueueCreated( new cjwNewsletterFakeSend( array( 'id' => 12 ) ), false );
        $this->assertCount( 0, $this->queue->enqueued );
    }

    public function testARefusingQueueNeverBreaksTheRequest()
    {
        $this->queue->refuse = 'quota reached: the site has 1000 jobs waiting';
        CjwNewsletterQueueDeliveryHooks::sendFormStored( new cjwNewsletterFakeSend( array( 'status' => 0 ) ), null, null );
        CjwNewsletterQueueDeliveryHooks::subscriptionStatusChanged( $this->subscription( 347 ), 1, false );
        CjwNewsletterQueueDeliveryHooks::sendQueueCreated( new cjwNewsletterFakeSend( array( 'id' => 12 ) ), false );
        $this->assertCount( 3, $this->lines );
        foreach ( $this->lines as $line )
            $this->assertStringContainsString( 'quota reached', $line );
    }

    public function testDashboardSummary()
    {
        CjwNewsletterQueueDelivery::$activeExtensions = array();
        $summary = CjwNewsletterQueueDeliveryHooks::dashboardSummary( array() );
        $this->assertTrue( $summary['switched_on'] );
        $this->assertFalse( $summary['in_effect'] );
        $this->assertSame( 'not_active', $summary['reason'] );
        CjwNewsletterQueueDelivery::$activeExtensions = array( 'expqueue' );
        CjwNewsletterQueueDelivery::ensureDelivery( new cjwNewsletterFakeSend( array( 'id' => 3 ) ) );
        $summary = CjwNewsletterQueueDeliveryHooks::dashboardSummary( array() );
        $this->assertTrue( $summary['in_effect'] );
        $this->assertSame( array( 'ready' => 1 ), $summary['jobs'] );
        $this->assertSame( 4, $summary['unknown'] );
    }
}
