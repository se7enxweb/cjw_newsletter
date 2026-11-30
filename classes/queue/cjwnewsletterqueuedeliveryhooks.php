<?php
/**
 * File containing the CjwNewsletterQueueDeliveryHooks class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage queue
 */

/**
 * The extension point handler of the queue delivery ([ExtensionPointSettings] Handlers[]=CjwNewsletterQueueDeliveryHooks,
 * after the welcome series). Every method returns at once when the queue delivery is not in effect, and a refusal of
 * the queue is logged, never thrown: the send form and the subscription work as without the queue, and the cronjob
 * parts pick the work up.
 *
 *  - sendFormStored: a send now queues the creation of the queue at once, a scheduled send at its time;
 *  - subscriptionStatusChanged: a subscriber who enters a welcome series whose first step has no delay queues the
 *    creation of the queue at the start of the next minute (all approvals of a minute share one job);
 *  - sendQueueCreated: the send gets its delivery job;
 *  - dashboardSummary: the switch, whether it is in effect (and why not) and the jobs of the newsletter per state.
 *
 * @package cjw_newsletter
 * @subpackage queue
 */
class CjwNewsletterQueueDeliveryHooks
{
    /** @var callable|null ( $listContentObjectId ) the delay in days of the first step of the list's active series,
     *       null when it has none (tests) */
    static $firstStepDelay = null;
    /** @var callable|null () the items of unknown outcome of all sends (tests) */
    static $unknownCount = null;

    static function sendFormStored( $sendObject, $http, $objectVersion )
    {
        if ( !is_object( $sendObject ) || !CjwNewsletterQueueDelivery::inEffect() )
            return;
        $status = (int)$sendObject->attribute( 'status' );
        $at = (int)$sendObject->attribute( 'mailqueue_process_scheduled' );
        if ( $status === CjwNewsletterEditionSend::STATUS_WAIT_FOR_SCHEDULE && $at > CjwNewsletterQueueDelivery::now() )
            // sends scheduled for the same second share the job; it does not start before that time
            CjwNewsletterQueueDelivery::queueCreate( 'schedule', $at, 'cjwnl-create:at:' . $at );
        elseif ( $status === CjwNewsletterEditionSend::STATUS_WAIT_FOR_PROCESS || $status === CjwNewsletterEditionSend::STATUS_WAIT_FOR_SCHEDULE )
            CjwNewsletterQueueDelivery::queueCreate( 'send' );
    }

    static function subscriptionStatusChanged( $subscription, $oldStatus, $bulk )
    {
        if ( $bulk || !is_object( $subscription ) || !CjwNewsletterQueueDelivery::inEffect() )
            return;
        $approved = 2; // CjwNewsletterSubscription::STATUS_APPROVED
        if ( (int)$subscription->attribute( 'status' ) !== $approved || ( $oldStatus !== null && (int)$oldStatus === $approved ) )
            return;
        $delay = self::firstStepDelay( (int)$subscription->attribute( 'list_contentobject_id' ) );
        if ( $delay === null || $delay > 0 )
            return;
        // the job of a minute starts at the start of the next one, so it is still waiting for every approval of its
        // minute: they share it through the key
        $minute = (int)floor( CjwNewsletterQueueDelivery::now() / 60 );
        CjwNewsletterQueueDelivery::queueCreate( 'series', ( $minute + 1 ) * 60, 'cjwnl-create:' . $minute );
    }

    static function sendQueueCreated( $sendObject, $cli )
    {
        if ( is_object( $sendObject ) && CjwNewsletterQueueDelivery::inEffect() )
            CjwNewsletterQueueDelivery::ensureDelivery( $sendObject );
    }

    static function dashboardSummary( $summary )
    {
        $inEffect = CjwNewsletterQueueDelivery::inEffect();
        $jobs = array();
        if ( $inEffect )
        {
            try
            {
                $jobs = CjwNewsletterQueueDelivery::queue()->countsByState( array( CjwNewsletterQueueDelivery::TYPE_CREATE,
                    CjwNewsletterQueueDelivery::TYPE_DELIVER, CjwNewsletterQueueDelivery::TYPE_SYSTEM_MAIL ) );
            }
            catch ( Exception $e )
            {
                $jobs = array();
            }
        }
        return array( 'switched_on' => CjwNewsletterQueueDelivery::switchedOn(), 'in_effect' => $inEffect,
                      'reason' => CjwNewsletterQueueDelivery::reason(), 'jobs' => $jobs,
                      'unknown' => $inEffect || CjwNewsletterQueueDelivery::switchedOn() ? self::unknownCount() : 0 );
    }

    /**
     * @return int|null the delay in days of the first step of the active series of a list, null without one
     */
    static function firstStepDelay( $listContentObjectId )
    {
        if ( self::$firstStepDelay !== null )
            return call_user_func( self::$firstStepDelay, (int)$listContentObjectId );
        $series = CjwNewsletterSeries::fetchByList( (int)$listContentObjectId );
        if ( !$series || $series->isPaused() )
            return null;
        $steps = $series->steps();
        return $steps ? (int)$steps[0]->attribute( 'delay_days' ) : null;
    }

    /**
     * @return int the items of unknown outcome of all sends
     */
    protected static function unknownCount()
    {
        if ( self::$unknownCount !== null )
            return (int)call_user_func( self::$unknownCount );
        $count = 0;
        foreach ( CjwNewsletterDeliverability::unknownSends() as $row )
            $count += $row['count'];
        return $count;
    }
}

?>
