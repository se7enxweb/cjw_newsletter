<?php
/**
 * newsletter/send_unknown/<send id>: an administrator's decision on the items of unknown outcome of a send (POST
 * UnknownAction=resend|close from the send statistic). Needs the policy newsletter/send. Answers with a redirect to the
 * edition.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 */

namespace Exponential\View\Extension\CjwNewsletter\Newsletter
{

class SendUnknown extends \Exponential\Runnable\ModuleView
{
    public function run( array $scope )
    {
        foreach ( array_keys( $scope ) as $__name )
            if ( $__name !== 'this' && $__name !== 'scope' )
                ${$__name} = &$scope[$__name];
        unset( $__name );

        $module = $Params['Module'];
        $http = \eZHTTPTool::instance();
        $sendId = isset( $Params['EditionSendId'] ) ? (int)$Params['EditionSendId'] : 0;
        $send = $sendId > 0 ? \CjwNewsletterEditionSend::fetch( $sendId ) : null;
        if ( !is_object( $send ) )
            return $this->viewResult( null, $module->handleError( \eZError::KERNEL_NOT_AVAILABLE, 'kernel' ) );

        // the module checks the policy for a request through index.php; this view also checks it itself
        $user = \eZUser::currentUser();
        $access = $user->hasAccessTo( 'newsletter', 'send' );
        if ( !is_array( $access ) || !isset( $access['accessWord'] ) || $access['accessWord'] === 'no' )
            return $this->viewResult( null, $module->handleError( \eZError::KERNEL_ACCESS_DENIED, 'kernel' ) );

        $action = $http->hasPostVariable( 'UnknownAction' ) ? (string)$http->postVariable( 'UnknownAction' ) : '';
        if ( self::isPostRequest() && in_array( $action, array( 'resend', 'close' ), true ) )
        {
            $count = \CjwNewsletterDeliverability::resolveUnknown( $sendId, $action );
            \CjwNewsletterUI::notice( 'feedback', $action === 'resend'
                ? \ezpI18n::tr( 'cjw_newsletter/queue', '%count items of unknown outcome are sent again.', null, array( '%count' => $count ) )
                : \ezpI18n::tr( 'cjw_newsletter/queue', '%count items of unknown outcome are closed.', null, array( '%count' => $count ) ) );
        }

        $edition = \eZContentObject::fetch( (int)$send->attribute( 'edition_contentobject_id' ) );
        $target = is_object( $edition ) && (int)$edition->attribute( 'main_node_id' ) > 0
            ? 'content/view/full/' . (int)$edition->attribute( 'main_node_id' ) : 'newsletter/index';
        return $this->viewResult( null, $module->redirectTo( $target ) );
    }

    /**
     * @return bool the request is a POST (a link or a reload never changes anything)
     */
    protected static function isPostRequest()
    {
        return isset( $_SERVER['REQUEST_METHOD'] ) && strtoupper( (string)$_SERVER['REQUEST_METHOD'] ) === 'POST';
    }
}

}
