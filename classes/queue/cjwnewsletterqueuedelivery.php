<?php
/**
 * File containing the CjwNewsletterQueueDelivery class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage queue
 */

/**
 * Delivery of the newsletter sends through the job queue expqueue (cjw_newsletter.ini [QueueDeliverySettings],
 * doc/queue-delivery.md).
 *
 * In effect only when QueueDelivery=enabled, expqueue is active in the current siteaccess and its tables exist;
 * otherwise nothing is queued and the cronjob parts send as they always did. In effect, the creation of the queue
 * runs as a job when work becomes due (cjw_newsletter.queue_create), each send that has items gets one delivery job
 * (cjw_newsletter.deliver_send, one batch per run), and a subscription mail that failed for a temporary reason is
 * sent again by a job (cjw_newsletter.system_mail). Payloads carry ids only.
 *
 * Every producer here swallows a refusal of the queue (quota, busy lock): it is logged and the cronjob part that
 * sends the queue queues the delivery job again at its next run.
 *
 * The public static properties are test seams; reset() clears them.
 *
 * @package cjw_newsletter
 * @subpackage queue
 */
class CjwNewsletterQueueDelivery
{
    const TYPE_CREATE = 'cjw_newsletter.queue_create';
    const TYPE_DELIVER = 'cjw_newsletter.deliver_send';
    const TYPE_SYSTEM_MAIL = 'cjw_newsletter.system_mail';

    /** @var array|null [QueueDeliverySettings] in place of the INI file */
    static $settings = null;
    /** @var string[]|null the active extensions in place of eZExtension::activeExtensions() */
    static $activeExtensions = null;
    /** @var bool|null whether the expqueue tables exist, in place of expQueue::installed() */
    static $installed = null;
    /** @var CjwNewsletterQueue|null */
    static $queue = null;
    /** @var int|null the clock */
    static $now = null;
    /** @var callable|null receives the log lines in place of CjwNewsletterLog */
    static $logger = null;
    /** @var callable|null ( $sendId, $now, $timeout ) in place of CjwNewsletterDeliverability::markStaleClaims() */
    static $staleMarker = null;
    /** @var callable|null ( $sendId, $action ) in place of CjwNewsletterDeliverability::resolveUnknown() */
    static $resolver = null;
    /** @var callable|null ( $sendId ) the items waiting for a retry, in place of the database */
    static $retryWaiting = null;
    /** @var string|null the random id of the current request */
    static $requestId = null;

    protected static $defaults = array( 'QueueDelivery' => 'disabled', 'EditionClass' => 'bulk', 'SeriesClass' => 'interactive',
                                        'CreateClass' => 'editorial', 'ClaimTimeout' => '900' );

    /** Clears the test seams. */
    static function reset()
    {
        self::$settings = self::$activeExtensions = self::$installed = self::$queue = self::$now = null;
        self::$logger = self::$staleMarker = self::$resolver = self::$retryWaiting = self::$requestId = null;
    }

    // ------------------------------------------------------------------ settings and availability

    /**
     * @param string $name a key of [QueueDeliverySettings]
     * @return string
     */
    static function setting( $name )
    {
        $default = isset( self::$defaults[$name] ) ? self::$defaults[$name] : '';
        if ( self::$settings !== null )
            return isset( self::$settings[$name] ) ? (string)self::$settings[$name] : $default;
        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        return $ini->hasVariable( 'QueueDeliverySettings', $name ) ? trim( (string)$ini->variable( 'QueueDeliverySettings', $name ) ) : $default;
    }

    /**
     * @return int seconds after which a claimed item without a result is of unknown outcome
     */
    static function claimTimeout()
    {
        return max( 60, (int)self::setting( 'ClaimTimeout' ) );
    }

    /**
     * @return bool QueueDelivery=enabled (in effect or not)
     */
    static function switchedOn()
    {
        return self::setting( 'QueueDelivery' ) === 'enabled';
    }

    /**
     * @return string why the queue delivery is not in effect: disabled, not_active (expqueue is not active in the
     *         siteaccess), not_installed (its tables are missing); '' when it is in effect
     */
    static function reason()
    {
        if ( !self::switchedOn() )
            return 'disabled';
        $active = self::$activeExtensions;
        if ( $active === null )
            $active = class_exists( 'eZExtension' ) ? (array)eZExtension::activeExtensions() : array();
        if ( !in_array( 'expqueue', $active, true ) )
            return 'not_active';
        $installed = self::$installed;
        if ( $installed === null )
            $installed = class_exists( 'expQueue' ) && expQueue::installed();
        return $installed ? '' : 'not_installed';
    }

