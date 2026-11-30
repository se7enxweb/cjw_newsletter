<?php
/**
 * The code of extension/cjw_newsletter/modules/newsletter/subscribe.php, moved into a class (#207 stage 1). The file extension/cjw_newsletter/modules/newsletter/subscribe.php is one call to it.
 * Guide: doc/bc/6.0/cli_cronjob_view_abstractions.md
 *
 * The sign-up itself is CjwNewsletterSignup (channel form): the fields are checked before the address is looked up,
 * so a known and a new address get the same warnings and the same page; the consent text shown and its version are
 * recorded.
 */
/*
 * The original header of extension/cjw_newsletter/modules/newsletter/subscribe.php:
 *
 *
 * File subscribe.php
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

class Subscribe extends \Exponential\Runnable\ModuleView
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

        $templateFile = "design:newsletter/subscribe.tpl";
        $warningArr = array();

        $subscriptionDataArr = array( 'salutation' => -1,
                                      'first_name' => '' ,
                                      'last_name' => '',
                                      'email' => '',
                                      'id_array' => array(),
                                      'list_array' => array(),
                                      'list_output_format_array' => array(),
                                          );
        $consentTicked = array();

        $user = false;
        $currentUser = \eZUser::currentUser();
        if ( $currentUser->isRegistered() )
        {
            $user = $currentUser;
        }

        if ( $module->isCurrentAction( 'Subscribe' ) )
        {
            $backUrl = '/';
            if ( $module->hasActionParameter( 'BackUrl' ) )
            {
                // a path of this site: the value comes from the form and ends in a link
                $backUrl = \CjwNewsletterUtils::localRedirectPath( $module->actionParameter( 'BackUrl' ), '/' );
            }

            $subscriptionDataArr['email'] = $http->hasPostVariable( 'Subscription_Email' ) ? trim( (string)$http->postVariable( 'Subscription_Email' ) ) : '';
            if ( $http->hasPostVariable( 'Subscription_FirstName' ) )
                $subscriptionDataArr['first_name'] = trim( (string)$http->postVariable( 'Subscription_FirstName' ) );
            if ( $http->hasPostVariable( 'Subscription_LastName' ) )
                $subscriptionDataArr['last_name'] = trim( (string)$http->postVariable( 'Subscription_LastName' ) );
            if ( $http->hasPostVariable( 'Subscription_Salutation' ) )
                $subscriptionDataArr['salutation'] = trim( (string)$http->postVariable( 'Subscription_Salutation' ) );
            if ( $http->hasPostVariable( 'Subscription_IdArray' ) )
                $subscriptionDataArr['id_array'] = array_map( 'intval', (array)$http->postVariable( 'Subscription_IdArray' ) );
            if ( $http->hasPostVariable( 'Subscription_ListArray' ) )
                $subscriptionDataArr['list_array'] = array_map( 'intval', (array)$http->postVariable( 'Subscription_ListArray' ) );

            foreach ( array_unique( array_merge( $subscriptionDataArr['id_array'], $subscriptionDataArr['list_array'] ) ) as $listId )
            {
                if ( $http->hasPostVariable( "Subscription_OutputFormatArray_$listId" ) )
                    $subscriptionDataArr['list_output_format_array'][ $listId ] = array_map( 'intval', (array)$http->postVariable( "Subscription_OutputFormatArray_$listId" ) );
            }
            $lists = array();
            foreach ( $subscriptionDataArr['list_array'] as $listId )
                $lists[ $listId ] = isset( $subscriptionDataArr['list_output_format_array'][ $listId ] ) ? $subscriptionDataArr['list_output_format_array'][ $listId ] : array();

            $consentVersions = $http->hasPostVariable( 'Subscription_ConsentVersion' ) ? array_map( 'strval', (array)$http->postVariable( 'Subscription_ConsentVersion' ) ) : array();
            $consentTicked = $http->hasPostVariable( 'Subscription_ConsentTicked' ) ? array_map( 'strval', (array)$http->postVariable( 'Subscription_ConsentTicked' ) ) : array();

            // the feature areas check the fields of their form parts ([ExtensionPointSettings] SubscribeFormParts[])
            $extraErrors = array();
            foreach ( \CjwNewsletterExtensionPoints::errors( 'subscribeValidate', array( $http ) ) as $pointIndex => $pointError )
                $extraErrors['extension_point_' . $pointIndex] = array( 'field_key' => '', 'message' => $pointError );

            $signup = new \CjwNewsletterSignup( \CjwNewsletterSignup::CHANNEL_FORM );
            $answer = $signup->subscribe( array( 'email' => $subscriptionDataArr['email'],
                                                 'lists' => $lists,
                                                 'consent_versions' => $consentVersions,
                                                 'consent_ticked' => $consentTicked,
                                                 'salutation' => $subscriptionDataArr['salutation'],
                                                 'first_name' => $subscriptionDataArr['first_name'],
                                                 'last_name' => $subscriptionDataArr['last_name'],
                                                 'extra_errors' => $extraErrors,
                                                 // the feature areas store their fields on the new subscriber, before the confirmation mail
                                                 'on_create' => function ( $newsletterUser ) use ( $http ) {
                                                     \CjwNewsletterExtensionPoints::call( 'subscribeInput', array( $newsletterUser, $http ) );
                                                 } ),
                                          $user ? $user : null );

            if ( $answer['errors'] )
            {
                $warningArr = $answer['errors'];
            }
            else
            {
                // the same page for a new, a known, a blacklisted address and one over its limit
                $tpl->setVariable( 'user_email_already_exists', false );
                $tpl->setVariable( 'newsletter_user', is_object( $answer['newsletter_user'] ) ? $answer['newsletter_user'] : array( 'email' => $subscriptionDataArr['email'] ) );
                $tpl->setVariable( 'mail_send_result', $answer['mail_send_result'] === null ? false : $answer['mail_send_result'] );
                $tpl->setVariable( 'subscription_result_array', $answer['subscription_result'] === null ? false : $answer['subscription_result'] );
                $tpl->setVariable( 'back_url_input', $backUrl );
                if ( $answer['status'] === \CjwNewsletterSignup::SUBSCRIBED )
                    $templateFile = 'design:newsletter/subscribe_success_ez_user.tpl';
                else if ( is_array( $answer['mail_send_result'] ) && isset( $answer['mail_send_result']['send_result'] ) && $answer['mail_send_result']['send_result'] !== true )
                    // the mail server failed: a state of the server, not of the address
                    $templateFile = 'design:newsletter/subscribe_success_not.tpl';
                else
                    $templateFile = 'design:newsletter/subscribe_success.tpl';
            }
        }

        if ( $user )
        {
            $tpl->setVariable( 'user', $user );
        }

        $tpl->setVariable( 'subscription_data_array', $subscriptionDataArr );
        $tpl->setVariable( 'subscribe_form_parts', \CjwNewsletterExtensionPoints::templates( 'SubscribeFormParts' ) );
        $tpl->setVariable( 'consent_array', self::consentArray() );
        $tpl->setVariable( 'consent_ticked_array', $consentTicked );

        $tpl->setVariable( 'warning_array', $warningArr );

        $salutationArray = \CjwNewsletterUser::getAvailableSalutationNameArrayFromIni();

        $tpl->setVariable( 'available_salutation_array', $salutationArray );
        // for backwardcompatibility
        $tpl->setVariable( 'available_saluation_array', $salutationArray );

        $Result = array();
        $Result['content'] = $tpl->fetch( $templateFile );

        $Result['path'] =  array( array( 'url'  => false,
                                         'text' => \ezpI18n::tr( 'cjw_newsletter/path', 'Newsletter' ) ),
                                  array( 'url'  => false,
                                         'text' => \ezpI18n::tr( 'cjw_newsletter/subscribe', 'Subscription form' ) ) );

        return $this->viewResult( isset( $Result ) ? $Result : null, null );
    }

    /**
     * The consent texts the form shows: version, text, and the names of the lists a text of its own belongs to.
     *
     * @return array[]
     */
    protected static function consentArray()
    {
        $out = array();
        foreach ( \CjwNewsletterConsent::configured() as $consent )
        {
            $names = array();
            foreach ( $consent['list_ids'] as $listId )
            {
                $object = \CjwNewsletterSubscription::isNewsletterListObject( $listId ) ? \eZContentObject::fetch( $listId ) : null;
                if ( $object instanceof \eZContentObject )
                    $names[] = (string)$object->attribute( 'name' );
            }
            if ( $consent['list_ids'] && !$names )
                continue;
            $out[] = array( 'version' => $consent['version'], 'text' => $consent['text'], 'list_names' => $names );
        }
        return $out;
    }
}

}
