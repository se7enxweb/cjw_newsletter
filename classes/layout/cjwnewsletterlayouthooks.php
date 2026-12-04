<?php
/**
 * File containing the CjwNewsletterLayoutHooks class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage layout
 */

/**
 * The extension points of layout editions (cjw_newsletter.ini [ExtensionPointSettings] Handlers[]): the send form
 * refuses a skin that cannot frame the edition's layout and a layout that was never published.
 *
 * @package cjw_newsletter
 * @subpackage layout
 */
class CjwNewsletterLayoutHooks
{
    /**
     * @param eZHTTPTool $http
     * @param eZContentObjectVersion $objectVersion the edition version the send is made of
     * @return string[] errors
     */
    static function sendFormValidate( $http, $objectVersion )
    {
        if ( !is_object( $objectVersion ) )
            return array();
        $row = CjwNewsletterLayoutOutput::layoutOf( (int)$objectVersion->attribute( 'contentobject_id' ) );
        if ( !$row )
            return array();
        $skin = CjwNewsletterRenderingHooks::postedSkin( $http );
        if ( $skin === null )
        {
            $list = CjwNewsletterRenderingHooks::listOfEditionVersion( $objectVersion );
            $skin = is_object( $list ) && (string)$list->attribute( 'skin_name' ) !== '' ? (string)$list->attribute( 'skin_name' ) : 'default';
        }
        return CjwNewsletterLayoutSendRules::errors( true, CjwNewsletterRendering::layoutSkinExists( $skin ), $row->isPublished(), $skin );
    }

    /**
     * {fetch( 'newsletter', 'layout_edition', hash( 'node_id', $node_id ) )}: the layout state of an edition for its
     * window.
     *
     * @param int $nodeId a node of the edition
     * @return array( 'result' => hash( available, is_layout, can_edit, published, newer_draft, has_send, object_id,
     *               layout_id ) )
     */
    static function fetchEdition( $nodeId )
    {
        $out = array( 'available' => CjwNewsletterLayoutOutput::available(), 'is_layout' => false, 'can_edit' => false,
                      'published' => false, 'newer_draft' => false, 'has_send' => false, 'object_id' => 0, 'layout_id' => 0 );
        $node = eZContentObjectTreeNode::fetch( (int)$nodeId );
        if ( !$out['available'] || !$node || !$node->canRead() )
            return array( 'result' => $out );
        $object = $node->attribute( 'object' );
        $out['object_id'] = (int)$object->attribute( 'id' );
        $out['can_edit'] = CjwNewsletterLayoutEditions::canEdit( $object );
        $row = CjwNewsletterLayoutOutput::layoutOf( $out['object_id'] );
        if ( $row )
        {
            $out['is_layout'] = true;
            $out['published'] = $row->isPublished();
            $out['newer_draft'] = $row->hasNewerDraft();
            $out['layout_id'] = $row->editorLayoutId();
            $out['has_send'] = CjwNewsletterLayoutEditions::hasSend( $out['object_id'] );
        }
        return array( 'result' => $out );
    }

    /**
     * {fetch( 'newsletter', 'layout_check', hash( 'node_id', $node_id ) )}: the mail check of a layout edition (renders
     * the mail once; for the send form and the check page).
     *
     * @param int $nodeId
     * @return array( 'result' => hash( is_layout, published, newer_draft, warnings, size, limit, object_id ) )
     */
    static function fetchCheck( $nodeId )
    {
        $edition = self::fetchEdition( $nodeId );
        $out = $edition['result'];
        $out['warnings'] = array();
        $out['size'] = 0;
        $out['limit'] = CjwNewsletterLayoutOutput::available() ? CjwNewsletterLayoutEditions::clippingLimit() : 0;
        if ( !$out['is_layout'] )
            return array( 'result' => $out );
        $object = eZContentObject::fetch( $out['object_id'] );
        $check = $object ? CjwNewsletterLayoutEditions::check( $object, (int)$object->attribute( 'current_version' ) ) : false;
        if ( $check )
        {
            $out['warnings'] = $check['warnings'];
            $out['size'] = $check['size'];
        }
        return array( 'result' => $out );
    }

    /**
     * @param int $nodeId a node of an edition
     * @return bool the edition is a layout edition (and explayouts is available)
     */
    static function isLayoutEditionNode( $nodeId )
    {
        $node = eZContentObjectTreeNode::fetch( (int)$nodeId );
        return $node ? CjwNewsletterLayoutOutput::layoutOf( (int)$node->attribute( 'contentobject_id' ) ) !== null : false;
    }
}
