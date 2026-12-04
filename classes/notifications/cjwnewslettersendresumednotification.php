<?php
/**
 * File containing the CjwNewsletterSendResumedNotification class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage notifications
 */

/**
 * Notification type newsletter.send_resumed: a thin adapter, the texts come from CjwNewsletterNotificationTexts.
 *
 * @package cjw_newsletter
 * @subpackage notifications
 */
class CjwNewsletterSendResumedNotification extends CjwNewsletterNotificationType
{
    protected function type()
    {
        return CjwNewsletterNotificationTexts::TYPE_RESUMED;
    }

    public function label()
    {
        return ezpI18n::tr( 'cjw_newsletter/notifications', 'Newsletter send resumed' );
    }
}
