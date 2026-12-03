<?php
/**
 * File containing the CjwNewsletterExpQueue class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage queue
 */

/**
 * The job queue of the newsletter on expqueue (package se7enxweb/expqueue). Used only after
 * CjwNewsletterQueueDelivery::inEffect(), so the expqueue classes are there.
 *
 * @package cjw_newsletter
 * @subpackage queue
 */
class CjwNewsletterExpQueue implements CjwNewsletterQueue
{
    public function available()
    {
        return class_exists( 'expQueue' ) && expQueue::installed();
    }

    public function enqueue( $type, array $payload, array $options )
    {
        $job = expQueue::enqueue( $type, $payload, $options );
        return (string)$job->attribute( 'uuid' );
    }

    public function activeJobFor( $externalRef )
    {
        return $this->newest( array( 'external_ref' => (string)$externalRef, 'state' => expQueueJob::activeStates() ) );
    }

    public function lastJobFor( $externalRef )
    {
        return $this->newest( array( 'external_ref' => (string)$externalRef ) );
    }

    public function withLock( $code )
    {
        return expQueue::withLock( $code );
    }

    public function countsByState( array $types )
    {
        return $types ? expQueue::countBy( 'state', array( 'type' => array_values( $types ) ) ) : array();
    }

    /**
     * @param array $where conditions of expQueue::whereSql()
     * @return array|null the newest matching job as a hash
     */
    protected function newest( array $where )
    {
        $rows = expQueue::db()->arrayQuery( 'SELECT id FROM expqueue_job WHERE ' . expQueue::whereSql( $where ) . ' ORDER BY id DESC',
                                            array( 'offset' => 0, 'limit' => 1 ) );
        if ( !is_array( $rows ) || !isset( $rows[0] ) )
            return null;
        $row = array_change_key_case( $rows[0], CASE_LOWER );
        $job = expQueueJob::fetchByID( (int)$row['id'] );
        return $job ? self::describe( $job ) : null;
    }

    /**
     * @param expQueueJob $job
     * @return array uuid, type, state, external_ref, not_before, attempts, max_attempts, last_error
     */
    static function describe( $job )
    {
        return array(
            'uuid' => (string)$job->attribute( 'uuid' ),
            'type' => (string)$job->attribute( 'type' ),
            'state' => (string)$job->attribute( 'state' ),
            'external_ref' => (string)$job->attribute( 'external_ref' ),
            'not_before' => (int)$job->attribute( 'run_after' ),
            'attempts' => (int)$job->attribute( 'attempts' ),
            'max_attempts' => (int)$job->attribute( 'max_attempts' ),
            'last_error' => (string)$job->attribute( 'last_error' ) );
    }
}
