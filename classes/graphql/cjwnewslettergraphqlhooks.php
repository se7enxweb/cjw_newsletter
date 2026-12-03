<?php
/**
 * Subscription events for the GraphQL API's event journal (cjw_newsletter.ini [ExtensionPointSettings] Handlers[]):
 * a subscription that becomes active (confirmed or approved) and one that ends (removed by the person or an
 * administrator), through any channel, is noted with the content object id of the list. The kernel adds the list's
 * class and locations, so webhooks filter it by class or subtree and a GraphQL subscription delivers it only to users
 * who may read the list. The event carries nothing of the person. Nothing is noted during an import.
 *
 * Two forms, chosen per event:
 *
 *  - an event of the package's own kind, newsletter.subscription.confirmed or newsletter.unsubscribed, with the
 *    fields listId and status (CjwNewsletterGraphQLEventKinds::eventKinds()), on a kernel with event kinds of packages
 *    (expGraphQLEventListener::packageEvent()) where the kind is registered in the siteaccess (the extension is
 *    available there: a list is public);
 *  - else the kernel's event "mutation" with the name newsletterSubscriptionConfirmed or newsletterUnsubscribed.
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage graphql
 */
class CjwNewsletterGraphQLHooks
{
    /** The names of the "mutation" events (and of the GraphQL mutations' answers they stand for). */
    const CONFIRMED = 'newsletterSubscriptionConfirmed';
    const UNSUBSCRIBED = 'newsletterUnsubscribed';

    /** The package's own event kinds. */
    const KIND_CONFIRMED = 'newsletter.subscription.confirmed';
    const KIND_UNSUBSCRIBED = 'newsletter.unsubscribed';

    /** @var bool|null null: the package's kinds where the kernel has them registered; false: always "mutation" (tests) */
    public static $packageEvents = null;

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
        $newStatus = (int)$subscription->attribute( 'status' );
        $name = self::eventName( $oldStatus === null ? null : (int)$oldStatus, $newStatus );
        if ( $name !== null )
            self::emit( $name, (int)$subscription->attribute( 'list_contentobject_id' ), self::statusName( $newStatus ) );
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
     * @param int $status
     * @return string the status as the field "status" of a package event names it
     */
    public static function statusName( $status )
    {
        $names = array( CjwNewsletterSubscription::STATUS_CONFIRMED => 'confirmed', CjwNewsletterSubscription::STATUS_APPROVED => 'approved',
                        CjwNewsletterSubscription::STATUS_REMOVED_SELF => 'removed_self', CjwNewsletterSubscription::STATUS_REMOVED_ADMIN => 'removed_admin' );
        return isset( $names[$status] ) ? $names[$status] : 'other';
    }

    /**
     * The kinds the newsletter declares (CjwNewsletterGraphQLEventKinds::eventKinds()): bound to the list's content
     * object, so only who may read the list hears them; ids and states only, never the person.
     *
     * @return array kind => definition
     */
    public static function eventKinds()
    {
        $fields = array( 'listId' => 'int', 'status' => 'string' );
        return array(
            self::KIND_CONFIRMED => array( 'description' => 'A subscription to a newsletter list became active (confirmed by the person or approved).',
                                           'object' => true, 'policy' => null, 'fields' => $fields ),
            self::KIND_UNSUBSCRIBED => array( 'description' => 'A subscription to a newsletter list ended (removed by the person or an administrator).',
                                              'object' => true, 'policy' => null, 'fields' => $fields ),
        );
    }

    /**
     * Notes the event (only while the API is on and somebody listens; the kernel decides).
     *
     * @param string $name CONFIRMED or UNSUBSCRIBED
     * @param int $listObjectId
     * @param string $status the new status (statusName())
     */
    public static function emit( $name, $listObjectId, $status = '' )
    {
        if ( $listObjectId <= 0 || !class_exists( 'expGraphQLEventListener' ) )
            return;
        try
        {
            $kind = $name === self::CONFIRMED ? self::KIND_CONFIRMED : self::KIND_UNSUBSCRIBED;
            if ( self::kindRegistered( $kind ) )
                expGraphQLEventListener::packageEvent( $kind, array( 'listId' => $listObjectId, 'status' => (string)$status ), $listObjectId );
            else if ( method_exists( 'expGraphQLEventListener', 'mutation' ) )
                expGraphQLEventListener::mutation( $name, array( 'contentId' => $listObjectId ) );
        }
        catch ( Throwable $e )
        {
            eZDebug::writeError( 'Newsletter event for the GraphQL journal: ' . $e->getMessage(), __METHOD__ );
        }
    }

    /**
     * @param string $kind
     * @return bool the kernel takes events of the package's kind in this siteaccess
     */
    protected static function kindRegistered( $kind )
    {
        if ( self::$packageEvents === false || !method_exists( 'expGraphQLEventListener', 'packageEvent' ) || !class_exists( 'expGraphQLEventKinds' ) )
            return false;
        return expGraphQLEventKinds::forSiteAccess()->definition( $kind ) !== null;
    }
}

?>