    /**
     * @return bool the newsletter hands its work to the job queue
     */
    static function inEffect()
    {
        return self::reason() === '';
    }

    /**
     * @return CjwNewsletterQueue
     */
    static function queue()
    {
        if ( self::$queue === null )
            self::$queue = new CjwNewsletterExpQueue();
        return self::$queue;
    }

    /**
     * @return int
     */
    static function now()
    {
        return self::$now !== null ? (int)self::$now : time();
    }

    // ------------------------------------------------------------------ delivery jobs

    /**
     * @param int $sendId
     * @return string the reference of the delivery jobs of a send
     */
    static function externalRef( $sendId )
    {
        return 'cjw_newsletter:send:' . (int)$sendId;
    }

    /**
     * @param CjwNewsletterEditionSend $send
     * @return string the priority class: SeriesClass for the step sends of a welcome series, else EditionClass
     */
    static function classFor( $send )
    {
        return (int)$send->attribute( 'series_step_id' ) > 0 ? self::setting( 'SeriesClass' ) : self::setting( 'EditionClass' );
    }

    /**
     * @param CjwNewsletterEditionSend $send
     * @return string the concurrency key: one per transport
     */
    static function resourceFor( $send )
    {
        return 'cjw_newsletter.' . CjwNewsletterThrottle::name( (string)$send->attribute( 'throttle_transport' ) );
    }

    /**
     * Makes sure the send has one delivery job: queues one unless a job of the send waits or runs, or the last one
     * is dead (then an administrator decides in the job queue).
     *
     * @param CjwNewsletterEditionSend $send
     * @return string|null the uuid of the job queued now, null when none was queued
     */
    static function ensureDelivery( $send )
    {
        if ( !is_object( $send ) || !self::inEffect() )
            return null;
        try
        {
            return self::queueDelivery( $send );
        }
        catch ( Exception $e )
        {
            self::log( 'The delivery job of send ' . (int)$send->attribute( 'id' ) . ' could not be queued: ' . $e->getMessage() );
            return null;
        }
    }

    /**
     * What the cronjob part that sends the queue does for an open send while the queue delivery is in effect: stale
     * claims become unknown, then the send gets its delivery job.
     *
     * @param CjwNewsletterEditionSend $send
     * @param int $now
     * @return string queued, active (a job waits or runs), dead (the last job is dead), failed (the queue refused)
     */
    static function dispatch( $send, $now )
    {
        $sendId = (int)$send->attribute( 'id' );
        self::markStale( $sendId, (int)$now );
        try
        {
            $queue = self::queue();
            if ( $queue->activeJobFor( self::externalRef( $sendId ) ) )
                return 'active';
            $last = $queue->lastJobFor( self::externalRef( $sendId ) );
            if ( $last && $last['state'] === 'dead' )
                return 'dead';
            return self::queueDelivery( $send ) !== null ? 'queued' : 'active';
        }
        catch ( Exception $e )
        {
            self::log( 'The delivery job of send ' . $sendId . ' could not be queued: ' . $e->getMessage() );
            return 'failed';
        }
    }

    /**
     * Turns the claims of a send older than the claim timeout into "unknown outcome".
     *
     * @return int the number of items
     */
    static function markStale( $sendId, $now )
    {
        if ( self::$staleMarker !== null )
            return (int)call_user_func( self::$staleMarker, (int)$sendId, (int)$now, self::claimTimeout() );
        return CjwNewsletterDeliverability::markStaleClaims( (int)$sendId, (int)$now, self::claimTimeout() );
    }

    /**
     * The check and the enqueue under the dispatcher lock, so that two processes never queue two jobs.
     *
     * @return string|null
     * @throws Exception when the queue refuses
     */
    protected static function queueDelivery( $send )
    {
        $queue = self::queue();
        $sendId = (int)$send->attribute( 'id' );
        $ref = self::externalRef( $sendId );
        return $queue->withLock( function () use ( $queue, $send, $sendId, $ref )
        {
            if ( $queue->activeJobFor( $ref ) )
                return null;
            $last = $queue->lastJobFor( $ref );
            if ( $last && $last['state'] === 'dead' )
                return null;
            return $queue->enqueue( self::TYPE_DELIVER, array( 'send_id' => $sendId ), array(
                'class' => self::classFor( $send ),
                'resource' => self::resourceFor( $send ),
                'external_ref' => $ref,
                // not a fixed key: a done job keeps its key for a day, and a send reopened by a retry needs a new job
                'idempotency_key' => 'cjwnl-send:' . $sendId . ':' . self::now() ) );
        } );
    }

