<?php
/**
 * File containing the CjwNewsletterDeliverability class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage deliverability
 */

/**
 * The batches of the mail queue and the items that are due (cjw_newsletter.ini [ThrottleSettings]).
 *
 * With Throttle=enabled the queue runner sends each send in batches (cjwnl_send_batch): a batch takes at most
 * BatchSize items, and no more than the rate limits of the send's transport allow now (CjwNewsletterThrottle). A run
 * that stops (a limit reached, a pause, the end of the run) leaves the rest of the send for the next run, which
 * goes on after the last item handled: the sending is resumable. PauseBetweenBatches holds the next batch of a send
 * until that many seconds after the previous one finished (no run ever sleeps). With Throttle=disabled nothing of
 * this happens and the queue runs as before.
 *
 * Items that wait for a soft-bounce retry (next_retry in the future) are never taken (dueItems()).
 *
 * @package cjw_newsletter
 * @subpackage deliverability
 */
class CjwNewsletterDeliverability
{
    const BATCH_NEW = 0;
    const BATCH_RUNNING = 1;
    const BATCH_DONE = 2;
    const BATCH_PAUSED = 3;
    const BATCH_FAILED = 9;

    /** @var CjwNewsletterSendBatch[] send id => the batch running in this process */
    protected static $batches = array();
    /** @var array send id => hash( taken, sent, failed ) of the running batch */
    protected static $counts = array();

    /**
     * @param CjwNewsletterEditionSend $sendObject
     * @return string the transport the send is counted under (throttle_transport, else the cronjob transport)
     */
    static function transportOf( $sendObject )
    {
        return CjwNewsletterThrottle::name( is_object( $sendObject ) ? (string)$sendObject->attribute( 'throttle_transport' ) : '' );
    }

    /**
     * The new items of a send that may be sent now: not waiting for a retry, oldest first.
     *
     * @param int $editionSendId
     * @param int $limit
     * @return CjwNewsletterEditionSendItem[]
     */
    static function dueItems( $editionSendId, $limit = 50 )
    {
        $list = eZPersistentObject::fetchObjectList( CjwNewsletterEditionSendItem::definition(), null,
            array( 'edition_send_id' => (int)$editionSendId, 'status' => CjwNewsletterEditionSendItem::STATUS_NEW,
                   'next_retry' => array( '<=', CjwNewsletterThrottle::now() ) ),
            array( 'id' => 'asc' ), array( 'offset' => 0, 'length' => max( 1, (int)$limit ) ), true );
        return is_array( $list ) ? $list : array();
    }

    /**
     * @return int the new items of a send that may be sent now
     */
    static function dueItemCount( $editionSendId )
    {
        $db = eZDB::instance();
        $rows = $db->arrayQuery( 'SELECT COUNT(*) AS c FROM cjwnl_edition_send_item WHERE edition_send_id = ' . (int)$editionSendId
                                 . ' AND status = ' . CjwNewsletterEditionSendItem::STATUS_NEW . ' AND next_retry <= ' . CjwNewsletterThrottle::now() );
        return isset( $rows[0]['c'] ) ? (int)$rows[0]['c'] : 0;
    }

