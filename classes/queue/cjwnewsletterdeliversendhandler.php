<?php
/**
 * File containing the CjwNewsletterDeliverSendHandler class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage queue
 */

/**
 * The job cjw_newsletter.deliver_send (payload: send_id): sends one batch of one send with claims (the same code as
 * the cronjob part, CjwNewsletterRunner::processSend()), then gives the worker back and comes again when the next
 * batch may go (CjwNewsletterDeliverySchedule). A failed mail is handled per recipient and never fails the job; the
 * job fails only when the send cannot be worked on (an exception, retried by expqueue).
 *
 * @package cjw_newsletter
 * @subpackage queue
 */
class CjwNewsletterDeliverSendHandler extends expQueueHandlerBase
{
    public function validate( array $payload )
    {
        if ( array_keys( $payload ) !== array( 'send_id' ) || (int)$payload['send_id'] < 1 )
            return 'the payload is the id of the send only (send_id)';
        return null;
    }

    public function describe( expQueueJob $job )
    {
        $payload = $job->payloadArray();
        return 'Newsletter send ' . ( isset( $payload['send_id'] ) ? (int)$payload['send_id'] : 0 );
    }

    public function run( expQueueJob $job, expQueueContext $context )
    {
        $payload = $job->payloadArray();
        $result = self::deliver( isset( $payload['send_id'] ) ? (int)$payload['send_id'] : 0, function ( $handled ) use ( $context )
        {
            // keeps the lease of a long batch
            if ( $handled % 50 === 0 )
                $context->progress( $handled );
        } );
        if ( $result['outcome'] === 'defer' )
            return expQueueResult::defer( $result['seconds'], 'next batch in ' . $result['seconds'] . ' s' );
        return expQueueResult::done( $result['data'] );
    }

    /**
     * One run of the delivery of a send.
     *
     * @param int $sendId
     * @param callable|null $onItem called with the number of items handled, after each item
     * @return array outcome (done|defer), seconds (defer), data (the counts of the run)
     */
    static function deliver( $sendId, $onItem = null )
    {
        $sendId = (int)$sendId;
        $now = time();
        $data = array( 'send_id' => $sendId, 'sent' => 0, 'failed' => 0 );
        $send = $sendId > 0 ? CjwNewsletterEditionSend::fetch( $sendId ) : null;
        if ( !is_object( $send ) )
            return array( 'outcome' => 'done', 'seconds' => 0, 'data' => $data + array( 'gone' => true ) );
        $status = (int)$send->attribute( 'status' );
        if ( $status === CjwNewsletterEditionSend::STATUS_ABORT )
            return array( 'outcome' => 'done', 'seconds' => 0, 'data' => $data + array( 'aborted' => true ) );
        if ( !in_array( $status, array( CjwNewsletterEditionSend::STATUS_MAILQUEUE_CREATED, CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_STARTED,
                                         CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_FINISHED ), true ) )
            return array( 'outcome' => 'done', 'seconds' => 0, 'data' => $data + array( 'status' => $status ) );

        CjwNewsletterQueueDelivery::markStale( $sendId, $now );
        CjwNewsletterLog::getInstance( true );
        $out = new CjwNewsletterJobOutput( false );
        $totals = array( 'sent' => 0, 'failed' => 0, 'finished' => 0, 'waiting' => 0 );
        $run = array( 'held' => false, 'throttled' => false );
        $due = CjwNewsletterDeliverability::dueItemCount( $sendId );
        if ( $due > 0 )
        {
            if ( $status === CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_FINISHED )
            {
                // items due again (a retry, an administrator's "send again"): the send is open again
                $send->setAttribute( 'status', CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_STARTED );
                $send->store();
            }
            $run = CjwNewsletterRunner::processSend( $send, $out, $totals, true, $onItem );
        }
        $data['sent'] = (int)$totals['sent'];
        $data['failed'] = (int)$totals['failed'];

        $send = CjwNewsletterEditionSend::fetch( $sendId );
        if ( !is_object( $send ) )
            return array( 'outcome' => 'done', 'seconds' => 0, 'data' => $data + array( 'gone' => true ) );
        $state = self::state( $send, $run, CjwNewsletterThrottle::now() );
        $seconds = CjwNewsletterDeliverySchedule::nextRun( $state, CjwNewsletterThrottle::now() );
        if ( $seconds !== null )
            return array( 'outcome' => 'defer', 'seconds' => (int)$seconds, 'data' => $data );

        // nothing left: the finishing step of the cronjob part
        if ( $state['complete'] && in_array( (int)$send->attribute( 'status' ), array( CjwNewsletterEditionSend::STATUS_MAILQUEUE_CREATED,
                                                                                         CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_STARTED ), true ) )
        {
            $send->setAttribute( 'status', CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_FINISHED );
            $send->store();
            CjwNewsletterExtensionPoints::call( 'sendFinished', array( $send, null ) );
            $data['finished'] = true;
        }
        return array( 'outcome' => 'done', 'seconds' => 0, 'data' => $data );
    }

