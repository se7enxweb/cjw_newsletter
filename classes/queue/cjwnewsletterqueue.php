<?php
/**
 * File containing the CjwNewsletterQueue interface
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage queue
 */

/**
 * What the newsletter needs of a job queue. The implementation for expqueue is CjwNewsletterExpQueue; the tests use a
 * queue in memory. A job is described by a hash: uuid, type, state, external_ref, not_before, attempts,
 * max_attempts, last_error.
 *
 * @package cjw_newsletter
 * @subpackage queue
 */
interface CjwNewsletterQueue
{
    /**
     * @return bool whether jobs can be queued
     */
    public function available();

    /**
     * Queues a job.
     *
     * @param string $type
     * @param array $payload ids only, never an address
     * @param array $options class, resource, external_ref, idempotency_key, not_before
     * @return string the uuid of the job (of the existing one for a known idempotency key)
     * @throws Exception when the queue refuses (quota, busy lock, unknown type)
     */
    public function enqueue( $type, array $payload, array $options );

    /**
     * @param string $externalRef
     * @return array|null the newest job with this reference that waits or runs
     */
    public function activeJobFor( $externalRef );

    /**
     * @param string $externalRef
     * @return array|null the newest job with this reference, whatever its state
     */
    public function lastJobFor( $externalRef );

    /**
     * Runs $code with the queue's dispatcher lock held (across processes and hosts).
     *
     * @param callable $code
     * @return mixed what $code returns
     * @throws Exception when the lock cannot be taken
     */
    public function withLock( $code );

    /**
     * @param string[] $types
     * @return array state => number of jobs of these types
     */
    public function countsByState( array $types );
}