    /**
     * The queue runner starts the work on a send: with batches, the batch of this run.
     *
     * With $always (the claims of the queue delivery need the id of a batch) a batch is made with Throttle disabled
     * as well, of at most BatchSize items; the rate limits and the pause between batches still apply only with
     * Throttle enabled, a paused transport always. A batch that was stopped is closed instead of resumed: each run
     * claims its own items.
     *
     * @param CjwNewsletterEditionSend $sendObject
     * @param object $cli the output of the run
     * @param bool $always make a batch whatever Throttle says
     * @return CjwNewsletterSendBatch|null|false the batch; null: no batches (Throttle disabled, or nothing due);
     *         false: the send waits for a later run (rate limit, pause between batches)
     */
    static function startBatch( $sendObject, $cli = null, $always = false )
    {
        if ( ( !$always && !CjwNewsletterThrottle::enabled() ) || !is_object( $sendObject ) )
            return null;
        $sendId = (int)$sendObject->attribute( 'id' );
        unset( self::$batches[$sendId], self::$counts[$sendId] );
        $due = self::dueItemCount( $sendId );
        if ( $due === 0 )
            return null;
        $now = CjwNewsletterThrottle::now();
        $pause = CjwNewsletterThrottle::pauseBetweenBatches();
        $batches = CjwNewsletterSendBatch::fetchList( array( 'edition_send_id' => $sendId, 'channel' => 'email' ), 1, 0, array( 'batch_number' => 'desc' ) );
        $last = $batches ? $batches[0] : null;
        if ( $last && $pause > 0 && CjwNewsletterThrottle::enabled() && (int)$last->attribute( 'status' ) === self::BATCH_DONE && (int)$last->attribute( 'finished' ) + $pause > $now )
        {
            self::output( $cli, 'Send ' . $sendId . ': next batch not before ' . date( 'Y-m-d H:i:s', (int)$last->attribute( 'finished' ) + $pause ) . '.' );
            return false;
        }
        $transport = self::transportOf( $sendObject );
        $allowed = CjwNewsletterThrottle::acquire( $transport, min( CjwNewsletterThrottle::batchSize(), $due ) );
        if ( $allowed === 0 )
        {
            self::output( $cli, 'Send ' . $sendId . ': the rate limit of the transport "' . $transport . '" is reached or it is paused; left for a later run.' );
            if ( $last && (int)$last->attribute( 'status' ) === self::BATCH_RUNNING )
            {
                $last->setAttribute( 'status', self::BATCH_PAUSED );
                $last->store();
            }
            return false;
        }
        // a batch that was stopped goes on; else a new one (with $always it is closed: a run claims for its own batch)
        if ( $always && $last && in_array( (int)$last->attribute( 'status' ), array( self::BATCH_PAUSED, self::BATCH_RUNNING, self::BATCH_NEW ), true ) )
        {
            $last->setAttribute( 'status', self::BATCH_DONE );
            $last->store();
            $batch = null;
        }
        else if ( $last && in_array( (int)$last->attribute( 'status' ), array( self::BATCH_PAUSED, self::BATCH_RUNNING, self::BATCH_NEW ), true ) )
        {
            $batch = $last;
            $left = max( 0, (int)$batch->attribute( 'item_count' ) - (int)$batch->attribute( 'sent_count' ) - (int)$batch->attribute( 'failed_count' ) );
            if ( $left === 0 )
            {
                $batch->setAttribute( 'status', self::BATCH_DONE );
                $batch->setAttribute( 'finished', $now );
                $batch->store();
                $batch = null;
            }
            else
            {
                $allowed = min( $allowed, $left );
            }
        }
        else
        {
            $batch = null;
        }
        if ( $batch === null )
        {
            $batch = CjwNewsletterSendBatch::create( array( 'edition_send_id' => $sendId, 'channel' => 'email',
                'batch_number' => $last ? (int)$last->attribute( 'batch_number' ) + 1 : 1, 'item_count' => $allowed,
                'sent_count' => 0, 'failed_count' => 0, 'last_item_id' => 0, 'status' => self::BATCH_NEW, 'created' => $now ) );
        }
        $batch->setAttribute( 'status', self::BATCH_RUNNING );
        if ( !(int)$batch->attribute( 'started' ) )
            $batch->setAttribute( 'started', $now );
        $batch->store();
        self::$batches[$sendId] = $batch;
        self::$counts[$sendId] = array( 'limit' => $allowed, 'taken' => 0, 'sent' => 0, 'failed' => 0 );
        self::output( $cli, 'Send ' . $sendId . ': batch ' . (int)$batch->attribute( 'batch_number' ) . ', up to ' . $allowed . ' mails with "' . $transport . '".' );
        return $batch;
    }

