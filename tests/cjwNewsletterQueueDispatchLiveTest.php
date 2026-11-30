<?php
/**
 * The cron part that sends the queue, in its three modes, on the real database with the file transport:
 *
 *  - queue delivery in effect: it sends nothing, still runs the hooks of the run (queueProcessBefore) and makes sure
 *    the open send has its delivery job;
 *  - switched on but not in effect (expqueue gone for this process): it sends, but only items no batch holds, and a
 *    claim older than the claim timeout becomes "unknown outcome";
 *  - switched off: the code path of 4.3 (no claims, no batch rows without the throttle).
 *
 * Live style (throwaway subscribers on example.invalid); skipped without an installation:
 *
 *   EXP_TEST_SITEACCESS=admin CJWNL_TEST_LIST_OBJECT_ID=<list> php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterQueueDispatchLiveTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once __DIR__ . '/fixtures/queue/cjwNewsletterQueueLiveTestCase.php';
require_once __DIR__ . '/fixtures/queue/cjwNewsletterFakeQueue.php';

/** Counts the runs of the hook every queue run calls first. */
class cjwNewsletterQueueDispatchLiveTestCounter
{
    static $runs = 0;

    static function queueProcessBefore( $cli )
    {
        self::$runs++;
    }
}

class cjwNewsletterQueueDispatchLiveTest extends cjwNewsletterQueueLiveTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->setIni( 'cjw_newsletter.ini', 'ThrottleSettings', 'Throttle', 'disabled' );
        $handlers = eZINI::instance( 'cjw_newsletter.ini' )->variable( 'ExtensionPointSettings', 'Handlers' );
        $this->setIni( 'cjw_newsletter.ini', 'ExtensionPointSettings', 'Handlers', array_merge( (array)$handlers, array( 'cjwNewsletterQueueDispatchLiveTestCounter' ) ) );
        cjwNewsletterQueueDispatchLiveTestCounter::$runs = 0;
    }

    private function mode( $switch, $inEffect )
    {
        CjwNewsletterQueueDelivery::$settings = array( 'QueueDelivery' => $switch );
        CjwNewsletterQueueDelivery::$activeExtensions = $inEffect ? array( 'cjw_newsletter', 'expqueue' ) : array( 'cjw_newsletter' );
        CjwNewsletterQueueDelivery::$installed = true;
        CjwNewsletterQueueDelivery::$queue = new cjwNewsletterFakeQueue();
        CjwNewsletterQueueDelivery::$logger = function ( $message ) {};
        return CjwNewsletterQueueDelivery::$queue;
    }

    public function testInEffectTheCronSendsNothingAndQueuesTheJob()
    {
        $queue = $this->mode( 'enabled', true );
        $send = $this->queuedSend( $this->subscribers( 2, 'qe' ) );
        $sendId = (int)$send->attribute( 'id' );
        // the queue-create run already handed the send to the queue (sendQueueCreated)
        $this->assertCount( 1, array_filter( $queue->ofType( 'cjw_newsletter.deliver_send' ), function ( $j ) use ( $sendId ) { return $j['payload']['send_id'] === $sendId; } ) );

        $totals = $this->runUnlocked( 'queueProcess' );
        $this->assertTrue( $totals['ok'] );
        $this->assertSame( 0, $totals['sent'] );
        $this->assertCount( 0, $this->outbox(), 'no mail from the cron' );
        $this->assertSame( 1, cjwNewsletterQueueDispatchLiveTestCounter::$runs, 'the hooks of the run still run' );
        $this->assertCount( 2, $this->items( $send, CjwNewsletterEditionSendItem::STATUS_NEW ) );
        $this->assertCount( 1, array_filter( $queue->ofType( 'cjw_newsletter.deliver_send' ), function ( $j ) use ( $sendId ) { return $j['payload']['send_id'] === $sendId; } ),
            'the job is active: no second one' );

        // the job was lost: the cron queues it again; it died: the cron leaves the send to an administrator
        foreach ( $queue->jobs as $i => $job )
            $queue->jobs[$i]['state'] = 'cancelled';
        $this->runUnlocked( 'queueProcess' );
        $this->assertCount( 2, array_filter( $queue->ofType( 'cjw_newsletter.deliver_send' ), function ( $j ) use ( $sendId ) { return $j['payload']['send_id'] === $sendId; } ) );
        foreach ( $queue->jobs as $i => $job )
            $queue->jobs[$i]['state'] = 'dead';
        $this->runUnlocked( 'queueProcess' );
        $this->assertCount( 2, array_filter( $queue->ofType( 'cjw_newsletter.deliver_send' ), function ( $j ) use ( $sendId ) { return $j['payload']['send_id'] === $sendId; } ) );
        $this->assertCount( 0, $this->outbox() );
    }

    public function testSwitchedOnButNotInEffectSendsWithClaims()
    {
        $this->mode( 'enabled', false );
        $send = $this->queuedSend( $this->subscribers( 4, 'qf' ) );
        $sendId = (int)$send->attribute( 'id' );
        // a worker elsewhere holds one item, another worker died holding one long ago
        $held = CjwNewsletterDeliverability::claimItems( $sendId, $this->newBatch( $send ), 1 );
        $dead = CjwNewsletterDeliverability::claimItems( $sendId, $this->newBatch( $send ), 1 );
        eZDB::instance()->query( 'UPDATE cjwnl_edition_send_item SET processed = ' . ( time() - 1000 ) . ' WHERE id = ' . (int)$dead[0]->attribute( 'id' ) );

        $totals = $this->runUnlocked( 'queueProcess' );
        $this->assertTrue( $totals['ok'] );
        $this->assertSame( 2, $totals['sent'] );
        $this->assertCount( 2, $this->outbox() );
        $items = $this->items( $send );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_SENDING, $items[(int)$held[0]->attribute( 'id' )]['status'], 'the held item is not touched' );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_UNKNOWN, $items[(int)$dead[0]->attribute( 'id' )]['status'], 'the old claim is unknown' );
        $this->assertNotSame( CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_FINISHED, (int)CjwNewsletterEditionSend::fetch( $sendId )->attribute( 'status' ), 'one item is still being sent' );
        $this->assertSame( 1, cjwNewsletterQueueDispatchLiveTestCounter::$runs );
    }

    public function testSwitchedOffIsThe43Path()
    {
        $this->mode( 'disabled', true );
        $send = $this->queuedSend( $this->subscribers( 2, 'qo' ) );
        $totals = $this->runUnlocked( 'queueProcess' );
        $this->assertSame( 2, $totals['sent'] );
        $this->assertCount( 2, $this->outbox() );
        $this->assertCount( 0, CjwNewsletterQueueDelivery::$queue->enqueued, 'nothing queued' );
        $this->assertCount( 0, CjwNewsletterSendBatch::fetchList( array( 'edition_send_id' => (int)$send->attribute( 'id' ) ) ), 'no batch rows without the throttle' );
        $this->assertSame( CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_FINISHED, (int)CjwNewsletterEditionSend::fetch( (int)$send->attribute( 'id' ) )->attribute( 'status' ) );
    }
}