    /**
     * Queues the creation of the newsletter queue (the same run as the cronjob part).
     *
     * @param string $reason send, schedule or series (shown in the job queue)
     * @param int $notBefore 0 = at once
     * @param string $key an idempotency key: events with the same key share one job
     * @return string|null the uuid, null when not in effect or refused
     */
    static function queueCreate( $reason, $notBefore = 0, $key = '' )
    {
        if ( !self::inEffect() )
            return null;
        $options = array( 'class' => self::setting( 'CreateClass' ) );
        if ( (int)$notBefore > 0 )
            $options['not_before'] = (int)$notBefore;
        if ( $key !== '' )
            $options['idempotency_key'] = (string)$key;
        try
        {
            return self::queue()->enqueue( self::TYPE_CREATE, array( 'reason' => (string)$reason ), $options );
        }
        catch ( Exception $e )
        {
            self::log( 'The creation of the newsletter queue (' . $reason . ') could not be queued: ' . $e->getMessage() );
            return null;
        }
    }

    // ------------------------------------------------------------------ subscription mails

    /**
     * @param array $result CjwNewsletterMail::sendEmail()
     * @return bool the mail failed for a reason that may pass (a 4xx reply, a mail server that could not be reached)
     */
    static function isTemporaryFailure( array $result )
    {
        if ( ( isset( $result['send_result'] ) && $result['send_result'] === true ) || !empty( $result['blocked'] ) )
            return false;
        $error = '';
        if ( isset( $result['send_error'] ) )
            $error = (string)$result['send_error'];
        elseif ( isset( $result['send_result'] ) && $result['send_result'] instanceof Exception )
            $error = $result['send_result']->getMessage();
        $kind = isset( $result['bounce_kind'] ) ? (string)$result['bounce_kind'] : CjwNewsletterBounce::kindOfCode( $error );
        if ( $kind === CjwNewsletterBounce::SOFT )
            return true;
        if ( $kind === CjwNewsletterBounce::HARD || $kind === CjwNewsletterBounce::COMPLAINT )
            return false;
        return (bool)preg_match( '/could not connect|connection (refused|timed out|reset|closed)|timed out|temporar/i', $error );
    }

    /**
     * @param string $template the template of CjwNewsletterUser::sendSubcriptionMail()
     * @return string|null confirmation, information or null for another template
     */
    static function mailOfTemplate( $template )
    {
        $map = array( 'design:newsletter/mail/subscription_confirmation.tpl' => 'confirmation',
                      'design:newsletter/mail/subscription_information.tpl' => 'information' );
        return isset( $map[$template] ) ? $map[$template] : null;
    }

    /**
     * @param string $mail confirmation or information
     * @return string|null its template
     */
    static function templateOfMail( $mail )
    {
        $map = array( 'confirmation' => 'design:newsletter/mail/subscription_confirmation.tpl',
                      'information' => 'design:newsletter/mail/subscription_information.tpl' );
        return isset( $map[$mail] ) ? $map[$mail] : null;
    }

    /**
     * Hands a subscription mail that failed for a temporary reason to a job that sends it again. Once per request
     * and mail: a reload of the page asks again, a retry of the job does not.
     *
     * @param int $newsletterUserId
     * @param string $mail confirmation or information
     * @param array $result CjwNewsletterMail::sendEmail() of the failed attempt
     * @return string|null the uuid of the job, null when nothing was queued
     */
    static function retrySubscriptionMail( $newsletterUserId, $mail, array $result )
    {
        if ( self::templateOfMail( $mail ) === null || !self::isTemporaryFailure( $result ) || !self::inEffect() )
            return null;
        $request = self::requestId();
        try
        {
            return self::queue()->enqueue( self::TYPE_SYSTEM_MAIL,
                array( 'newsletter_user_id' => (int)$newsletterUserId, 'mail' => (string)$mail, 'request' => $request ),
                array( 'class' => 'interactive', 'idempotency_key' => 'cjwnl-mail:' . (int)$newsletterUserId . ':' . $mail . ':' . $request ) );
        }
        catch ( Exception $e )
        {
            self::log( 'The ' . $mail . ' mail of newsletter user ' . (int)$newsletterUserId . ' could not be queued: ' . $e->getMessage() );
            return null;
        }
    }

    /**
     * @return string a random id of the current request
     */
    static function requestId()
    {
        if ( self::$requestId === null )
            self::$requestId = bin2hex( random_bytes( 8 ) );
        return self::$requestId;
    }

