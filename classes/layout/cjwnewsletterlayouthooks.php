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
     * @param int $nodeId a node of an edition
     * @return bool the edition is a layout edition (and explayouts is available)
     */
    static function isLayoutEditionNode( $nodeId )
    {
        $node = eZContentObjectTreeNode::fetch( (int)$nodeId );
        return $node ? CjwNewsletterLayoutOutput::layoutOf( (int)$node->attribute( 'contentobject_id' ) ) !== null : false;
    }
}
