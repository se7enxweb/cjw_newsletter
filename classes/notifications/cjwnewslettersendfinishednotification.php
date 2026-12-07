<?php
/**
 * File containing the CjwNewsletterSendFinishedNotification class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage notifications
 */

/**
 * Notification type newsletter.send_finished: a thin adapter, the texts come from CjwNewsletterNotificationTexts.
 *
 * @package cjw_newsletter
 * @subpackage notifications
 */
class CjwNewsletterSendFinishedNotification extends CjwNewsletterNotificationType
{
    protected function type()
    {
        return CjwNewsletterNotificationTexts::TYPE_FINISHED;
    }

    public function label()
    {
        return ezpI18n::tr( 'cjw_newsletter/notifications', 'Newsletter send finished' );
    }
}
