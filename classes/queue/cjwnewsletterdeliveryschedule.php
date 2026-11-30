<?php
/**
 * File containing the CjwNewsletterDeliverySchedule class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage queue
 */

/**
 * When the delivery job of a send runs next. A pure function of the state of the send after a batch, so that a job
 * that waits never holds a worker: it is deferred to the time the next batch may go.
 *
 * @package cjw_newsletter
 * @subpackage queue
 */
class CjwNewsletterDeliverySchedule
{
    /** seconds a held send waits before it is asked again */
    const HELD_WAIT = 60;
    /** seconds the job waits for items another run holds (they finish, or become unknown after the claim timeout) */
    const CLAIMED_WAIT = 60;

    /**
     * @param array $state aborted, complete, held (bool); due_now (items that may be sent now), sending (items
     *        claimed by another run); paused_until, window_start_next, last_batch_finished, earliest_retry (times);
     *        throttled (bool: the rate limit refused); pause_between (seconds)
     * @param int $now
     * @return int|null seconds to defer the job, null when the job is done
     */
    static function nextRun( array $state, $now )
    {
        $v = function ( $key ) use ( $state ) { return isset( $state[$key] ) ? $state[$key] : 0; };
        $now = (int)$now;
        if ( $v( 'aborted' ) || $v( 'complete' ) )
            return null;
        if ( $v( 'held' ) )
            return self::HELD_WAIT;

        // what keeps the next batch back however many items are due
        $blocks = array();
        if ( (int)$v( 'paused_until' ) > $now )
            $blocks[] = (int)$v( 'paused_until' );
        if ( $v( 'throttled' ) && (int)$v( 'window_start_next' ) > $now )
            $blocks[] = (int)$v( 'window_start_next' );
        if ( (int)$v( 'pause_between' ) > 0 && (int)$v( 'last_batch_finished' ) > 0 && (int)$v( 'last_batch_finished' ) + (int)$v( 'pause_between' ) > $now )
            $blocks[] = (int)$v( 'last_batch_finished' ) + (int)$v( 'pause_between' );

        if ( (int)$v( 'due_now' ) > 0 )
            return $blocks ? max( 1, min( $blocks ) - $now ) : 1;
        if ( (int)$v( 'earliest_retry' ) > $now )
            return (int)$v( 'earliest_retry' ) - $now;
        if ( (int)$v( 'sending' ) > 0 )
            return self::CLAIMED_WAIT;
        return null;
    }
}

?>
