<?php
/**
 * The code of extension/cjw_newsletter/modules/newsletter/configure.php, moved into a class (#207 stage 1). The file extension/cjw_newsletter/modules/newsletter/configure.php is one call to it.
 * Guide: doc/bc/6.0/cli_cronjob_view_abstractions.md
 */
/*
 * The original header of extension/cjw_newsletter/modules/newsletter/configure.php:
 *
 *
 * File configure.php
 *
 * Handle list settings for a user by hash
 *
 * @copyright Copyright (C) 2007-2012 CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur. All rights reserved.
 * @license http://ez.no/licenses/gnu_gpl GNU GPL v2
 * @version //autogentag//
 * @package cjw_newsletter
 * @subpackage modules
 * @filesource
 *
 */

namespace Exponential\View\Extension\CjwNewsletter\Newsletter
{

class Configure extends \Exponential\Runnable\ModuleView
{
    public function run( array $scope )
    {
        // the including function's variables ($Params, $Module, $cli, ...)
        foreach ( array_keys( $scope ) as $__name )
            if ( $__name !== 'this' && $__name !== 'scope' )
                ${$__name} = &$scope[$__name];
        unset( $__name );

        require_once( 'kernel/common/i18n.php' );
        include_once( 'kernel/common/template.php' );

        $module = $Params['Module'];

        $http = \eZHTTPTool::instance();
        $tpl = \eZTemplate::factory();

        $newsletterUser = \CjwNewsletterUser::fetchByHash( $Params['UserHash'] );

        if ( !$newsletterUser )
        {
            return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_NOT_AVAILABLE, 'kernel' ) );
        }

        // if user is blacklisted or removed do not show configure view
        switch( $newsletterUser->attribute('status') )
        {
            case \CjwNewsletterUser::STATUS_BLACKLISTED :
            case \CjwNewsletterUser::STATUS_REMOVED_ADMIN :
            case \CjwNewsletterUser::STATUS_REMOVED_SELF :
                return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_NOT_AVAILABLE, 'kernel' ) );
            break;
        }

        $confirmAll = false;

        $user = false;
        $currentUser = \eZUser::currentUser();
        if ( $currentUser->isRegistered() )
        {
            $user = $currentUser;
        }

        // schauen ob alle offenen subscription confirmed werden sollen
        if( $Params['ConfirmAll'] == 'confirm' )
            $confirmAll = true;

        // wenn auf configure das 1.mal geklickt wurde
        if( $newsletterUser->attribute('is_confirmed') == false )
        {
            // alle offenen subscription des users setzen
            $confirmAllResult = $newsletterUser->confirmAll();
            $tpl->setVariable( 'confirm_all_result', $confirmAllResult );

            $newsletterUser = \CjwNewsletterUser::fetchByHash( $Params['UserHash'] );
        }

        // configure form submitbutton
        // store data
        // - remove
        // - subscribe
        if ( $module->isCurrentAction( 'Confirm' ) )
        {

            $subscriptionDataArray = array( 'first_name' => '' ,
                                         'last_name' => '',
                                         'email' => '',
                                         'salutation' => '',
                                         'id_array' => array(),
                                         'list_array' => array(),
                                         'list_output_format_array' => array()
                                        );

            // email + userId aus formular ignorieren
            $subscriptionDataArray['email'] = $newsletterUser->attribute('email');
            $subscriptionDataArray['ez_user_id'] = $newsletterUser->attribute('ez_user_id');

            // form data: names as strings, every id as an integer (the page is reached by the hash alone, without a
            // login, so nothing posted to it goes on as it came), as the subscribe view does
            if ( $http->hasPostVariable( 'Subscription_FirstName' ) )
                $subscriptionDataArray['first_name'] = trim( (string)$http->postVariable( 'Subscription_FirstName' ) );
            if ( $http->hasPostVariable( 'Subscription_LastName' ) )
                $subscriptionDataArray['last_name'] = trim( (string)$http->postVariable( 'Subscription_LastName' ) );

            if ( $http->hasPostVariable( 'Subscription_Salutation' ) )
                $subscriptionDataArray['salutation'] = trim( (string)$http->postVariable( 'Subscription_Salutation' ) );

            if ( $http->hasPostVariable( 'Subscription_IdArray' ) )
                $subscriptionDataArray['id_array'] = array_map( 'intval', (array)$http->postVariable( 'Subscription_IdArray' ) );

            if ( $http->hasPostVariable( 'Subscription_ListArray' ) )
                $subscriptionDataArray['list_array'] = array_map( 'intval', (array)$http->postVariable( 'Subscription_ListArray' ) );

            // $subscriptionDataArr['list_output_format_array'] = array();

            foreach ( $subscriptionDataArray['id_array'] as $listId )
            {
                if ( $http->hasPostVariable( "Subscription_OutputFormatArray_$listId" ) )
                {
                    $subscriptionDataArray['list_output_format_array'][ $listId ] = array_map( 'intval', (array)$http->postVariable( "Subscription_OutputFormatArray_$listId" ) );
                }
                else
                {
                    $defaultOutputFormatId = 0;
                    $subscriptionDataArray['list_output_format_array'][ $listId ] = array( $defaultOutputFormatId );
                }
            }

            // TODO
            // required fields

            // update subscribe/ remove supscripions
            $subscriptionResultArray = \CjwNewsletterSubscription::createSubscriptionByArray( $subscriptionDataArray,
                                                                                             \CjwNewsletterUser::STATUS_PENDING,
                                                                                             $subscribeOnlyMode = false,
                                                                                             $context = 'configure' );

            $tpl->setVariable( 'changes_saved', true );
        }

        $newsletterUser = \CjwNewsletterUser::fetchByHash( $Params['UserHash'] );
        $tpl->setVariable( 'newsletter_user', $newsletterUser );

        $Result = array();
        $Result['content'] = $tpl->fetch( 'design:newsletter/configure.tpl' );
        $Result['path'] = array( array( 'url' => false,
                                        'text' => \ezpI18n::tr( 'cjw_newsletter/configure', 'Configure newsletter settings' ) ) );

        return $this->viewResult( isset( $Result ) ? $Result : null, null );
    }
}

}