    /**
     * The state of a send after a run, as CjwNewsletterDeliverySchedule::nextRun() reads it.
     *
     * @param CjwNewsletterEditionSend $send
     * @param array $run what CjwNewsletterRunner::processSend() returned (held, throttled)
     * @param int $now
     * @return array
     */
    static function state( $send, array $run, $now )
    {
        $sendId = (int)$send->attribute( 'id' );
        $transport = CjwNewsletterDeliverability::transportOf( $send );
        $db = eZDB::instance();
        $due = CjwNewsletterDeliverability::dueItemCount( $sendId );
        $rows = $db->arrayQuery( 'SELECT COUNT(*) AS c FROM cjwnl_edition_send_item WHERE edition_send_id = ' . $sendId
                                 . ' AND status = ' . CjwNewsletterEditionSendItem::STATUS_SENDING );
        $sending = isset( $rows[0]['c'] ) ? (int)$rows[0]['c'] : 0;
        $rows = $db->arrayQuery( 'SELECT next_retry FROM cjwnl_edition_send_item WHERE edition_send_id = ' . $sendId . ' AND status = '
                                 . CjwNewsletterEditionSendItem::STATUS_NEW . ' AND next_retry > ' . (int)$now . ' ORDER BY next_retry ASC',
                                 array( 'offset' => 0, 'limit' => 1 ) );
        $earliestRetry = isset( $rows[0]['next_retry'] ) ? (int)$rows[0]['next_retry'] : 0;

        // the rate limit: the next window that frees the transport (the next minute, or the next hour when the
        // hour's limit is used up)
        $throttled = !empty( $run['throttled'] ) || ( $due > 0 && CjwNewsletterThrottle::enabled() && CjwNewsletterThrottle::acquire( $transport, 1 ) === 0 );
        $windowNext = CjwNewsletterThrottle::windowStart( 'minute', $now ) + 60;
        $hourLimit = CjwNewsletterThrottle::limit( $transport, 'hour' );
        if ( $throttled && $hourLimit > 0 )
        {
            $states = CjwNewsletterThrottle::states();
            if ( isset( $states[$transport] ) && $states[$transport]['sent_hour'] >= $hourLimit )
                $windowNext = CjwNewsletterThrottle::windowStart( 'hour', $now ) + 3600;
        }

        $lastFinished = 0;
        $batches = CjwNewsletterSendBatch::fetchList( array( 'edition_send_id' => $sendId, 'channel' => 'email' ), 1, 0, array( 'batch_number' => 'desc' ) );
        if ( $batches && (int)$batches[0]->attribute( 'status' ) === CjwNewsletterDeliverability::BATCH_DONE )
            $lastFinished = (int)$batches[0]->attribute( 'finished' );

        return array(
            'aborted' => (int)$send->attribute( 'status' ) === CjwNewsletterEditionSend::STATUS_ABORT,
            'complete' => $send->isComplete(),
            'held' => !empty( $run['held'] ),
            'due_now' => $due,
            'sending' => $sending,
            'paused_until' => CjwNewsletterThrottle::pausedUntil( $transport ),
            'throttled' => $throttled,
            'window_start_next' => $windowNext,
            'last_batch_finished' => $lastFinished,
            'pause_between' => CjwNewsletterThrottle::enabled() ? CjwNewsletterThrottle::pauseBetweenBatches() : 0,
            'earliest_retry' => $earliestRetry );
    }
}

?>
