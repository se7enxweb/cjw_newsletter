<?php
/**
 * File containing the CjwNewsletterNotificationType class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage notifications
 */

/**
 * Shared part of the five newsletter notification types: it turns the stored row and the viewer's view into the
 * names and the state the texts need, and leaves every wording to CjwNewsletterNotificationTexts. Loaded only
 * through the type registration of the kernel service.
 *
 * @package cjw_newsletter
 * @subpackage notifications
 */
abstract class CjwNewsletterNotificationType extends expUserNotificationBaseType
{
    /** @return string the type identifier, e.g. newsletter.send_finished */
    abstract protected function type();

    public function title( $notification, expUserNotificationView $view )
    {
        $r = $this->internal( $notification, $view );
        return $r['title'];
    }

    public function text( $notification, expUserNotificationView $view )
    {
        $r = $this->internal( $notification, $view );
        return $r['text'];
    }

    public function url( $notification, expUserNotificationView $view )
    {
        $r = $this->internal( $notification, $view );
        if ( $r['link'] === '' || !$view->mayLink( $this->id( $this->data( $notification ), 'edition_id' ) ) )
            return null;
        return $r['link'];
    }

    public function outwardText( array $event )
    {
        $data = isset( $event['data'] ) && is_array( $event['data'] ) ? $event['data'] : array();
        $adminUrl = isset( $event['adminUrl'] ) ? (string)$event['adminUrl'] : '';
        return CjwNewsletterNotificationTexts::outward( $this->type(), $data, $adminUrl, array( __CLASS__, 'translate' ) );
    }

    /**
     * @param string $source
     * @param array $params placeholder => value
     * @return string
     */
    public static function translate( $source, $params = array() )
    {
        return ezpI18n::tr( 'cjw_newsletter/notifications', $source, null, (array)$params );
    }

    /** @return array title, text, link, deleted of the notification for this viewer */
    protected function internal( $notification, expUserNotificationView $view )
    {
        $data = $this->data( $notification );
        $edition = $this->id( $data, 'edition_id' );
        $names = array(
            'edition' => $view->objectName( $edition ),
            'list' => $view->objectName( $this->id( $data, 'list_id' ) ),
            'requester' => $view->objectName( $this->id( $data, 'requester_id' ) ),
        );
        // Only a deleted edition marks the notification as deleted; one the viewer may not read just loses its name.
        if ( $view->state( $edition ) === expUserNotificationView::STATE_GONE )
            $names['deleted'] = true;
        else if ( $names['edition'] === null )
            $names['edition'] = '';
        return CjwNewsletterNotificationTexts::internal( $this->type(), $data, $names, array( __CLASS__, 'translate' ) );
    }

    private function data( $notification )
    {
        return is_object( $notification ) && method_exists( $notification, 'dataArray' ) ? (array)$notification->dataArray() : array();
    }

    private function id( array $data, $key )
    {
        return isset( $data[$key] ) ? (int)$data[$key] : 0;
    }
}
