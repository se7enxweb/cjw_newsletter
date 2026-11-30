<?php
/**
 * Subscription events for the GraphQL API's event journal (cjw_newsletter.ini [ExtensionPointSettings] Handlers[]):
 * a subscription that becomes active (confirmed or approved) and one that ends (removed by the person or an
 * administrator), through any channel, is noted as the kernel's event "mutation" with the name
 * newsletterSubscriptionConfirmed or newsletterUnsubscribed and the content object id of the list. The kernel adds the
 * list's class and locations, so webhooks filter it by class or subtree and a GraphQL subscription delivers it only
 * to users who may read the list. The event carries nothing of the person. Nothing is noted during an import.
 *
 * The kind "mutation" is used because the kernel's kinds are a closed list; emit() is the one place to change when
 * the kernel lets packages register kinds of their own.
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage graphql
 */
class CjwNewsletterGraphQLHooks
{
    const CONFIRMED = 'newsletterSubscriptionConfirmed';
    const UNSUBSCRIBED = 'newsletterUnsubscribed';

    /**
     * The extension point subscriptionStatusChanged.
     *
     * @param CjwNewsletterSubscription $subscription
     * @param int|null $oldStatus null: a new subscription
     * @param bool $bulk inside an import
     */
    public static function subscriptionStatusChanged( $subscription, $oldStatus, $bulk = false )
    {
        if ( $bulk || !is_object( $subscription ) )
            return;
        $name = self::eventName( $oldStatus === null ? null : (int)$oldStatus, (int)$subscription->attribute( 'status' ) );
        if ( $name !== null )
            self::emit( $name, (int)$subscription->attribute( 'list_contentobject_id' ) );
    }

    /**
     * @param int|null $oldStatus
     * @param int $newStatus
     * @return string|null the event of a change of status, null when there is none
     */
    public static function eventName( $oldStatus, $newStatus )
    {
        $active = array( CjwNewsletterSubscription::STATUS_CONFIRMED, CjwNewsletterSubscription::STATUS_APPROVED );
        $removed = array( CjwNewsletterSubscription::STATUS_REMOVED_SELF, CjwNewsletterSubscription::STATUS_REMOVED_ADMIN );
        $wasActive = $oldStatus !== null && in_array( $oldStatus, $active, true );
        if ( in_array( $newStatus, $active, true ) && !$wasActive )
            return self::CONFIRMED;
        if ( in_array( $newStatus, $removed, true ) && $wasActive )
            return self::UNSUBSCRIBED;
        return null;
    }

    /**
     * Notes the event (only while the API is on and somebody listens; the kernel decides).
     *
     * @param string $name
     * @param int $listObjectId
     */
    public static function emit( $name, $listObjectId )
    {
        if ( $listObjectId <= 0 || !class_exists( 'expGraphQLEventListener' ) || !method_exists( 'expGraphQLEventListener', 'mutation' ) )
            return;
        try
        {
            expGraphQLEventListener::mutation( $name, array( 'contentId' => $listObjectId ) );
        }
        catch ( Throwable $e )
        {
            eZDebug::writeError( 'Newsletter event for the GraphQL journal: ' . $e->getMessage(), __METHOD__ );
        }
    }
}

?>
