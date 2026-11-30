<?php
/**
 * File containing the CjwNewsletterQueueCreateHandler class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage queue
 */

/**
 * The job cjw_newsletter.queue_create (payload: reason): the same run as the cronjob part that creates the queue
 * (CjwNewsletterRunner::queueCreate()): recurring and welcome-series sends, scheduled sends whose time has come, the
 * items of every send that waits. Each created send gets its delivery job from the extension point sendQueueCreated.
 *
 * @package cjw_newsletter
 * @subpackage queue
 */
class CjwNewsletterQueueCreateHandler extends expQueueHandlerBase
{
    /** seconds to wait when another run holds the lock of the queue creation */
    const LOCKED_WAIT = 30;

    /** @var callable|null ( $out, $by ) in place of CjwNewsletterRunner::queueCreate() (tests) */
    static $runner = null;

    public function validate( array $payload )
    {
        if ( array_keys( $payload ) !== array( 'reason' ) || !preg_match( '/^[a-z_]{1,32}$/', (string)$payload['reason'] ) )
            return 'the payload is the reason only (send, schedule, series)';
        return null;
    }

    public function describe( expQueueJob $job )
    {
        $payload = $job->payloadArray();
        return 'Create the newsletter queue (' . ( isset( $payload['reason'] ) ? (string)$payload['reason'] : '' ) . ')';
    }

    public function run( expQueueJob $job, expQueueContext $context )
    {
        $payload = $job->payloadArray();
        $result = self::create( isset( $payload['reason'] ) ? (string)$payload['reason'] : '' );
        if ( $result['outcome'] === 'defer' )
            return expQueueResult::defer( $result['seconds'], 'another run creates the queue' );
        return expQueueResult::done( $result['data'] );
    }

    /**
     * @param string $reason
     * @return array outcome (done|defer), seconds, data (the totals of the run)
     * @throws RuntimeException when the run failed (retried by the queue)
     */
    static function create( $reason )
    {
        $out = class_exists( 'CjwNewsletterJobOutput' ) ? new CjwNewsletterJobOutput( false ) : false;
        $totals = self::$runner !== null ? call_user_func( self::$runner, $out, 'queue' ) : CjwNewsletterRunner::queueCreate( $out, 'queue' );
        if ( !empty( $totals['locked'] ) )
            return array( 'outcome' => 'defer', 'seconds' => self::LOCKED_WAIT, 'data' => array() );
        if ( empty( $totals['ok'] ) )
        {
            $errors = isset( $totals['errors'] ) ? (array)$totals['errors'] : array();
            throw new RuntimeException( $errors ? (string)reset( $errors ) : 'the newsletter queue could not be created' );
        }
        $data = array( 'reason' => (string)$reason );
        foreach ( $totals as $key => $value )
            if ( is_int( $value ) )
                $data[$key] = $value;
        return array( 'outcome' => 'done', 'seconds' => 0, 'data' => $data );
    }
}

?>
