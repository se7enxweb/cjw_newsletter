<?php
/**
 * File containing the CjwNewsletterSendPausedNotification class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage notifications
 */

/**
 * Notification type newsletter.send_paused: a thin adapter, the texts come from CjwNewsletterNotificationTexts.
 *
 * @package cjw_newsletter
 * @subpackage notifications
 */
class CjwNewsletterSendPausedNotification extends CjwNewsletterNotificationType
{
    protected function type()
    {
        return CjwNewsletterNotificationTexts::TYPE_PAUSED;
    }

    public function label()
    {
        return ezpI18n::tr( 'cjw_newsletter/notifications', 'Newsletter send paused' );
    }
}
