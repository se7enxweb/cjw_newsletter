<?php
/**
 * File containing the CjwNewsletterNotificationOutwardGuard class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage notifications
 */

/**
 * The newsletter's guard for outward notifications (chat, SMS, push). The kernel asks it, without arguments, when a
 * message is queued and again when it is sent; only the exact answer true lets the message leave. It reads the
 * package switch [NotificationSettings] Outward of cjw_newsletter.ini, shipped "disabled". The package emits only
 * its five newsletter types under the source "newsletter", so the guard needs no type.
 *
 * @package cjw_newsletter
 * @subpackage notifications
 */
class CjwNewsletterNotificationOutwardGuard
{
    /**
     * Test seam: array replacing the [NotificationSettings] block (key => value), or a callable returning it.
     *
     * @var array|callable|null
     */
    public static $settings = null;

    /**
     * @return bool true only while Outward=enabled; false in every other case, also when reading the setting fails
     */
    public static function allows()
    {
        try
        {
            if ( self::$settings !== null )
            {
                $settings = is_callable( self::$settings ) ? call_user_func( self::$settings ) : self::$settings;
                $value = is_array( $settings ) && isset( $settings['Outward'] ) ? $settings['Outward'] : '';
            }
            else
            {
                $ini = eZINI::instance( 'cjw_newsletter.ini' );
                $value = $ini->hasVariable( 'NotificationSettings', 'Outward' ) ? $ini->variable( 'NotificationSettings', 'Outward' ) : '';
            }
            return $value === 'enabled';
        }
        catch ( Throwable $e )
        {
            return false;
        }
    }
}
