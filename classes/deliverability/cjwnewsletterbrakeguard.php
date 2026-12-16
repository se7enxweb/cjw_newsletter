<?php
/**
 * File containing the CjwNewsletterBrakeGuard class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage deliverability
 */

/**
 * The two checkpoints of the sending brake: before a send is processed and while it is running. A tripped send is
 * recorded once (one open pause row per send), the editors are told, and the send waits until the pause is resumed.
 *
 * The decision itself is CjwNewsletterBrake::evaluate(). With the brake off nothing here reads the database.
 *
 * @package cjw_newsletter
 * @subpackage deliverability
 */
class CjwNewsletterBrakeGuard
{
    /** Template of the alert mail: sets $subject and renders the plain text body. */
    const ALERT_TEMPLATE = 'design:newsletter/deliverability/mail/brake_alert.tpl';

    /** The page where a pause is resumed. */
    const RESUME_PATH = 'newsletter/throttle';

    /** @var CjwNewsletterSegmentDb|null test seam, else eZDB */
    public static $db = null;

    /** @var int|null test seam: the current time */
    public static $now = null;

    /** @var callable|null test seam: openLookup( int $sendId ): bool, whether the send has an unresumed pause */
    public static $openLookup = null;

    /** @var callable|null test seam: recorder( array $row ): void, stores the pause row */
    public static $recorder = null;

    /** @var callable|null test seam: alertMarker( int $sendId, int $time ): void, stores the alert time on the open row */
    public static $alertMarker = null;

    /** @var callable|null test seam: renderer( array $vars ): array( subject, text ) */
    public static $renderer = null;

    /** @var callable|null test seam: names( int $contentObjectId ): string */
    public static $names = null;

    /** @var callable|null test seam: logger( string $line ): void */
    public static $logger = null;

    /** @var int[] items seen per send id in this process */
    private static $counters = array();

    /** Forgets the item counters. */
    public static function reset()
    {
        self::$counters = array();
    }

    /**
     * @param object $sendObject a CjwNewsletterEditionSend
     * @return bool false when the send is paused or trips the brake now
     */
    public static function sendProcessAllowed( $sendObject )
    {
        return !self::check( $sendObject );
    }

    /**
     * Called for every item about to be sent; looks at the send on every n-th item.
     *
     * @param object $sendObject a CjwNewsletterEditionSend
     * @return bool true when the send has to stop for this run
     */
    public static function itemBeforeSend( $sendObject )
    {
        $settings = CjwNewsletterBrake::settings();
        if ( !$settings['enabled'] )
            return false;
        $sendId = (int)$sendObject->attribute( 'id' );
        self::$counters[$sendId] = ( isset( self::$counters[$sendId] ) ? self::$counters[$sendId] : 0 ) + 1;
        if ( self::$counters[$sendId] % $settings['checkEvery'] !== 0 )
            return false;
        return self::check( $sendObject, $settings );
    }

    /**
     * @param object $sendObject
     * @param array|null $settings as returned by CjwNewsletterBrake::settings()
     * @return bool true when the send is paused, or was paused by this call
     */
    protected static function check( $sendObject, $settings = null )
    {
        if ( $settings === null )
            $settings = CjwNewsletterBrake::settings();
        if ( !$settings['enabled'] )
            return false;

        $sendId = (int)$sendObject->attribute( 'id' );
        if ( self::isOpen( $sendId ) )
            return true;

        $db = self::db();
        $since = CjwNewsletterBrake::windowStart( $db, $sendId );
        $trip = CjwNewsletterBrake::evaluate( CjwNewsletterBrake::counts( $db, $sendId, $since ), $settings );
        if ( $trip === null )
            return false;

        // The row is stored first: when storing fails, no alert goes out and the next check retries.
        $now = self::now();
        self::record( array(
            'edition_send_id' => $sendId,
            'kind' => $trip['kind'],
            'rate_text' => (string)$trip['rate'],
            'threshold_text' => (string)$trip['threshold'],
            'sent_count' => (int)$trip['sent'],
            'event_count' => (int)$trip['events'],
            'window_start' => (int)$since,
            'tripped' => $now,
            'alerted' => 0,
            'resumed' => 0,
            'resumed_by' => 0,
            'note' => '',
        ) );
        if ( self::alert( $sendObject, $trip, $settings ) > 0 )
            self::markAlerted( $sendId, $now );
        else
            self::log( 'brake: no alert mail was sent for send ' . $sendId );
        return true;
    }

