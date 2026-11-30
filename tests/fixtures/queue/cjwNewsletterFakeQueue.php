<?php
/**
 * A job queue in memory for the queue delivery tests: records what is queued, answers the job lookups from a list
 * the test sets, and can be told to refuse (as expqueue does when a quota is reached or the lock is busy).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once dirname( __DIR__, 3 ) . '/classes/queue/cjwnewsletterqueue.php';

class cjwNewsletterFakeQueue implements CjwNewsletterQueue
{
    /** @var array[] each hash( type, payload, options ) */
    public $enqueued = array();
    /** @var array[] the jobs the lookups see: hash( uuid, type, state, external_ref, not_before, attempts, last_error ), oldest first */
    public $jobs = array();
    /** @var string|null the message of the exception enqueue() and withLock() throw */
    public $refuse = null;
    public $locks = 0;
    public $available = true;

    public function available()
    {
        return $this->available;
    }

    public function enqueue( $type, array $payload, array $options )
    {
        if ( $this->refuse !== null )
            throw new RuntimeException( $this->refuse );
        $this->enqueued[] = array( 'type' => $type, 'payload' => $payload, 'options' => $options );
        $uuid = sprintf( '00000000-0000-4000-8000-%012d', count( $this->enqueued ) );
        $this->jobs[] = array( 'uuid' => $uuid, 'type' => $type, 'state' => 'ready',
                               'external_ref' => isset( $options['external_ref'] ) ? $options['external_ref'] : '',
                               'not_before' => isset( $options['not_before'] ) ? (int)$options['not_before'] : 0,
                               'attempts' => 0, 'max_attempts' => 5, 'last_error' => '' );
        return $uuid;
    }

    public function activeJobFor( $externalRef )
    {
        foreach ( array_reverse( $this->jobs ) as $job )
            if ( $job['external_ref'] === $externalRef && in_array( $job['state'], array( 'queued', 'ready', 'running', 'retry', 'held' ), true ) )
                return $job;
        return null;
    }

    public function lastJobFor( $externalRef )
    {
        foreach ( array_reverse( $this->jobs ) as $job )
            if ( $job['external_ref'] === $externalRef )
                return $job;
        return null;
    }

    public function withLock( $code )
    {
        if ( $this->refuse !== null )
            throw new RuntimeException( $this->refuse );
        $this->locks++;
        return call_user_func( $code );
    }

    public function countsByState( array $types )
    {
        $out = array();
        foreach ( $this->jobs as $job )
            if ( in_array( $job['type'], $types, true ) )
                $out[$job['state']] = ( isset( $out[$job['state']] ) ? $out[$job['state']] : 0 ) + 1;
        return $out;
    }

    /** @return array[] the queued jobs of one type */
    public function ofType( $type )
    {
        return array_values( array_filter( $this->enqueued, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) );
    }
}

/** A send as far as the queue delivery reads it: attribute() over a hash. */
class cjwNewsletterFakeSend
{
    public $row;

    public function __construct( array $row )
    {
        $this->row = $row + array( 'id' => 7, 'status' => 1, 'series_step_id' => 0, 'throttle_transport' => 'file',
                                   'mailqueue_process_scheduled' => 0, 'list_contentobject_id' => 347 );
    }

    public function attribute( $name )
    {
        return isset( $this->row[$name] ) ? $this->row[$name] : null;
    }
}