    // ------------------------------------------------------------------ the state of a send, unknown items

    /**
     * The queue state of a send for the statistic templates.
     *
     * @param CjwNewsletterEditionSend $send
     * @return array mode (cron|queue), reason, job (hash or null; last_error is its first line), counts (new,
     *         sending, sent, retry, closed, unknown)
     */
    static function sendState( $send )
    {
        $sendId = (int)$send->attribute( 'id' );
        $stat = (array)$send->attribute( 'send_items_statistic' );
        $get = function ( $key ) use ( $stat ) { return isset( $stat[$key] ) ? (int)$stat[$key] : 0; };
        $retry = self::$retryWaiting !== null ? (int)call_user_func( self::$retryWaiting, $sendId ) : self::retryWaitingCount( $sendId );
        $state = array( 'mode' => self::inEffect() ? 'queue' : 'cron', 'reason' => self::reason(), 'job' => null,
                        'counts' => array( 'sending' => $get( 'items_sending' ), 'sent' => $get( 'items_send' ), 'retry' => $retry,
                                           'closed' => $get( 'items_abort' ), 'unknown' => $get( 'items_unknown' ),
                                           'new' => max( 0, $get( 'items_not_send' ) - $retry ) ) );
        if ( $state['mode'] === 'queue' )
        {
            try
            {
                $job = self::queue()->lastJobFor( self::externalRef( $sendId ) );
            }
            catch ( Exception $e )
            {
                $job = null;
            }
            if ( $job )
            {
                $lines = preg_split( '/\r?\n/', trim( (string)$job['last_error'] ) );
                $job['last_error'] = (string)$lines[0];
                $state['job'] = $job;
            }
        }
        return $state;
    }

    /**
     * @return int the new items of a send that wait for a retry
     */
    protected static function retryWaitingCount( $sendId )
    {
        $rows = eZDB::instance()->arrayQuery( 'SELECT COUNT(*) AS c FROM cjwnl_edition_send_item WHERE edition_send_id = ' . (int)$sendId
            . ' AND status = ' . CjwNewsletterEditionSendItem::STATUS_NEW . ' AND next_retry > ' . self::now() );
        return isset( $rows[0]['c'] ) ? (int)$rows[0]['c'] : 0;
    }

    /**
     * Reads the console options about items of unknown outcome (--unknown, --resolve-unknown=<send>, --action=).
     *
     * @param array $options
     * @return array mode (none, list, resolve, error), send_id, action, error
     */
    static function unknownRequest( array $options )
    {
        $request = array( 'mode' => 'none', 'send_id' => 0, 'action' => '', 'error' => '' );
        $resolve = isset( $options['resolve-unknown'] ) ? $options['resolve-unknown'] : null;
        $action = isset( $options['action'] ) ? $options['action'] : null;
        if ( $resolve !== null && $resolve !== false && $resolve !== '' )
        {
            if ( !ctype_digit( (string)$resolve ) || (int)$resolve < 1 )
                return array( 'mode' => 'error', 'error' => '--resolve-unknown needs the id of a send.' ) + $request;
            if ( !in_array( (string)$action, array( 'resend', 'close' ), true ) )
                return array( 'mode' => 'error', 'send_id' => (int)$resolve, 'error' => '--resolve-unknown needs --action=resend or --action=close.' ) + $request;
            return array( 'mode' => 'resolve', 'send_id' => (int)$resolve, 'action' => (string)$action, 'error' => '' );
        }
        if ( $action !== null && $action !== false && $action !== '' )
            return array( 'mode' => 'error', 'error' => '--action needs --resolve-unknown=<send id>.' ) + $request;
        if ( !empty( $options['unknown'] ) )
            $request['mode'] = 'list';
        return $request;
    }

    /**
     * Resolves the items of unknown outcome of a send (admin view, console).
     *
     * @param int $sendId
     * @param string $action resend or close
     * @return int the number of items
     */
    static function resolveUnknown( $sendId, $action )
    {
        if ( self::$resolver !== null )
            return (int)call_user_func( self::$resolver, (int)$sendId, (string)$action );
        return CjwNewsletterDeliverability::resolveUnknown( (int)$sendId, (string)$action );
    }

    /**
     * @param string $message
     */
    static function log( $message )
    {
        if ( self::$logger !== null )
        {
            call_user_func( self::$logger, (string)$message );
            return;
        }
        if ( class_exists( 'CjwNewsletterLog' ) )
            CjwNewsletterLog::writeError( (string)$message, 'CjwNewsletterQueueDelivery', 'queue' );
    }
}

?>