    /**
     * Tells the editors that the send was paused.
     *
     * @return int how many people were told: mails sent, or recipients of the notification
     */
    protected static function alert( $sendObject, array $trip, array $settings )
    {
        $sendId = (int)$sendObject->attribute( 'id' );
        $recipients = CjwNewsletterEditorRecipients::resolve( $settings['alertUserIds'], $settings['alertGroupIds'],
            $settings['alertCreator'] ? (int)$sendObject->attribute( 'creator_id' ) : 0, 'send' );
        if ( !$recipients )
        {
            self::log( 'brake: no alert recipient for send ' . $sendId );
            return 0;
        }

        // The notification service takes the event when it can; the mail is the way without it.
        if ( class_exists( 'CjwNewsletterNotificationHooks' ) && CjwNewsletterNotificationHooks::sendPaused( $sendObject, $trip + array( 'tripped' => self::now() ), $recipients ) )
            return count( $recipients );

        $vars = array(
            'edition_name' => self::nameOf( (int)$sendObject->attribute( 'edition_contentobject_id' ) ),
            'list_name' => self::nameOf( (int)$sendObject->attribute( 'list_contentobject_id' ) ),
            'kind' => $trip['kind'],
            'rate' => (string)$trip['rate'],
            'threshold' => (string)$trip['threshold'],
            'sent' => (int)$trip['sent'],
            'events' => (int)$trip['events'],
            'resume_path' => self::RESUME_PATH,
        );
        list( $subject, $text ) = self::$renderer !== null ? call_user_func( self::$renderer, $vars ) : self::render( $vars );
        return CjwNewsletterEditorMail::send( $recipients, $subject, $text );
    }

    /** Renders the alert template; the link is built from the base URL of the mail links, without credentials. */
    protected static function render( array $vars )
    {
        include_once( 'kernel/common/template.php' );
        $tpl = eZTemplate::factory();
        $path = $vars['resume_path'];
        eZURI::transformURI( $path, false, 'relative' );
        $vars['resume_url'] = ( class_exists( 'expMailToken' ) ? expMailToken::baseURL() : 'http://' . eZSys::hostname() ) . $path;
        foreach ( $vars as $name => $value )
            $tpl->setVariable( $name, $value );
        $text = $tpl->fetch( self::ALERT_TEMPLATE );
        $subject = $tpl->hasVariable( 'subject' ) ? (string)$tpl->variable( 'subject' ) : 'Newsletter send paused';
        return array( $subject, $text );
    }

    protected static function record( array $row )
    {
        if ( self::$recorder !== null )
        {
            call_user_func( self::$recorder, $row );
            return;
        }
        CjwNewsletterSendBrake::create( $row )->store();
    }

    protected static function markAlerted( $sendId, $time )
    {
        if ( self::$alertMarker !== null )
        {
            call_user_func( self::$alertMarker, $sendId, $time );
            return;
        }
        $row = CjwNewsletterSendBrake::fetchOpen( $sendId );
        if ( $row !== null )
        {
            $row->setAttribute( 'alerted', $time );
            $row->store();
        }
    }

    protected static function isOpen( $sendId )
    {
        if ( self::$openLookup !== null )
            return (bool)call_user_func( self::$openLookup, $sendId );
        return CjwNewsletterSendBrake::fetchOpen( $sendId ) !== null;
    }

    protected static function nameOf( $contentObjectId )
    {
        if ( self::$names !== null )
            return (string)call_user_func( self::$names, $contentObjectId );
        $object = eZContentObject::fetch( $contentObjectId );
        return $object ? (string)$object->attribute( 'name' ) : '';
    }

    protected static function db()
    {
        return self::$db !== null ? self::$db : new CjwNewsletterSegmentEzDb();
    }

    protected static function now()
    {
        return self::$now !== null ? (int)self::$now : time();
    }

    protected static function log( $line )
    {
        if ( self::$logger !== null )
            call_user_func( self::$logger, $line );
        elseif ( class_exists( 'CjwNewsletterLog' ) )
            CjwNewsletterLog::writeError( $line, 'CjwNewsletterBrakeGuard', 'brake' );
    }
}

?>