    /**
     * @return bool the batch of the send has taken all the items it may take in this run
     */
    static function batchFull( $sendObject )
    {
        $sendId = is_object( $sendObject ) ? (int)$sendObject->attribute( 'id' ) : 0;
        return isset( self::$counts[$sendId] ) && self::$counts[$sendId]['taken'] >= self::$counts[$sendId]['limit'];
    }

    /**
     * An item of the send was handled (extension point itemSent).
     *
     * @param CjwNewsletterEditionSendItem $sendItem
     * @param CjwNewsletterEditionSend $sendObject
     * @param array $result CjwNewsletterMail::sendEmail()
     */
    static function itemHandled( $sendItem, $sendObject, $result )
    {
        $sendId = is_object( $sendObject ) ? (int)$sendObject->attribute( 'id' ) : 0;
        if ( !isset( self::$batches[$sendId] ) || !is_object( $sendItem ) )
            return;
        $ok = is_array( $result ) && isset( $result['send_result'] ) && $result['send_result'] === true;
        self::$counts[$sendId]['taken']++;
        self::$counts[$sendId][$ok ? 'sent' : 'failed']++;
        // a claimed item already carries its batch (and one another batch took over must not be touched)
        $batchId = (int)self::$batches[$sendId]->attribute( 'id' );
        if ( (int)$sendItem->attribute( 'batch_id' ) !== $batchId && !$sendItem->ClaimLost )
        {
            $db = eZDB::instance();
            $db->query( 'UPDATE cjwnl_edition_send_item SET batch_id = ' . $batchId . ' WHERE id = ' . (int)$sendItem->attribute( 'id' ) );
        }
        $batch = self::$batches[$sendId];
        $batch->setAttribute( 'last_item_id', (int)$sendItem->attribute( 'id' ) );
    }

    /**
     * The runner is done with the send in this run: the batch is closed (done, or paused to be resumed) and its
     * mails are counted against the rate limits.
     *
     * @param CjwNewsletterEditionSend $sendObject
     * @return array|null the counts of the batch
     */
    static function endBatch( $sendObject )
    {
        $sendId = is_object( $sendObject ) ? (int)$sendObject->attribute( 'id' ) : 0;
        if ( !isset( self::$batches[$sendId] ) )
            return null;
        $batch = self::$batches[$sendId];
        $counts = self::$counts[$sendId];
        unset( self::$batches[$sendId], self::$counts[$sendId] );
        $batch->setAttribute( 'sent_count', (int)$batch->attribute( 'sent_count' ) + $counts['sent'] );
        $batch->setAttribute( 'failed_count', (int)$batch->attribute( 'failed_count' ) + $counts['failed'] );
        $left = (int)$batch->attribute( 'item_count' ) - (int)$batch->attribute( 'sent_count' ) - (int)$batch->attribute( 'failed_count' );
        $finished = $left <= 0 || self::dueItemCount( $sendId ) === 0;
        $batch->setAttribute( 'status', $finished ? self::BATCH_DONE : self::BATCH_PAUSED );
        if ( $finished )
            $batch->setAttribute( 'finished', CjwNewsletterThrottle::now() );
        $batch->store();
        CjwNewsletterThrottle::record( self::transportOf( $sendObject ), $counts['taken'] );
        return $counts;
    }

    // ------------------------------------------------------------------ claims (queue delivery)

