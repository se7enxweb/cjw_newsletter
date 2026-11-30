<?php
/**
 * File containing the CjwNewsletterLayoutEditions class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage layout
 */

/**
 * What can be done with the layout of an edition: compose it (a new mail layout, or the one the edition has), detach
 * it before the first send, the address of the layout editor, the mail check, the copy of a template edition and the
 * removal with the edition. Needs explayouts (CjwNewsletterLayoutOutput::available()).
 *
 * @package cjw_newsletter
 * @subpackage layout
 */
class CjwNewsletterLayoutEditions
{
    const CONTEXT = 'cjw_newsletter/layout';

    /**
     * @param eZContentObject|null $object
     * @return bool the object is an edition and the current user may edit it and work on editions
     */
    static function canEdit( $object )
    {
        if ( !$object instanceof eZContentObject || $object->attribute( 'class_identifier' ) !== 'cjw_newsletter_edition' )
            return false;
        if ( !$object->canEdit() )
            return false;
        $access = eZUser::currentUser()->hasAccessTo( 'newsletter', 'editorial' );
        return $access['accessWord'] !== 'no';
    }

    /** @return string the layout type of a new layout of an edition ([LayoutEditionSettings] LayoutType, a mail type) */
    static function layoutType()
    {
        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        $type = $ini->hasVariable( 'LayoutEditionSettings', 'LayoutType' ) ? trim( (string)$ini->variable( 'LayoutEditionSettings', 'LayoutType' ) ) : '';
        if ( $type === '' || !expLayoutsLayoutType::isMailType( $type ) )
            $type = 'mail_1_column';
        return $type;
    }

    /** @return int the clipping limit of the mail check in bytes ([LayoutEditionSettings] ClippingLimit) */
    static function clippingLimit()
    {
        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        $limit = $ini->hasVariable( 'LayoutEditionSettings', 'ClippingLimit' ) ? (int)$ini->variable( 'LayoutEditionSettings', 'ClippingLimit' ) : 0;
        return $limit > 0 ? $limit : 102400;
    }

    /**
     * The layout of an edition: the one it has, or a new mail layout (a draft named after the edition) and the row
     * that links it. No second layout is ever made for an edition.
     *
     * @param eZContentObject $object the edition
     * @param int $userId
     * @return CjwNewsletterEditionLayout|false false without explayouts or when the layout could not be made
     */
    static function compose( eZContentObject $object, $userId )
    {
        if ( !CjwNewsletterLayoutOutput::available() || !class_exists( 'expLayoutsCoreLayoutService' ) )
            return false;
        $objectId = (int)$object->attribute( 'id' );
        $row = CjwNewsletterEditionLayout::fetchByEdition( $objectId );
        if ( $row && $row->editorLayoutId() > 0 )
            return $row;

        $db = eZDB::instance();
        $db->begin();
        $service = new expLayoutsCoreLayoutService();
        $layout = $service->create( CjwNewsletterEditionLayout::identifierFor( $objectId ), (string)$object->attribute( 'name' ), self::layoutType() );
        if ( !$layout )
        {
            $db->rollback();
            return false;
        }
        if ( $row )
        {
            // the layout of the row is gone (an administrator removed it): the edition gets a new one
            $row->setAttribute( 'layout_id', (int)$layout->attribute( 'id' ) );
            $row->store();
        }
        else
            $row = CjwNewsletterEditionLayout::create( $objectId, (int)$layout->attribute( 'id' ), (int)$userId );
        $db->commit();
        return $row;
    }

    /** @return bool a send of the edition exists (any version, any status) */
    static function hasSend( $objectId )
    {
        $sends = CjwNewsletterEditionSend::fetchByEditionContentObjectId( (int)$objectId );
        return is_array( $sends ) && count( $sends ) > 0;
    }

    /**
     * Makes the edition a classic one again: the row goes, the layout stays (unused, an administrator removes it).
     *
     * @param int $objectId
     * @return string|true true, or why it was refused
     */
    static function detach( $objectId )
    {
        if ( !CjwNewsletterEditionLayout::fetchByEdition( (int)$objectId ) )
            return true;
        if ( self::hasSend( (int)$objectId ) )
            return ezpI18n::tr( self::CONTEXT, 'This edition was sent with its layout: a sent edition keeps its layout.' );
        CjwNewsletterEditionLayout::removeByEdition( (int)$objectId );
        return true;
    }

