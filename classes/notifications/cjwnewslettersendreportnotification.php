<?php
/**
 * File containing the CjwNewsletterSendReportNotification class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage notifications
 */

/**
 * Notification type newsletter.send_report: a thin adapter, the texts come from CjwNewsletterNotificationTexts.
 *
 * @package cjw_newsletter
 * @subpackage notifications
 */
class CjwNewsletterSendReportNotification extends CjwNewsletterNotificationType
{
    protected function type()
    {
        return CjwNewsletterNotificationTexts::TYPE_REPORT;
    }

    public function label()
    {
        return ezpI18n::tr( 'cjw_newsletter/notifications', 'Newsletter send report' );
    }
}
