<?php
/**
 * File containing the CjwNewsletterNotifications class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage notifications
 */

/**
 * The bridge to the kernel's user notification service. The package runs on kernels without the service too, so
 * every caller asks first: notify() returns true when the event is handled (stored, or deliberately nothing to
 * store) and false when the caller has to take its previous path, e.g. send a mail.
 *
 * @package cjw_newsletter
 * @subpackage notifications
 */
class CjwNewsletterNotifications
{
    /** Source name the package passes to the service. */
    const SOURCE = 'newsletter';

    /**
     * Test seam: bool, replaces the whole availability check (kernel classes and package switch).
     *
     * @var bool|null
     */
    public static $available = null;

    /**
     * Test seam: array replacing the [NotificationSettings] block of cjw_newsletter.ini (key => value).
     *
     * @var array|null
     */
    public static $settings = null;

    /**
     * Test seam: callable( string $type, int[] $recipients, array $data, array $options ) replacing the service call.
     * It returns either an expUserNotificationResult (or any object with isEmpty() and skipped()) or an array
     * array( 'empty' => bool, 'skipped' => reasons ), where reasons holds strings or array( 'reason' => string ).
     *
     * @var callable|null
     */
    public static $sender = null;

    /**
     * Test seam: callable( string $line ) replacing the newsletter log.
     *
     * @var callable|null
     */
    public static $log = null;

    /**
     * Test seam: id of the anonymous user.
     *
     * @var int|null
     */
    public static $anonymousId = null;

    /**
     * Test seam: callable( string $type ): string[] replacing the resolved subscription channels of the type.
     *
     * @var callable|null
     */
    public static $channels = null;

    /** @var array type => bool, per request */
    private static $cache = array();

    /**
     * Clears the per request cache and all test seams.
     */
    public static function reset()
    {
        self::$cache = array();
        self::$available = null;
        self::$settings = null;
        self::$sender = null;
        self::$log = null;
        self::$anonymousId = null;
        self::$channels = null;
    }

    /**
     * Whether the service exists, knows the type and the package switch allows notifications. Cached per type for the
     * request.
     *
     * @param string $type e.g. 'newsletter.send_finished'
     * @return bool
     */
    public static function available( $type )
    {
        if ( self::$available !== null )
            return (bool)self::$available;
        $type = (string)$type;
        if ( !array_key_exists( $type, self::$cache ) )
        {
            self::$cache[$type] = self::switchEnabled()
                && class_exists( 'expUserNotificationService' )
                && class_exists( 'expUserNotificationTypeRegistry' )
                && expUserNotificationTypeRegistry::has( $type );
        }
        return self::$cache[$type];
    }

    /**
     * Hands one notification per recipient to the service.
     *
     * @param string $type
     * @param int[] $userIds recipients; the actor, the anonymous user, invalid ids and duplicates are dropped
     * @param array $data stored with the notification
     * @param int $actorId the user who caused the event and is left out, 0 for none
     * @param array $options optional reference, eventKey, contentObjectId, passed on to the service
     * @return bool true when the event is handled, false when the caller has to fall back
     */
    public static function notify( $type, array $userIds, array $data, $actorId = 0, array $options = array() )
    {
        $type = (string)$type;
        if ( !self::available( $type ) )
            return false;

        $recipients = self::recipients( $userIds, (int)$actorId );
        if ( $recipients === array() )
            return true;

        try
        {
            // A site that removed the type from every channel wants no notification and no replacement mail.
            if ( self::channelsOf( $type ) === array() )
                return true;

            // Outward channels are decided by the kernel switch and the newsletter guard, never here.
            $send = array( 'source' => self::SOURCE, 'actorId' => (int)$actorId, 'outward' => true );
            foreach ( array( 'reference', 'eventKey', 'contentObjectId' ) as $key )
                if ( isset( $options[$key] ) )
                    $send[$key] = $options[$key];

            $result = self::send( $type, $recipients, $data, $send );
            if ( self::isEmpty( $result ) && !self::hasReason( $result, array( 'actor', 'duplicate' ) ) )
            {
                self::write( 'notifications: ' . $type . ' stored nothing' );
                return false;
            }
            return true;
        }
        catch ( Throwable $e )
        {
            self::write( 'notifications: ' . $type . ' failed: ' . get_class( $e ) );
            return false;
        }
    }

    private static function recipients( array $userIds, $actorId )
    {
        $anonymous = self::anonymousId();
        $result = array();
        foreach ( $userIds as $id )
        {
            if ( !is_int( $id ) && !( is_string( $id ) && ctype_digit( $id ) ) )
                continue;
            $id = (int)$id;
            if ( $id <= 0 || $id === $actorId || $id === $anonymous || in_array( $id, $result, true ) )
                continue;
            $result[] = $id;
        }
        return $result;
    }

    private static function anonymousId()
    {
        if ( self::$anonymousId !== null )
            return (int)self::$anonymousId;
        return (int)eZINI::instance()->variable( 'UserSettings', 'AnonymousUserID' );
    }

    private static function switchEnabled()
    {
        $settings = self::$settings;
        if ( $settings === null )
        {
            $settings = array();
            $ini = eZINI::instance( 'cjw_newsletter.ini' );
            if ( $ini->hasVariable( 'NotificationSettings', 'Notifications' ) )
                $settings['Notifications'] = $ini->variable( 'NotificationSettings', 'Notifications' );
        }
        return ( isset( $settings['Notifications'] ) ? $settings['Notifications'] : 'enabled' ) !== 'disabled';
    }

    private static function channelsOf( $type )
    {
        if ( self::$channels !== null )
            return (array)call_user_func( self::$channels, $type );
        $resolved = expUserNotificationSubscriptions::resolve( $type );
        return $resolved['channels'];
    }

    private static function send( $type, array $recipients, array $data, array $options )
    {
        if ( self::$sender !== null )
            return call_user_func( self::$sender, $type, $recipients, $data, $options );
        return expUserNotificationService::notify( $type, $recipients, $data, $options );
    }

    private static function isEmpty( $result )
    {
        if ( is_array( $result ) )
            return !empty( $result['empty'] );
        return $result->isEmpty();
    }

    private static function hasReason( $result, array $reasons )
    {
        $skipped = is_array( $result ) ? ( isset( $result['skipped'] ) ? $result['skipped'] : array() ) : $result->skipped();
        foreach ( (array)$skipped as $entry )
        {
            $reason = is_array( $entry ) ? ( isset( $entry['reason'] ) ? $entry['reason'] : '' ) : $entry;
            if ( in_array( $reason, $reasons, true ) )
                return true;
        }
        return false;
    }

    /**
     * Writes one line to the newsletter log (or the test seam).
     *
     * @param string $line
     */
    public static function logLine( $line )
    {
        self::write( $line );
    }

    private static function write( $line )
    {
        if ( self::$log !== null )
        {
            call_user_func( self::$log, $line );
            return;
        }
        CjwNewsletterLog::writeError( $line, 'CjwNewsletterNotifications', 'notifications' );
    }
}