    /**
     * Claims due items of a send for a batch: one UPDATE that takes only items still new and due, then the items
     * that carry the batch are read back. The batch id is unique, so what is read back is this batch's alone; two
     * batches that claim at the same time get disjoint items. Plain SQL for every engine (no LIMIT in the UPDATE, no
     * RETURNING): the candidates are chosen first, the UPDATE re-checks them.
     *
     * @param int $sendId
     * @param int $batchId
     * @param int $limit
     * @return CjwNewsletterEditionSendItem[] the claimed items (status sending, ClaimBatchId set), oldest first
     */
    static function claimItems( $sendId, $batchId, $limit )
    {
        $sendId = (int)$sendId;
        $batchId = (int)$batchId;
        if ( $sendId < 1 || $batchId < 1 || (int)$limit < 1 )
            return array();
        $now = CjwNewsletterThrottle::now();
        $ids = array();
        foreach ( self::dueItems( $sendId, (int)$limit ) as $item )
            $ids[] = (int)$item->attribute( 'id' );
        if ( !$ids )
            return array();
        $db = eZDB::instance();
        $db->query( 'UPDATE cjwnl_edition_send_item SET status = ' . CjwNewsletterEditionSendItem::STATUS_SENDING . ', batch_id = ' . $batchId
                    . ', processed = ' . (int)$now . ' WHERE edition_send_id = ' . $sendId . ' AND status = ' . CjwNewsletterEditionSendItem::STATUS_NEW
                    . ' AND next_retry <= ' . (int)$now . ' AND id IN ( ' . implode( ', ', $ids ) . ' )' );
        $list = eZPersistentObject::fetchObjectList( CjwNewsletterEditionSendItem::definition(), null,
            array( 'edition_send_id' => $sendId, 'batch_id' => $batchId, 'status' => CjwNewsletterEditionSendItem::STATUS_SENDING,
                   'id' => array( $ids ) ),
            array( 'id' => 'asc' ), null, true );
        $list = is_array( $list ) ? $list : array();
        foreach ( $list as $item )
            $item->ClaimBatchId = $batchId;
        return $list;
    }

    /**
     * Writes a claimed item only while it is still claimed by the batch: UPDATE ... WHERE status = sending AND
     * batch_id = <batch>, then the row is read back.
     *
     * @param CjwNewsletterEditionSendItem $item with the values to write
     * @param int $batchId
     * @return bool the row carries the batch and the item's status (the write was this batch's), false when another
     *         batch holds it or it is no longer claimed
     */
    static function guardedStore( $item, $batchId )
    {
        $db = eZDB::instance();
        $definition = CjwNewsletterEditionSendItem::definition();
        $id = (int)$item->attribute( 'id' );
        $set = array();
        foreach ( $definition['fields'] as $name => $field )
        {
            if ( $name === 'id' )
                continue;
            $value = $name === 'batch_id' ? (int)$batchId : $item->attribute( $name );
            $set[] = $name . ' = ' . ( $field['datatype'] === 'integer' ? (string)(int)$value : "'" . $db->escapeString( (string)$value ) . "'" );
        }
        $db->query( 'UPDATE cjwnl_edition_send_item SET ' . implode( ', ', $set ) . ' WHERE id = ' . $id
                    . ' AND status = ' . CjwNewsletterEditionSendItem::STATUS_SENDING . ' AND batch_id = ' . (int)$batchId );
        $rows = $db->arrayQuery( 'SELECT status, batch_id FROM cjwnl_edition_send_item WHERE id = ' . $id );
        if ( !is_array( $rows ) || !isset( $rows[0] ) )
            return false;
        $row = array_change_key_case( $rows[0], CASE_LOWER );
        return (int)$row['batch_id'] === (int)$batchId && (int)$row['status'] === (int)$item->attribute( 'status' );
    }

    /**
     * Records the result of a claimed item for its batch.
     *
     * @param CjwNewsletterEditionSendItem $item
     * @param int $batchId
     * @param int $status CjwNewsletterEditionSendItem::STATUS_*
     * @return bool false when the row was not this batch's (nothing was written)
     */
    static function finishItem( $item, $batchId, $status )
    {
        if ( !is_object( $item ) || $item->ClaimLost )
            return false;
        $item->ClaimBatchId = (int)$batchId;
        $item->setAttribute( 'status', (int)$status );
        $item->store();
        return !$item->ClaimLost;
    }