    /**
     * Gives the copy of a template edition (recurring sends, "new articles") a layout of its own: a copy of the
     * published state of the template's layout, published, with the copy's identifier. Nothing for a classic
     * template, or a template whose layout was never published.
     *
     * @param int $templateObjectId
     * @param eZContentObject $copy
     * @return CjwNewsletterEditionLayout|null the row of the copy
     */
    static function copyLayout( $templateObjectId, eZContentObject $copy )
    {
        $template = CjwNewsletterLayoutOutput::layoutOf( (int)$templateObjectId );
        $published = $template ? $template->publishedLayout() : false;
        if ( !$published || !class_exists( 'expLayoutsCoreLayoutService' ) )
            return null;
        $copyId = (int)$copy->attribute( 'id' );
        $service = new expLayoutsCoreLayoutService();
        $db = eZDB::instance();
        $db->begin();
        // the core copy keeps container blocks with their children
        $draft = $service->copy( (int)$published->attribute( 'id' ) );
        if ( !$draft )
        {
            $db->rollback();
            return null;
        }
        $service->update( (int)$draft->attribute( 'id' ), array( 'identifier' => CjwNewsletterEditionLayout::identifierFor( $copyId ),
                                                                 'name' => (string)$copy->attribute( 'name' ) ) );
        $layout = $service->publish( (int)$draft->attribute( 'id' ) );
        if ( !$layout )
        {
            $db->rollback();
            return null;
        }
        CjwNewsletterEditionLayout::removeByEdition( $copyId );
        $row = CjwNewsletterEditionLayout::create( $copyId, (int)$layout->attribute( 'id' ), (int)eZUser::currentUserID() );
        $db->commit();
        return $row;
    }

    /**
     * Removes the row of an edition and its layout (draft and published state); called when the edition object is
     * removed.
     *
     * @param int $objectId
     */
    static function removeForEdition( $objectId )
    {
        $row = CjwNewsletterEditionLayout::fetchByEdition( (int)$objectId );
        if ( !$row )
            return;
        if ( class_exists( 'expLayoutsCoreLayoutService' ) && class_exists( 'expLayoutsLayout' ) )
        {
            $identifier = $row->layoutIdentifier();
            $service = new expLayoutsCoreLayoutService();
            foreach ( array( CjwNewsletterEditionLayout::STATUS_DRAFT, CjwNewsletterEditionLayout::STATUS_PUBLISHED ) as $status )
            {
                $layout = expLayoutsLayout::fetchByIdentifier( $identifier, $status );
                if ( $layout )
                    $service->delete( (int)$layout->attribute( 'id' ) );
            }
        }
        CjwNewsletterEditionLayout::removeByEdition( (int)$objectId );
    }

    /**
     * The address of the layout editor on the edition's layout, for the mail group, returning to $returnPath.
     *
     * @param int $layoutId
     * @param string $returnPath a path of this installation (the editor takes nothing else)
     * @return string a path without the siteaccess part (for ezurl / redirectTo)
     */
    static function editorPath( $layoutId, $returnPath )
    {
        return '/explayouts_ui_api/app?group=mail&return_to=' . rawurlencode( (string)$returnPath ) . '#layout/' . (int)$layoutId;
    }

    /**
     * The mail check of an edition version: renders it as the preview does (HTML, skin and language as given) and
     * checks the result.
     *
     * @param eZContentObject $object the edition
     * @param int $version
     * @param string $skin '' = the list's skin
     * @param string $language '' = the list's main language
     * @return array( 'warnings' => array[], 'published' => bool, 'size' => int ) or false for a classic edition
     */
    static function check( eZContentObject $object, $version, $skin = '', $language = '' )
    {
        $objectId = (int)$object->attribute( 'id' );
        $row = CjwNewsletterLayoutOutput::layoutOf( $objectId );
        if ( !$row )
            return false;
        $versionObject = $object->version( (int)$version );
        $list = $versionObject ? CjwNewsletterRenderingHooks::listOfEditionVersion( $versionObject ) : false;
        if ( $skin === '' )
            $skin = is_object( $list ) && (string)$list->attribute( 'skin_name' ) !== '' ? (string)$list->attribute( 'skin_name' ) : 'default';
        $siteAccess = is_object( $list ) ? (string)$list->attribute( 'main_siteaccess' ) : '';
        $output = CjwNewsletterEdition::getOutput( $objectId, (int)$version, CjwNewsletterSubscription::OUTPUT_FORMAT_HTML, $siteAccess, $skin, 0, $language );
        $summary = isset( $output['layout'] ) && is_array( $output['layout'] ) ? $output['layout'] : null;
        if ( !$summary )
            return array( 'warnings' => array(), 'published' => $row->isPublished(), 'size' => 0 );
        $html = isset( $output['body']['html'] ) ? (string)$output['body']['html'] : '';
        $text = isset( $output['body']['text'] ) ? (string)$output['body']['text'] : '';
        return array( 'warnings' => CjwNewsletterLayoutCheck::check( $html, $text, $summary['blocks'], CjwNewsletterRendering::listLanguages( $list ),
                                                                     $summary['left_out'], $summary['removed'], self::clippingLimit() ),
                      'published' => (bool)$summary['published'],
                      'size' => strlen( $html ) );
    }
}
