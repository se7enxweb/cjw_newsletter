<?php
/**
 * The claim of send items on the real database: two batches that claim the same due items get disjoint sets, a
 * batch never writes over an item another batch holds, items waiting for a retry are not claimed, a claim that
 * stays too long becomes "unknown outcome" and is resolved only by an administrator, and the send's figures count
 * the new states. Live style: the installation's own database (any engine the site runs on), throwaway subscribers
 * on example.invalid; skipped without an installation:
 *
 *   EXP_TEST_SITEACCESS=admin CJWNL_TEST_LIST_OBJECT_ID=<list> php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSendItemClaimDbTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once __DIR__ . '/fixtures/queue/cjwNewsletterQueueLiveTestCase.php';

class cjwNewsletterSendItemClaimDbTest extends cjwNewsletterQueueLiveTestCase
{
    public function testTwoBatchesGetDisjointItems()
    {
        $users = $this->subscribers( 6, 'cl' );
        $send = $this->queuedSend( $users );
        $this->assertCount( 6, $this->items( $send, CjwNewsletterEditionSendItem::STATUS_NEW ) );
        $a = $this->newBatch( $send );
        $b = $this->newBatch( $send );
        $c = $this->newBatch( $send );

        $gotA = CjwNewsletterDeliverability::claimItems( (int)$send->attribute( 'id' ), $a, 4 );
        $gotB = CjwNewsletterDeliverability::claimItems( (int)$send->attribute( 'id' ), $b, 100 );
        $gotC = CjwNewsletterDeliverability::claimItems( (int)$send->attribute( 'id' ), $c, 100 );
        $idsA = array_map( function ( $i ) { return (int)$i->attribute( 'id' ); }, $gotA );
        $idsB = array_map( function ( $i ) { return (int)$i->attribute( 'id' ); }, $gotB );
        $this->assertCount( 4, $idsA );
        $this->assertCount( 2, $idsB );
        $this->assertCount( 0, $gotC, 'nothing left to claim' );
        $this->assertSame( array(), array_intersect( $idsA, $idsB ), 'disjoint' );
        foreach ( $this->items( $send ) as $id => $row )
        {
            $this->assertSame( CjwNewsletterEditionSendItem::STATUS_SENDING, $row['status'] );
            $this->assertSame( in_array( $id, $idsA, true ) ? $a : $b, $row['batch_id'] );
            $this->assertGreaterThan( 0, $row['processed'], 'the claim time' );
        }
        foreach ( $gotA as $item )
            $this->assertSame( CjwNewsletterEditionSendItem::STATUS_SENDING, (int)$item->attribute( 'status' ) );
    }

    public function testGuardedWriteOfAnotherBatchChangesNothing()
    {
        $users = $this->subscribers( 2, 'gw' );
        $send = $this->queuedSend( $users );
        $a = $this->newBatch( $send );
        $b = $this->newBatch( $send );
        $got = CjwNewsletterDeliverability::claimItems( (int)$send->attribute( 'id' ), $a, 100 );
        $this->assertCount( 2, $got );

        // batch B writes an item that batch A holds: refused, the row stays as A left it
        $item = CjwNewsletterEditionSendItem::fetch( (int)$got[0]->attribute( 'id' ) );
        $this->assertFalse( CjwNewsletterDeliverability::finishItem( $item, $b, CjwNewsletterEditionSendItem::STATUS_SEND ) );
        $row = $this->items( $send )[(int)$got[0]->attribute( 'id' )];
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_SENDING, $row['status'] );
        $this->assertSame( $a, $row['batch_id'] );

        // batch A writes its own item
        $this->assertTrue( CjwNewsletterDeliverability::finishItem( $got[1], $a, CjwNewsletterEditionSendItem::STATUS_SEND ) );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_SEND, $this->items( $send )[(int)$got[1]->attribute( 'id' )]['status'] );
        // and cannot write it a second time (it is no longer claimed)
        $again = CjwNewsletterEditionSendItem::fetch( (int)$got[1]->attribute( 'id' ) );
        $this->assertFalse( CjwNewsletterDeliverability::finishItem( $again, $a, CjwNewsletterEditionSendItem::STATUS_ABORT ) );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_SEND, $this->items( $send )[(int)$got[1]->attribute( 'id' )]['status'] );
    }

    public function testAReclaimedItemIsNotWrittenByTheOldBatch()
    {
        $users = $this->subscribers( 1, 'rc' );
        $send = $this->queuedSend( $users );
        $sendId = (int)$send->attribute( 'id' );
        $a = $this->newBatch( $send );
        $got = CjwNewsletterDeliverability::claimItems( $sendId, $a, 100 );
        $this->assertCount( 1, $got );
        $id = (int)$got[0]->attribute( 'id' );

        // batch A hangs: its claim gets old, becomes unknown, an administrator sends again, batch B claims it
        eZDB::instance()->query( 'UPDATE cjwnl_edition_send_item SET processed = ' . ( time() - 1000 ) . ' WHERE id = ' . $id );
        $this->assertSame( 1, CjwNewsletterDeliverability::markStaleClaims( $sendId, time(), 900 ) );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_UNKNOWN, $this->items( $send )[$id]['status'] );
        $this->assertCount( 0, CjwNewsletterDeliverability::claimItems( $sendId, $this->newBatch( $send ), 100 ), 'unknown items are never claimed by themselves' );
        $this->assertSame( 1, CjwNewsletterDeliverability::resolveUnknown( $sendId, 'resend' ) );
        $b = $this->newBatch( $send );
        $this->assertCount( 1, CjwNewsletterDeliverability::claimItems( $sendId, $b, 100 ) );

        // batch A wakes up and records its result: refused
        $got[0]->setAttribute( 'status', CjwNewsletterEditionSendItem::STATUS_SEND );
        $this->assertFalse( CjwNewsletterDeliverability::finishItem( $got[0], $a, CjwNewsletterEditionSendItem::STATUS_SEND ) );
        $row = $this->items( $send )[$id];
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_SENDING, $row['status'] );
        $this->assertSame( $b, $row['batch_id'] );
    }

    public function testItemsWaitingForARetryAreNotClaimed()
    {
        $users = $this->subscribers( 2, 'nr' );
        $send = $this->queuedSend( $users );
        $ids = array_keys( $this->items( $send, CjwNewsletterEditionSendItem::STATUS_NEW ) );
        eZDB::instance()->query( 'UPDATE cjwnl_edition_send_item SET next_retry = ' . ( time() + 3600 ) . ' WHERE id = ' . (int)$ids[0] );
        $got = CjwNewsletterDeliverability::claimItems( (int)$send->attribute( 'id' ), $this->newBatch( $send ), 100 );
        $this->assertCount( 1, $got );
        $this->assertSame( (int)$ids[1], (int)$got[0]->attribute( 'id' ) );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_NEW, $this->items( $send )[(int)$ids[0]]['status'] );
    }

    public function testStartBatchAlwaysMakesABatchRow()
    {
        $users = $this->subscribers( 1, 'sb' );
        $send = $this->queuedSend( $users );
        $this->setIni( 'cjw_newsletter.ini', 'ThrottleSettings', 'Throttle', 'disabled' );
        $this->assertNull( CjwNewsletterDeliverability::startBatch( $send ), 'without throttle and without $always: no batch, as before' );
        $batch = CjwNewsletterDeliverability::startBatch( $send, null, true );
        $this->assertInstanceOf( 'CjwNewsletterSendBatch', $batch );
        $this->assertGreaterThan( 0, (int)$batch->attribute( 'id' ) );
        $this->assertSame( 1, (int)$batch->attribute( 'item_count' ) );
        CjwNewsletterDeliverability::endBatch( $send );
    }

    public function testStaleClaimsBecomeUnknownAndAreResolved()
    {
        $users = $this->subscribers( 3, 'st' );
        $send = $this->queuedSend( $users );
        $sendId = (int)$send->attribute( 'id' );
        $got = CjwNewsletterDeliverability::claimItems( $sendId, $this->newBatch( $send ), 100 );
        $this->assertCount( 3, $got );
        $old = (int)$got[0]->attribute( 'id' );
        $old2 = (int)$got[1]->attribute( 'id' );
        $young = (int)$got[2]->attribute( 'id' );
        eZDB::instance()->query( 'UPDATE cjwnl_edition_send_item SET processed = ' . ( time() - 901 ) . ' WHERE id IN ( ' . $old . ', ' . $old2 . ' )' );
        $this->assertSame( 2, CjwNewsletterDeliverability::markStaleClaims( $sendId, time(), 900 ) );
        $items = $this->items( $send );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_UNKNOWN, $items[$old]['status'] );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_SENDING, $items[$young]['status'], 'a young claim stays' );
        $this->assertSame( 0, CjwNewsletterDeliverability::markStaleClaims( $sendId, time(), 900 ) );

        $stat = CjwNewsletterEditionSend::fetch( $sendId )->attribute( 'send_items_statistic' );
        $this->assertSame( 2, $stat['items_unknown'] );
        $this->assertSame( 1, $stat['items_sending'] );
        $this->assertSame( 0, $stat['items_abort'] - ( $stat['items_count'] - 3 ), 'the other subscribers\' items are the only aborted ones' );
        $this->assertFalse( CjwNewsletterEditionSend::fetch( $sendId )->isComplete() );
        $this->assertSame( array( array( 'send_id' => $sendId, 'count' => 2 ) ), array_values( array_filter( CjwNewsletterDeliverability::unknownSends(),
            function ( $row ) use ( $sendId ) { return $row['send_id'] === $sendId; } ) ) );

        // send again: new, due now
        $this->assertSame( 2, CjwNewsletterDeliverability::resolveUnknown( $sendId, 'resend' ) );
        $items = $this->items( $send );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_NEW, $items[$old]['status'] );
        $this->assertSame( 0, $items[$old]['next_retry'] );
        // close: aborted
        eZDB::instance()->query( 'UPDATE cjwnl_edition_send_item SET status = 3 WHERE id IN ( ' . $old . ', ' . $old2 . ', ' . $young . ' )' );
        $this->assertSame( 3, CjwNewsletterDeliverability::resolveUnknown( $sendId, 'close' ) );
        $this->assertSame( CjwNewsletterEditionSendItem::STATUS_ABORT, $this->items( $send )[$young]['status'] );
        $this->assertTrue( CjwNewsletterEditionSend::fetch( $sendId )->isComplete() );
        $this->assertSame( 0, CjwNewsletterDeliverability::resolveUnknown( $sendId, 'close' ) );
    }

    public function testResolveRefusesAnUnknownAction()
    {
        $this->expectException( InvalidArgumentException::class );
        CjwNewsletterDeliverability::resolveUnknown( 1, 'delete' );
    }
}