    /**
     * Gives claimed items the batch did not handle back (new, due as before).
     *
     * @param int $sendId
     * @param int $batchId
     * @param int[] $ids
     */
    static function releaseItems( $sendId, $batchId, array $ids )
    {
        $ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
        if ( !$ids )
            return;
        eZDB::instance()->query( 'UPDATE cjwnl_edition_send_item SET status = ' . CjwNewsletterEditionSendItem::STATUS_NEW . ' WHERE edition_send_id = ' . (int)$sendId
                                 . ' AND batch_id = ' . (int)$batchId . ' AND status = ' . CjwNewsletterEditionSendItem::STATUS_SENDING
                                 . ' AND id IN ( ' . implode( ', ', $ids ) . ' )' );
    }

    /**
     * Claims older than the timeout become "unknown outcome": their batch never recorded a result, so the mail may
     * or may not have gone out. They are never claimed again by themselves.
     *
     * @param int $sendId
     * @param int $now
     * @param int $timeout seconds
     * @return int the number of items
     */
    static function markStaleClaims( $sendId, $now, $timeout )
    {
        $db = eZDB::instance();
        $where = ' WHERE edition_send_id = ' . (int)$sendId . ' AND status = ' . CjwNewsletterEditionSendItem::STATUS_SENDING
               . ' AND processed < ' . ( (int)$now - (int)$timeout );
        $rows = $db->arrayQuery( 'SELECT id FROM cjwnl_edition_send_item' . $where );
        $ids = array();
        foreach ( is_array( $rows ) ? $rows : array() as $row )
            $ids[] = (int)$row['id'];
        if ( !$ids )
            return 0;
        $db->query( 'UPDATE cjwnl_edition_send_item SET status = ' . CjwNewsletterEditionSendItem::STATUS_UNKNOWN . $where
                    . ' AND id IN ( ' . implode( ', ', $ids ) . ' )' );
        CjwNewsletterLog::writeError( count( $ids ) . ' items of send ' . (int)$sendId . ' are of unknown outcome (claimed longer than ' . (int)$timeout . ' seconds)',
                                      'CjwNewsletterDeliverability', 'queue' );
        return count( $ids );
    }

    /**
     * An administrator's decision on the items of unknown outcome of a send: resend (new, due at once; a finished
     * send is opened again) or close (aborted). Recorded in the audit log (send, count, action; no addresses).
     *
     * @param int $sendId
     * @param string $action resend or close
     * @return int the number of items
     * @throws InvalidArgumentException for another action
     */
    static function resolveUnknown( $sendId, $action )
    {
        if ( !in_array( $action, array( 'resend', 'close' ), true ) )
            throw new InvalidArgumentException( 'the action is resend or close' );
        $sendId = (int)$sendId;
        $db = eZDB::instance();
        $where = ' WHERE edition_send_id = ' . $sendId . ' AND status = ' . CjwNewsletterEditionSendItem::STATUS_UNKNOWN;
        $rows = $db->arrayQuery( 'SELECT COUNT(*) AS c FROM cjwnl_edition_send_item' . $where );
        $count = isset( $rows[0]['c'] ) ? (int)$rows[0]['c'] : 0;
        if ( $count === 0 )
            return 0;
        if ( $action === 'resend' )
            $db->query( 'UPDATE cjwnl_edition_send_item SET status = ' . CjwNewsletterEditionSendItem::STATUS_NEW . ', next_retry = 0' . $where );
        else
            $db->query( 'UPDATE cjwnl_edition_send_item SET status = ' . CjwNewsletterEditionSendItem::STATUS_ABORT . ', processed = ' . time() . $where );

        $send = CjwNewsletterEditionSend::fetch( $sendId );
        if ( is_object( $send ) )
        {
            $status = (int)$send->attribute( 'status' );
            if ( $action === 'resend' && $status === CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_FINISHED )
            {
                $send->setAttribute( 'status', CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_STARTED );
                $send->store();
            }
            elseif ( $action === 'close' && in_array( $status, array( CjwNewsletterEditionSend::STATUS_MAILQUEUE_CREATED, CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_STARTED ), true )
                     && $send->isComplete() )
            {
                $send->setAttribute( 'status', CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_FINISHED );
                $send->store();
            }
            if ( $action === 'resend' && class_exists( 'CjwNewsletterQueueDelivery' ) )
                CjwNewsletterQueueDelivery::ensureDelivery( CjwNewsletterEditionSend::fetch( $sendId ) );
        }
        if ( class_exists( 'expAudit' ) )
            expAudit::event( 'system.cjw_newsletter.unknown_items', array( 'object' => 'cjw_newsletter:send:' . $sendId,
                'after' => array( 'send_id' => $sendId, 'count' => $count, 'action' => $action ) ) );
        return $count;
    }

