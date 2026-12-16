<?php
/**
 * File containing the CjwNewsletterNotificationHooks class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage notifications
 */

/**
 * The extension-point handler of the notification events. It is registered in cjw_newsletter.ini under
 * [ExtensionPointSettings] Handlers[]; the events are added to it one by one.
 *
 * @package cjw_newsletter
 * @subpackage notifications
 */
class CjwNewsletterNotificationHooks
{
    /**
     * A send finished: tell the user who made it, with the counts. Welcome-series steps and sends over another
     * channel than e-mail notify nobody. Never throws into the queue runner.
     *
     * @param object $sendObject the finished send (CjwNewsletterEditionSend)
     * @param mixed $cli the runner's console output
     */
    public static function sendFinished( $sendObject, $cli = null )
    {
        try
        {
            $channel = (string)$sendObject->attribute( 'channel' );
            if ( ( $channel !== '' && $channel !== 'email' ) || (int)$sendObject->attribute( 'series_step_id' ) !== 0 )
                return;

            $sendId = (int)$sendObject->attribute( 'id' );
            $creatorId = (int)$sendObject->attribute( 'creator_id' );
            $type = CjwNewsletterNotificationTexts::TYPE_FINISHED;
            if ( !CjwNewsletterNotifications::available( $type ) )
                return;

            $recipients = CjwNewsletterEditorRecipients::resolve( array(), array(), $creatorId, 'send' );
            if ( $recipients === array() )
            {
                CjwNewsletterNotifications::logLine( 'notifications: no recipient for send_finished of send ' . $sendId );
                return;
            }

            $statistic = (array)$sendObject->attribute( 'send_items_statistic' );
            $editionId = (int)$sendObject->attribute( 'edition_contentobject_id' );
            $data = array(
                'send_id' => $sendId,
                'edition_id' => $editionId,
                'list_id' => (int)$sendObject->attribute( 'list_contentobject_id' ),
                'sent' => isset( $statistic['items_send'] ) ? (int)$statistic['items_send'] : 0,
                'failed' => isset( $statistic['items_abort'] ) ? (int)$statistic['items_abort'] : 0,
                'report_link' => in_array( $creatorId, CjwNewsletterEditorRecipients::resolve( array(), array(), $creatorId, 'statistics' ), true ),
            );

            // The maker is the recipient, so no actor is left out. There is no mail to fall back to for this event.
            CjwNewsletterNotifications::notify( $type, $recipients, $data, 0,
                array( 'reference' => 'send:' . $sendId, 'contentObjectId' => $editionId, 'eventKey' => 'send_finished:' . $sendId ) );
        }
        catch ( Throwable $e )
        {
            try
            {
                CjwNewsletterNotifications::logLine( 'notifications: send_finished failed: ' . get_class( $e ) );
            }
            catch ( Throwable $ignored )
            {
            }
        }
    }

    /**
     * Test seam: callable( int $sendId ): object|null replacing CjwNewsletterEditionSend::fetch() in sendResumed().
     *
     * @var callable|null
     */
    public static $sendLookup = null;

    /**
     * The brake paused a send: tell the alert recipients through the notification service.
     *
     * @param object $sendObject the paused send (CjwNewsletterEditionSend)
     * @param array $trip kind, rate, threshold, sent, events as returned by CjwNewsletterBrake::evaluate()
     * @param int[] $recipients the alert recipients
     * @return bool true when the service handled the event, false when the caller has to send its mail
     */
    public static function sendPaused( $sendObject, array $trip, array $recipients )
    {
        try
        {
            $sendId = (int)$sendObject->attribute( 'id' );
            $editionId = (int)$sendObject->attribute( 'edition_contentobject_id' );
            $data = array(
                'send_id' => $sendId,
                'edition_id' => $editionId,
                'list_id' => (int)$sendObject->attribute( 'list_contentobject_id' ),
                'kind' => (string)$trip['kind'],
                'rate' => (string)$trip['rate'],
                'threshold' => (string)$trip['threshold'],
                'sent' => (int)$trip['sent'],
                'events' => (int)$trip['events'],
            );
            return CjwNewsletterNotifications::notify( CjwNewsletterNotificationTexts::TYPE_PAUSED, $recipients, $data, 0,
                array( 'reference' => 'send:' . $sendId, 'contentObjectId' => $editionId, 'eventKey' => 'send_paused:' . $sendId . ':' . ( isset( $trip['tripped'] ) ? (int)$trip['tripped'] : time() ) ) );
        }
        catch ( Throwable $e )
        {
            self::logFailure( 'send_paused', $e );
            return false;
        }
    }

