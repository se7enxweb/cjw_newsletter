<?php
/**
 * File containing the CjwNewsletterEditorRecipients class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage deliverability
 */

/**
 * Works out which editors get an alert: the configured users, the members of the configured groups and the creator
 * of the send, reduced to enabled users who hold a policy function of the newsletter module. The anonymous user
 * never qualifies.
 *
 * @package cjw_newsletter
 * @subpackage deliverability
 */
class CjwNewsletterEditorRecipients
{
    /**
     * Test seam: when set, an array of callables replacing the kernel lookups:
     *  - user( int $id ): ?bool        null when the id is no user, else whether the user is enabled
     *  - policy( int $id, string $fn ): bool   whether the user holds newsletter/$fn
     *  - members( int $groupId ): int[]        user ids found below the group
     *  - anonymous(): int              id of the anonymous user
     *
     * @var array|null
     */
    public static $lookup = null;

    /**
     * @param int[] $userIds users named directly
     * @param int[] $groupIds user groups whose members are named
     * @param int $creatorId the creator of the send, 0 for none
     * @param string $policyFunction function of the newsletter module the user has to hold, e.g. 'send'
     * @return int[] unique user ids, in the order they were named
     */
    public static function resolve( array $userIds, array $groupIds, $creatorId, $policyFunction )
    {
        $ids = array();
        foreach ( $userIds as $id )
            if ( (int)$id > 0 )
                $ids[] = (int)$id;
        foreach ( $groupIds as $groupId )
            if ( (int)$groupId > 0 )
                foreach ( self::members( (int)$groupId ) as $id )
                    if ( (int)$id > 0 )
                        $ids[] = (int)$id;
        if ( (int)$creatorId > 0 )
            $ids[] = (int)$creatorId;

        $anonymous = self::anonymousId();
        $result = array();
        foreach ( array_unique( $ids ) as $id )
        {
            if ( $id === $anonymous )
                continue;
            if ( self::qualifies( $id, (string)$policyFunction ) )
                $result[] = $id;
        }
        return $result;
    }

    private static function qualifies( $id, $policyFunction )
    {
        if ( self::$lookup !== null )
        {
            $enabled = call_user_func( self::$lookup['user'], $id );
            return $enabled === true && (bool)call_user_func( self::$lookup['policy'], $id, $policyFunction );
        }
        $user = eZUser::fetch( $id );
        if ( !( $user instanceof eZUser ) || !$user->isEnabled() )
            return false;
        $access = $user->hasAccessTo( 'newsletter', $policyFunction );
        return $access['accessWord'] !== 'no';
    }

    private static function anonymousId()
    {
        if ( self::$lookup !== null )
            return (int)call_user_func( self::$lookup['anonymous'] );
        return (int)eZINI::instance()->variable( 'UserSettings', 'AnonymousUserID' );
    }

    private static function members( $groupId )
    {
        if ( self::$lookup !== null )
            return (array)call_user_func( self::$lookup['members'], $groupId );
        $ids = array();
        $group = eZContentObject::fetch( $groupId );
        if ( !$group )
            return $ids;
        foreach ( (array)$group->attribute( 'assigned_nodes' ) as $node )
        {
            $members = eZContentObjectTreeNode::subTreeByNodeID( array( 'Limitation' => array(), 'IgnoreVisibility' => true,
                'ClassFilterType' => 'include', 'ClassFilterArray' => eZUser::fetchUserClassNames() ), (int)$node->attribute( 'node_id' ) );
            foreach ( (array)$members as $member )
                $ids[] = (int)$member->attribute( 'contentobject_id' );
        }
        return $ids;
    }
}