    /**
     * @return array[] the sends with items of unknown outcome: hash( send_id, count ), oldest send first
     */
    static function unknownSends()
    {
        // counted here: the MongoDB adapter has no GROUP BY
        $rows = eZDB::instance()->arrayQuery( 'SELECT edition_send_id FROM cjwnl_edition_send_item WHERE status = '
            . CjwNewsletterEditionSendItem::STATUS_UNKNOWN );
        $counts = array();
        foreach ( is_array( $rows ) ? $rows : array() as $row )
        {
            $row = array_change_key_case( $row, CASE_LOWER );
            $id = (int)$row['edition_send_id'];
            $counts[$id] = ( isset( $counts[$id] ) ? $counts[$id] : 0 ) + 1;
        }
        ksort( $counts );
        $out = array();
        foreach ( $counts as $id => $count )
            $out[] = array( 'send_id' => $id, 'count' => $count );
        return $out;
    }

    /**
     * @param int $limit
     * @return CjwNewsletterSendBatch[] the newest batches (all sends)
     */
    static function recentBatches( $limit = 10 )
    {
        return CjwNewsletterSendBatch::fetchList( null, (int)$limit, 0, array( 'id' => 'desc' ) );
    }

    /**
     * @return array the numbers of the area for the dashboard and the console
     */
    static function summary()
    {
        $db = eZDB::instance();
        $count = function ( $sql ) use ( $db )
        {
            $rows = $db->arrayQuery( $sql );
            return isset( $rows[0]['c'] ) ? (int)$rows[0]['c'] : 0;
        };
        $since = time() - 30 * 86400;
        $summary = array(
            'throttle' => CjwNewsletterThrottle::enabled(),
            'batch_size' => CjwNewsletterThrottle::batchSize(),
            'transports' => array_values( CjwNewsletterThrottle::states() ),
            'batches_running' => $count( 'SELECT COUNT(*) AS c FROM cjwnl_send_batch WHERE status IN ( ' . self::BATCH_RUNNING . ', ' . self::BATCH_PAUSED . ' )' ),
            'batches' => self::recentBatches( 5 ),
            'retries_waiting' => CjwNewsletterBounce::waitingRetryCount(),
            'retries_made' => $count( 'SELECT COUNT(*) AS c FROM cjwnl_edition_send_item WHERE retry_count > 0' ),
            'bounces_30' => $count( "SELECT COUNT(*) AS c FROM cjwnl_mailbox_item WHERE bounce_code <> '' AND bounce_code <> '0' AND created >= " . (int)$since ),
            'soft_bounce_users' => $count( 'SELECT COUNT(*) AS c FROM cjwnl_user WHERE soft_bounce_count > 0' ),
            'suppressed' => array( 'available' => false, 'bounce' => 0, 'complaint' => 0, 'all' => 0 ),
            'suppress_hard_bounces' => CjwNewsletterBounce::suppressHardBounces(),
            'max_retries' => CjwNewsletterBounce::maxRetries(),
            'test_groups' => CjwNewsletterTestGroup::fetchListCount(),
            'mailin' => array( 'enabled' => CjwNewsletterMailin::enabled(), 'addresses' => CjwNewsletterMailinAddress::fetchListCount( array( 'is_active' => 1 ) ),
                               'address_list' => array_map( function ( $a ) { return CjwNewsletterMailin::displayAddress( $a ); }, CjwNewsletterMailinAddress::fetchList( array( 'is_active' => 1 ), 10, 0, array( 'email' => 'asc' ) ) ),
                               'pending' => CjwNewsletterMailinMessage::fetchListCount( array( 'status' => CjwNewsletterMailin::STATUS_PENDING ) ),
                               'done_30' => $count( 'SELECT COUNT(*) AS c FROM cjwnl_mailin_message WHERE status = ' . CjwNewsletterMailin::STATUS_DONE . ' AND created >= ' . (int)$since ),
                               'rejected_30' => $count( 'SELECT COUNT(*) AS c FROM cjwnl_mailin_message WHERE status = ' . CjwNewsletterMailin::STATUS_REJECTED . ' AND created >= ' . (int)$since ) ),
            'kernel_reader' => array( 'available' => false, 'enabled' => false, 'last_run' => 0 ),
            'problems' => array() );
        if ( class_exists( 'expMailSuppression' ) && CjwNewsletterMailPreferences::available() )
            $summary['suppressed'] = array( 'available' => true, 'bounce' => expMailSuppression::countList( 'bounce' ),
                                            'complaint' => expMailSuppression::countList( 'complaint' ), 'all' => expMailSuppression::countList() );
        if ( class_exists( 'expMailBounceReader' ) )
        {
            $status = expMailBounceReader::status();
            $summary['kernel_reader'] = array( 'available' => true, 'enabled' => (bool)$status['enabled'], 'last_run' => (int)$status['last_run'] );
        }
        foreach ( $summary['transports'] as $state )
            if ( $state['paused'] )
                $summary['problems'][] = array( 'level' => 'warning', 'code' => 'transport_paused',
                    'text' => ezpI18n::tr( 'cjw_newsletter/deliverability', 'The transport "%transport" is paused until %time: no newsletter is sent with it.', null,
                                           array( '%transport' => $state['transport'], '%time' => date( 'Y-m-d H:i', $state['paused_until'] ) ) ),
                    'url' => 'newsletter/throttle' );
        if ( $summary['mailin']['enabled'] && $summary['mailin']['addresses'] > 0 && !$summary['kernel_reader']['enabled']
             && !count( (array)CjwNewsletterMailbox::fetchAllActiveMailboxes() ) )
            $summary['problems'][] = array( 'level' => 'info', 'code' => 'mailin_no_reader',
                'text' => ezpI18n::tr( 'cjw_newsletter/deliverability', 'Mail-in addresses exist, but no mailbox reads them: switch on the bounce reader of the e-mail preferences or a newsletter mail account.' ),
                'url' => 'newsletter/mailin_address_list' );
        $pauses = array();
        foreach ( CjwNewsletterSendBrake::fetchOpenList() as $pause )
            $pauses[] = array( 'edition_send_id' => (int)$pause->attribute( 'edition_send_id' ), 'kind' => (string)$pause->attribute( 'kind' ),
                'rate_text' => (string)$pause->attribute( 'rate_text' ), 'sent_count' => (int)$pause->attribute( 'sent_count' ),
                'event_count' => (int)$pause->attribute( 'event_count' ) );
        $summary['paused_sends'] = $pauses;
        foreach ( CjwNewsletterBrake::problems( $pauses ) as $problem )
            $summary['problems'][] = $problem;
        return $summary;
    }

    protected static function output( $cli, $text )
    {
        if ( is_object( $cli ) && method_exists( $cli, 'output' ) )
            $cli->output( $text );
    }
}

?>
