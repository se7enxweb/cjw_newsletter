<?php
/**
 * The code of extension/cjw_newsletter/modules/newsletter/preview.php, moved into a class (#207 stage 1). The file extension/cjw_newsletter/modules/newsletter/preview.php is one call to it.
 * Guide: doc/bc/6.0/cli_cronjob_view_abstractions.md
 */
/*
 * The original header of extension/cjw_newsletter/modules/newsletter/preview.php:
 *
 *
 * File preview.php
 *
 * Create a preview - return text or html<br>
 * -preview/ object_id / version_id/ outputformat/ siteaccess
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

class Preview extends \Exponential\Runnable\ModuleView
{
    public function run( array $scope )
    {
        // the including function's variables ($Params, $Module, $cli, ...)
        foreach ( array_keys( $scope ) as $__name )
            if ( $__name !== 'this' && $__name !== 'scope' )
                ${$__name} = &$scope[$__name];
        unset( $__name );

        require_once( 'kernel/common/i18n.php' );

        $http = \eZHTTPTool::instance();
        $module = $Params["Module"];

        $editionContentObjectId = $Params['EditionContentObjectId'];
        $versionId = $Params['VersionId'];
        $outputFormat = $Params['OutputFormat'];
        $siteAccess = $Params['SiteAccess'];
        $skinName = $Params['SkinName'];


        // show mailcontent inline to get debug messages
        if( $http->hasVariable( 'ShowXmlTemplate' ) )
        {
            $showXmlTemplateValue = (int) $http->variable( 'ShowXmlTemplate' );

            if ( $showXmlTemplateValue == 1    // ?ShowXmlTemplate=1   => output preview of xml stored in db after send out this newsletter edition
                || $showXmlTemplateValue == 2 // ?ShowXmlTemplate=2   => for debugging only
               )
            {
                 $objectVersion = \eZContentObjectVersion::fetchVersion( $versionId, $editionContentObjectId, true );

                 if ( is_object( $objectVersion ) )
                 {
                     $editionDataMap = $objectVersion->attribute('data_map');
                     $attributeEdition = $editionDataMap['newsletter_edition'];
                     $attributeEditionContent = $attributeEdition->attribute('content');

                     $outputXml = $attributeEditionContent->createOutputXml();

                     if ( $showXmlTemplateValue == 2 )
                     {
                         header( "Content-type: text/html; charset=utf-8" );
                         echo '<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
        <title>newsletter - outputformat - text</title></head><body><pre>'. $outputXml .'</pre></body></html>';
                         return $this->viewResult( isset( $Result ) ? $Result : null,  \eZExecution::cleanExit() );
                     }
                     else
                     {
                         header( "Content-type: text/xml; charset=utf-8" );
                         echo $outputXml;
                         return $this->viewResult( isset( $Result ) ? $Result : null,  \eZExecution::cleanExit() );
                     }
                 }
            }
        }
        else
        {

        $showRawContent = false;
        // disable image include - so we have a good html preview
        $forceSettingImageIncludeTo = 0;
        $debug = false;

        // ?ForceSettingImageIncludeTo=1 force image include
        if( $http->hasVariable( 'ForceSettingImageIncludeTo' ) )
        {
            $forceSetting = $http->variable( 'ForceSettingImageIncludeTo' );
            if ( $forceSetting === '0' )
            {
                $forceSettingImageIncludeTo = 0;
            }
            elseif ( $forceSetting === '1' )
            {
                $forceSettingImageIncludeTo = 1;
            }
            elseif ( $forceSetting === '-1' )
            {
                $forceSettingImageIncludeTo = -1;
            }
        }

        if( $http->hasVariable( 'ShowRawContent' ) && (int) $http->variable( 'ShowRawContent' ) == 1 )
        {
            $showRawContent = true;
        }

        // show mailcontent inline to get debug messages
        if( $http->hasVariable( 'Debug' ) && (int) $http->variable( 'Debug' ) == 1 )
        {
            $debug = true;
        }

        // no such edition version
        if ( !is_object( \eZContentObjectVersion::fetchVersion( (int)$versionId, (int)$editionContentObjectId, true ) ) )
        {
            return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_NOT_AVAILABLE, 'kernel' ) );
        }

        // a layout edition: the preview has the tabs mail (the HTML part), text (the text part) and check (the mail
        // check of its blocks); ?Show=text|check
        $isLayoutEdition = class_exists( '\CjwNewsletterLayoutOutput' ) && \CjwNewsletterLayoutOutput::available()
                           && \CjwNewsletterLayoutOutput::layoutOf( (int)$editionContentObjectId ) !== null;
        $show = $isLayoutEdition && $http->hasGetVariable( 'Show' ) ? (string)$http->getVariable( 'Show' ) : 'mail';
        if ( !in_array( $show, array( 'mail', 'text', 'check' ), true ) )
            $show = 'mail';
        if ( $isLayoutEdition && $show === 'check' && !$showRawContent )
        {
            $object = \eZContentObject::fetch( (int)$editionContentObjectId );
            $check = $object ? \CjwNewsletterLayoutEditions::check( $object, (int)$versionId, (string)$skinName ) : false;
            header( "Content-type: text/html; charset=utf-8" );
            echo self::layoutCheckPage( $check, self::layoutTabs( 'check' ) );
            return $this->viewResult( null, \eZExecution::cleanExit() );
        }

        $newsletterContent = '';
        $newsletterContentArray = \CjwNewsletterEdition::getOutput( $editionContentObjectId, $versionId, $outputFormat, $siteAccess, $skinName, $forceSettingImageIncludeTo );

        if( !is_array( $newsletterContentArray ) || !empty( $newsletterContentArray['error'] ) )
        {
            // the preview is shown in a frame of the edition's tab: a short page that says what happened, not a
            // whole admin page with "not found" inside the frame (the reason is in the newsletter error log)
            http_response_code( 500 );
            header( "Content-type: text/html; charset=utf-8" );
            echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>'
                . htmlspecialchars( \ezpI18n::tr( 'cjw_newsletter/preview', 'Newsletter preview' ), ENT_QUOTES, 'UTF-8' ) . '</title></head><body><p>'
                . htmlspecialchars( \ezpI18n::tr( 'cjw_newsletter/preview', 'The preview of this newsletter could not be created. The newsletter error log has the reason.' ), ENT_QUOTES, 'UTF-8' )
                . '</p></body></html>';
            return $this->viewResult( null, \eZExecution::cleanExit() );
        }

        if ( $isLayoutEdition && $show === 'text' && !$showRawContent && isset( $newsletterContentArray['body']['text'] ) )
        {
            header( "Content-type: text/html; charset=utf-8" );
            echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>'
                . htmlspecialchars( \ezpI18n::tr( 'cjw_newsletter/preview', 'Newsletter preview' ), ENT_QUOTES, 'UTF-8' ) . '</title></head><body>'
                . self::layoutTabs( 'text' ) . '<pre>' . htmlspecialchars( (string)$newsletterContentArray['body']['text'], ENT_QUOTES, 'UTF-8' ) . '</pre></body></html>';
            return $this->viewResult( null, \eZExecution::cleanExit() );
        }

        if( $newsletterContentArray['content_type'] == 'text/html' )
        {
            $newsletterContent .= $newsletterContentArray['body']['html'];

        }
        elseif( $newsletterContentArray['content_type'] == 'multipart/alternative' )
        {
            $newsletterContent .= $newsletterContentArray['body']['html'];
            // a layout edition shows its text part in the tab "Text"
            if( $showRawContent === false && !$isLayoutEdition )
            {
                $textContent = "<hr /><pre>" . $newsletterContentArray['body']['text'] . "</pre></body>";
                $newsletterContent = str_replace( '</body>', $textContent, $newsletterContent );
            }
        }
        elseif( $newsletterContentArray['content_type'] == 'text/plain' )
        {
            if( $showRawContent === false )
            {
                $newsletterContent .= '<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
        <title>newsletter - outputformat - text</title></head><body>
        <pre>'. $newsletterContentArray['body']['text'] .'</pre></body></html>';
            }
            else
            {
                 $newsletterContent = $newsletterContentArray['body']['text'];
            }
        }
        else
        {
            return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_NOT_FOUND, 'kernel' ) );
        }
        // debug parse preview PreviewEmbedImages
        // TODO used in cronjob process, too
        /*if( $previewEmbedImages )
        {
            $eZRoot = $newsletterContentArray[ 'ez_root' ];
            $eZFile = $newsletterContentArray[ 'ez_file' ];

            $newsletterContent = str_replace( "src=\"$eZRoot", "src=\"$eZFile", $newsletterContent );
        }
        */
        //
        // embed ends
        //



        if( $showRawContent === false )
        {
            // insert email subject in preview after the body tag
            //$mailSubject = '<body${1}><!-- email subject preview start --><span class="newsletter-skin-preview-email-subject"><table <span class="newsletter-skin-preview-email-subject-label"><b>Email subject:</b></span> <span class="newsletter-skin-preview-email-subject-content">'. $newsletterContentArray['subject'] . '</span><br /></span><!-- email subject preview end -->';

            $mailSubjectLabel = \ezpI18n::tr( 'cjw_newsletter/preview', 'Email subject' );

            $subjectStyle = 'style="background-color:#dddddd;border-color: #cccccc;border-width: 0 0 1px 0;border-style: solid;color:#333333;"';

            $mailSubject = '<body${1}><!-- email subject preview start --><table width="100%" cellpadding="5" cellspacing="0" border="0" bgcolor="#dddddd" class="newsletter-skin-preview-email-subject" '. $subjectStyle .'><tr><th width="1%" nowrap>' . $mailSubjectLabel . ':</th><td width="99%">' . $newsletterContentArray['subject'] . '</td></tr></table></span><!-- email subject preview end -->';

            if ( $isLayoutEdition )
                $mailSubject = '<body${1}>' . str_replace( '$', '\\$', self::layoutTabs( 'mail' ) ) . substr( $mailSubject, strlen( '<body${1}>' ) );
            $newsletterContent = preg_replace( "%<body(.*)>%", $mailSubject, $newsletterContent );
        }

        //unset( $newsletterContentArray['body'] );
        //print_r( $newsletterContentArray );

        if( $debug === true )
        {
            $Result = array();
            $Result['content'] = '<code>'.$newsletterContent.'</code>';
            // header( "Content-type: text/html" );
        }
        else
        {
            header( "Content-type: text/html; charset=utf-8" );
            echo $newsletterContent;
            \eZExecution::cleanExit();
        }

        }

        return $this->viewResult( isset( $Result ) ? $Result : null, null );
    }

    /**
     * The tabs of the preview of a layout edition: mail, text, check (links to the same preview, ?Show=...).
     *
     * @param string $current mail, text or check
     * @return string HTML
     */
    static function layoutTabs( $current )
    {
        $tabs = array( 'mail' => \ezpI18n::tr( 'cjw_newsletter/preview', 'Mail' ),
                       'text' => \ezpI18n::tr( 'cjw_newsletter/preview', 'Text' ),
                       'check' => \ezpI18n::tr( 'cjw_newsletter/preview', 'Check' ) );
        $out = array();
        foreach ( $tabs as $key => $label )
        {
            $label = htmlspecialchars( $label, ENT_QUOTES, 'UTF-8' );
            $out[] = $key === $current
                ? '<strong aria-current="page">' . $label . '</strong>'
                : '<a href="?Show=' . $key . '">' . $label . '</a>';
        }
        return '<nav class="newsletter-preview-tabs" aria-label="' . htmlspecialchars( \ezpI18n::tr( 'cjw_newsletter/preview', 'Newsletter preview' ), ENT_QUOTES, 'UTF-8' )
             . '"><p>' . implode( ' | ', $out ) . '</p></nav>';
    }

    /**
     * The page of the tab "Check": the warnings of the mail check and the size of the HTML part.
     *
     * @param array|false $check CjwNewsletterLayoutEditions::check()
     * @param string $tabs the tabs (HTML)
     * @return string HTML
     */
    static function layoutCheckPage( $check, $tabs )
    {
        $e = function ( $text ) { return htmlspecialchars( (string)$text, ENT_QUOTES, 'UTF-8' ); };
        $body = $tabs . '<h1>' . $e( \ezpI18n::tr( 'cjw_newsletter/preview', 'Mail check' ) ) . '</h1>';
        if ( !is_array( $check ) )
        {
            $body .= '<p>' . $e( \ezpI18n::tr( 'cjw_newsletter/preview', 'The mail check could not be made. The newsletter error log has the reason.' ) ) . '</p>';
        }
        else
        {
            $body .= '<p>' . $e( \ezpI18n::tr( 'cjw_newsletter/preview', 'HTML part: %size of at most %limit bytes before mail programs cut it.', null,
                                               array( '%size' => (int)$check['size'], '%limit' => (int)\CjwNewsletterLayoutEditions::clippingLimit() ) ) ) . '</p>';
            if ( !$check['warnings'] )
            {
                $body .= '<p>' . $e( \ezpI18n::tr( 'cjw_newsletter/preview', 'No warnings.' ) ) . '</p>';
            }
            else
            {
                $body .= '<ul>';
                foreach ( $check['warnings'] as $warning )
                {
                    $block = !empty( $warning['block_id'] ) ? \ezpI18n::tr( 'cjw_newsletter/layout', 'Block %id', null, array( '%id' => (int)$warning['block_id'] ) ) . ': ' : '';
                    $body .= '<li>' . $e( $block . $warning['message'] ) . '</li>';
                }
                $body .= '</ul>';
            }
            $body .= '<p>' . $e( \ezpI18n::tr( 'cjw_newsletter/preview', 'Warnings never stop a send.' ) ) . '</p>';
        }
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . $e( \ezpI18n::tr( 'cjw_newsletter/preview', 'Mail check' ) )
             . '</title></head><body>' . $body . '</body></html>';
    }
}

}
