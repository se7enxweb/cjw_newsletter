<?php
/**
 * The delivery job of a send on the real database with the file transport: one batch per run, the next run when the
 * next batch may go, a closed item that does not stop the send, an aborted send that ends the job without claiming,
 * a held send that waits a minute. Live style (throwaway subscribers on example.invalid); skipped without an
 * installation:
 *
 *   EXP_TEST_SITEACCESS=admin CJWNL_TEST_LIST_OBJECT_ID=<list> php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterDeliverSendHandlerTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once __DIR__ . '/fixtures/queue/cjwNewsletterQueueLiveTestCase.php';

/** An area handler that closes the item of one address before it is sent (as the e-mail preferences would). */
class cjwNewsletterDeliverSendHandlerTestCloser
{
    static $email = '';

    static function itemBeforeSend( $message, $sendItem, $sendObject, $user )
    {
        if ( is_object( $user ) && $user->attribute( 'email' ) === self::$email )
            $message['abort'] = 'closed by the test';
    }
}

class cjwNewsletterDeliverSendHandlerTest extends cjwNewsletterQueueLiveTestCase
{
    const TRANSPORT = 'nltestq';

    public function setUp(): void
    {
        parent::setUp();
        $this->setIni( 'cjw_newsletter.ini', 'ThrottleSettings', 'Throttle', 'disabled' );
        $this->setIni( 'cjw_newsletter.ini', 'ThrottleSettings', 'BatchSize', '200' );
        $this->setIni( 'cjw_newsletter.ini', 'ThrottleSettings', 'PauseBetweenBatches', '0' );
    }

    public function tearDown(): void
    {
        cjwNewsletterDeliverSendHandlerTestCloser::$email = '';
        // Without an installed site the test was skipped and there is no database to clean.
        if ( self::$bootError === null && class_exists( 'CjwNewsletterThrottle' ) )
            eZDB::instance()->query( "DELETE FROM cjwnl_throttle_state WHERE transport LIKE 'nltest%'" );
        parent::tearDown();
    }

    private function send( $n, $label )
    {
        $users = $this->subscribers( $n, $label );
        $send = $this->queuedSend( $users );
        $send->setAttribute( 'throttle_transport', self::TRANSPORT );
        $send->store();
        return array( $users, CjwNewsletterEditionSend::fetch( (int)$send->attribute( 'id' ) ) );
    }

    public function testOneBatchSendsAndTheClosedItemDoesNotStopTheSend()
    {
        list( $users, $send ) = $this->send( 3, 'dh' );
        $handlers = eZINI::instance( 'cjw_newsletter.ini' )->variable( 'ExtensionPointSettings', 'Handlers' );
        $this->setIni( 'cjw_newsletter.ini', 'ExtensionPointSettings', 'Handlers', array_merge( (array)$handlers, array( 'cjwNewsletterDeliverSendHandlerTestCloser' ) ) );
        cjwNewsletterDeliverSendHandlerTestCloser::$email = (string)$users[1]->attribute( 'email' );

        $result = CjwNewsletterDeliverSendHandler::deliver( (int)$send->attribute( 'id' ) );
        $this->assertSame( 'done', $result['outcome'], json_encode( $result ) );
        $this->assertSame( 2, $result['data']['sent'] );
        $items = $this->items( $send );
        $byStatus = array_count_values( array_column( $items, 'status' ) );
        $this->assertSame( 2, $byStatus[CjwNewsletterEditionSendItem::STATUS_SEND] );
        $this->assertArrayNotHasKey( CjwNewsletterEditionSendItem::STATUS_SENDING, $byStatus, 'nothing left claimed' );
        $this->assertCount( 2, $this->outbox() );
        $this->assertSame( CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_FINISHED, (int)CjwNewsletterEditionSend::fetch( (int)$send->attribute( 'id' ) )->attribute( 'status' ) );
        $batches = CjwNewsletterSendBatch::fetchList( array( 'edition_send_id' => (int)$send->attribute( 'id' ) ) );
        $this->assertCount( 1, $batches, 'a batch row although the throttle is off' );
        foreach ( $items as $row )
            if ( $row['status'] === CjwNewsletterEditionSendItem::STATUS_SEND )
                $this->assertSame( (int)$batches[0]->attribute( 'id' ), $row['batch_id'] );

        // a second run finds nothing to do
        $again = CjwNewsletterDeliverSendHandler::deliver( (int)$send->attribute( 'id' ) );
        $this->assertSame( 'done', $again['outcome'] );
        $this->assertCount( 2, $this->outbox(), 'nothing sent twice' );
    }

    public function testBatchByBatch()
    {
        list( , $send ) = $this->send( 2, 'bb' );
        $this->setIni( 'cjw_newsletter.ini', 'ThrottleSettings', 'BatchSize', '1' );
        $first = CjwNewsletterDeliverSendHandler::deliver( (int)$send->attribute( 'id' ) );
        $this->assertSame( 'defer', $first['outcome'] );
        $this->assertSame( 1, $first['seconds'], 'the next item is due at once' );
        $this->assertCount( 1, $this->outbox() );
        $second = CjwNewsletterDeliverSendHandler::deliver( (int)$send->attribute( 'id' ) );
        $this->assertSame( 'done', $second['outcome'] );
        $this->assertCount( 2, $this->outbox() );
        $this->assertCount( 2, CjwNewsletterSendBatch::fetchList( array( 'edition_send_id' => (int)$send->attribute( 'id' ) ) ) );
    }