    /**
     * A paused send was resumed: tell the alert recipients except the person who resumed it. There is no mail for
     * this event, so nothing falls back. Never throws.
     *
     * @param int $sendId
     * @param int $userId the person who resumed, 0 for the console (nobody is left out)
     */
    public static function sendResumed( $sendId, $userId )
    {
        try
        {
            $sendObject = self::$sendLookup !== null
                ? call_user_func( self::$sendLookup, (int)$sendId )
                : CjwNewsletterEditionSend::fetch( (int)$sendId );
            if ( !is_object( $sendObject ) )
                return;

            $settings = CjwNewsletterBrake::settings();
            $recipients = CjwNewsletterEditorRecipients::resolve( $settings['alertUserIds'], $settings['alertGroupIds'],
                $settings['alertCreator'] ? (int)$sendObject->attribute( 'creator_id' ) : 0, 'send' );
            if ( $recipients === array() )
                return;

            $editionId = (int)$sendObject->attribute( 'edition_contentobject_id' );
            $data = array(
                'send_id' => (int)$sendId,
                'edition_id' => $editionId,
                'list_id' => (int)$sendObject->attribute( 'list_contentobject_id' ),
                'by_console' => (int)$userId === 0,
            );
            CjwNewsletterNotifications::notify( CjwNewsletterNotificationTexts::TYPE_RESUMED, $recipients, $data, (int)$userId,
                array( 'reference' => 'send:' . (int)$sendId, 'contentObjectId' => $editionId, 'eventKey' => 'send_resumed:' . (int)$sendId . ':' . time() ) );
        }
        catch ( Throwable $e )
        {
            self::logFailure( 'send_resumed', $e );
        }
    }

    /**
     * The report of a finished send is due: tell the report recipients through the notification service.
     *
     * @param int $sendId
     * @param array $report as returned by CjwNewsletterStatisticsReport::send()
     * @param int[] $recipients
     * @return bool true when the service handled the event, false when the caller has to send its mail
     */
    public static function sendReport( $sendId, array $report, array $recipients )
    {
        try
        {
            $editionId = isset( $report['edition']['object_id'] ) ? (int)$report['edition']['object_id'] : 0;
            $data = array(
                'send_id' => (int)$sendId,
                'edition_id' => $editionId,
                'list_id' => isset( $report['list']['object_id'] ) ? (int)$report['list']['object_id'] : 0,
                'sent' => isset( $report['sent'] ) ? (int)$report['sent'] : 0,
                'delivered' => isset( $report['delivered'] ) ? (int)$report['delivered'] : 0,
                'bounced' => isset( $report['bounced'] ) ? (int)$report['bounced'] : 0,
                'unique_opens' => isset( $report['unique_opens'] ) ? (int)$report['unique_opens'] : 0,
                'unique_clicks' => isset( $report['unique_clicks'] ) ? (int)$report['unique_clicks'] : 0,
                'unsubscribes' => isset( $report['unsubscribes'] ) ? (int)$report['unsubscribes'] : 0,
                'tracking_mode' => isset( $report['tracking_mode'] ) ? (int)$report['tracking_mode'] : 0,
            );
            return CjwNewsletterNotifications::notify( CjwNewsletterNotificationTexts::TYPE_REPORT, $recipients, $data, 0,
                array( 'reference' => 'send:' . (int)$sendId, 'contentObjectId' => $editionId, 'eventKey' => 'send_report:' . (int)$sendId ) );
        }
        catch ( Throwable $e )
        {
            self::logFailure( 'send_report', $e );
            return false;
        }
    }

    /**
     * An approval request was made: tell the approvers who may approve, except the requester, through the
     * notification service.
     *
     * @param object $approval the request (CjwNewsletterApproval)
     * @param int[] $approvers the approvers of the request
     * @param int $requesterId who asked
     * @return bool true when the service handled the event, false when the caller has to use the collaboration
     *         notification
     */
    public static function approvalNeeded( $approval, array $approvers, $requesterId )
    {
        try
        {
            $type = CjwNewsletterNotificationTexts::TYPE_APPROVAL;
            if ( !CjwNewsletterNotifications::available( $type ) )
                return false;

            $recipients = array_values( array_diff(
                CjwNewsletterEditorRecipients::resolve( $approvers, array(), 0, 'approve' ), array( (int)$requesterId ) ) );
            if ( $recipients === array() )
                return false;

            $approvalId = (int)$approval->attribute( 'id' );
            $editionId = (int)$approval->attribute( 'edition_contentobject_id' );
            $data = array(
                'approval_id' => $approvalId,
                'edition_id' => $editionId,
                'version' => (int)$approval->attribute( 'edition_contentobject_version' ),
                'list_id' => (int)$approval->attribute( 'list_contentobject_id' ),
                'requester_id' => (int)$requesterId,
            );
            return CjwNewsletterNotifications::notify( $type, $recipients, $data, (int)$requesterId,
                array( 'reference' => 'approval:' . $approvalId, 'contentObjectId' => $editionId, 'eventKey' => 'approval_needed:' . $approvalId ) );
        }
        catch ( Throwable $e )
        {
            self::logFailure( 'approval_needed', $e );
            return false;
        }
    }

    private static function logFailure( $name, Throwable $e )
    {
        try
        {
            CjwNewsletterNotifications::logLine( 'notifications: ' . $name . ' failed: ' . get_class( $e ) );
        }
        catch ( Throwable $ignored )
        {
        }
    }
}