    public function testRateLimitDefersToTheNextMinute()
    {
        list( , $send ) = $this->send( 2, 'rl' );
        $this->setIni( 'cjw_newsletter.ini', 'ThrottleSettings', 'Throttle', 'enabled' );
        $this->setIni( 'cjw_newsletter.ini', 'ThrottleSettings', 'MaxPerMinute', array( self::TRANSPORT => 1 ) );
        $result = CjwNewsletterDeliverSendHandler::deliver( (int)$send->attribute( 'id' ) );
        $this->assertSame( 'defer', $result['outcome'] );
        $this->assertCount( 1, $this->outbox() );
        $this->assertGreaterThanOrEqual( 1, $result['seconds'] );
        $this->assertLessThanOrEqual( 60, $result['seconds'], 'the start of the next minute' );
    }

    public function testAbortedSendEndsWithoutClaiming()
    {
        list( , $send ) = $this->send( 2, 'ab' );
        $send->abortAllSendItems();
        $result = CjwNewsletterDeliverSendHandler::deliver( (int)$send->attribute( 'id' ) );
        $this->assertSame( 'done', $result['outcome'] );
        $this->assertCount( 0, $this->outbox() );
        $this->assertSame( array(), $this->items( $send, CjwNewsletterEditionSendItem::STATUS_SENDING ) );
        $this->assertCount( 0, CjwNewsletterSendBatch::fetchList( array( 'edition_send_id' => (int)$send->attribute( 'id' ) ) ) );
    }

    public function testHeldSendWaitsAMinute()
    {
        list( , $send ) = $this->send( 1, 'hd' );
        CjwNewsletterThrottle::pause( self::TRANSPORT, time() + 600 );
        $result = CjwNewsletterDeliverSendHandler::deliver( (int)$send->attribute( 'id' ) );
        $this->assertSame( 'defer', $result['outcome'] );
        $this->assertSame( 60, $result['seconds'] );
        $this->assertCount( 0, $this->outbox() );
        $this->assertSame( array(), $this->items( $send, CjwNewsletterEditionSendItem::STATUS_SENDING ) );
    }

    public function testGoneSendIsDone()
    {
        $this->assertSame( 'done', CjwNewsletterDeliverSendHandler::deliver( 999999999 )['outcome'] );
    }

    public function testStaleClaimsOfAnotherRunAreNotSent()
    {
        list( , $send ) = $this->send( 2, 'sc' );
        $sendId = (int)$send->attribute( 'id' );
        $got = CjwNewsletterDeliverability::claimItems( $sendId, $this->newBatch( $send ), 1 );
        $this->assertCount( 1, $got );
        $result = CjwNewsletterDeliverSendHandler::deliver( $sendId );
        $this->assertCount( 1, $this->outbox(), 'only the unclaimed item' );
        $this->assertSame( 'defer', $result['outcome'], 'waits for the item another run holds' );
        $this->assertSame( 60, $result['seconds'] );
        eZDB::instance()->query( 'UPDATE cjwnl_edition_send_item SET processed = ' . ( time() - 1000 ) . ' WHERE id = ' . (int)$got[0]->attribute( 'id' ) );
        $result = CjwNewsletterDeliverSendHandler::deliver( $sendId );
        $this->assertSame( 'done', $result['outcome'], 'the old claim is unknown: the send is complete' );
        $this->assertCount( 1, $this->outbox() );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_UNKNOWN, $this->items( $send )[(int)$got[0]->attribute( 'id' )]['status'] );
        $this->assertSame( CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_FINISHED, (int)CjwNewsletterEditionSend::fetch( $sendId )->attribute( 'status' ) );
    }

    public function testRunMapsToQueueResults()
    {
        if ( !class_exists( 'expQueueResult' ) )
            $this->markTestSkipped( 'expqueue is not in this installation' );
        list( , $send ) = $this->send( 1, 'rm' );
        $job = new expQueueJob( array( 'id' => 0, 'payload' => json_encode( array( 'send_id' => (int)$send->attribute( 'id' ) ) ), 'timeout' => 600 ) );
        $handler = new CjwNewsletterDeliverSendHandler();
        $this->assertNull( $handler->validate( array( 'send_id' => 5 ) ) );
        $this->assertNotNull( $handler->validate( array( 'send_id' => 5, 'email' => 'x@example.invalid' ) ), 'ids only' );
        $this->assertNotNull( $handler->validate( array() ) );
        $result = $handler->run( $job, new expQueueContext( $job, 'test' ) );
        $this->assertInstanceOf( 'expQueueResult', $result );
        $this->assertSame( expQueueResult::DONE, $result->outcome );
        $this->assertCount( 1, $this->outbox() );
    }
}
