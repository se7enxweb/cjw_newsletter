<?php
/**
 * File containing the CjwNewsletterLayoutOutput class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage layout
 */

/**
 * The output command's part of layout editions: whether an edition is rendered with the skin's classic templates or
 * with the skin's layout frame and the edition's blocks, and the rendering of those blocks (the published state of
 * the layout, each block with its mail templates in the template engine of the command).
 *
 * Everything that needs explayouts is behind available(): without explayouts (or with one that has no mail
 * layouts) every edition is rendered as a classic one.
 *
 * @package cjw_newsletter
 * @subpackage layout
 */
class CjwNewsletterLayoutOutput
{
    /** the blocks whose content is free HTML: it goes through CjwNewsletterLayoutHtmlFilter */
    const FREE_HTML = array( 'html', 'rich_text' );

    /** @return bool explayouts is active and knows mail layouts */
    static function available()
    {
        return class_exists( 'expLayoutsRenderer' ) && class_exists( 'expLayoutsLayoutType' )
            && defined( 'expLayoutsLayoutType::GROUP_MAIL' )
            && method_exists( 'expLayoutsBlockHandlerFactory', 'mailTemplates' );
    }

    /**
     * @param bool $hasRow the edition has a row in cjwnl_edition_layout
     * @param bool $layoutsAvailable available()
     * @return string classic or layout
     */
    static function templateSet( $hasRow, $layoutsAvailable )
    {
        return $hasRow && $layoutsAvailable ? 'layout' : 'classic';
    }

    /**
     * @param string $skin
     * @param string $set classic or layout
     * @return array( 'html' => uri, 'text' => uri )
     */
    static function templates( $skin, $set )
    {
        $prefix = 'design:newsletter/skin/' . $skin . '/outputformat/' . ( $set === 'layout' ? 'layout_' : '' );
        return array( 'html' => $prefix . 'html.tpl', 'text' => $prefix . 'text.tpl' );
    }

    /** @return bool the content of the block is free HTML */
    static function isFreeHtml( $definitionIdentifier )
    {
        return in_array( (string)$definitionIdentifier, self::FREE_HTML, true );
    }

    /**
     * @param int $editionObjectId
     * @return CjwNewsletterEditionLayout|null the row of a layout edition, null for a classic edition and whenever
     *         explayouts is not available
     */
    static function layoutOf( $editionObjectId )
    {
        if ( !self::available() || !class_exists( 'CjwNewsletterEditionLayout' ) )
            return null;
        return CjwNewsletterEditionLayout::fetchByEdition( (int)$editionObjectId );
    }

    /**
     * Renders the published state of the edition's layout with the mail templates of its blocks, in $tpl (the
     * template engine of the output command, which has the variables of CjwNewsletterRendering::prepareTemplate()).
     *
     * @param CjwNewsletterEditionLayout $row
     * @param eZTemplate $tpl
     * @param array $skin CjwNewsletterRendering::skinSettings()
     * @param string $language the language of the output
     * @return array( 'html', 'text', 'left_out' => int[], 'removed' => array( block id => string[] ), 'blocks' =>
     *               array( block id => array( 'definition_identifier', 'html', 'text' ) ), 'published' => bool,
     *               'layout_id' => int )
     */
    static function render( $row, $tpl, array $skin, $language )
    {
        $result = array( 'html' => '', 'text' => '', 'left_out' => array(), 'removed' => array(), 'blocks' => array(),
                         'published' => false, 'layout_id' => 0 );
        $layout = $row->publishedLayout();
        if ( !$layout )
            return $result;
        $result['published'] = true;
        $result['layout_id'] = (int)$layout->attribute( 'id' );
        // the edition-articles block shows the articles of this edition
        $edition = eZContentObject::fetch( (int)$row->attribute( 'contentobject_id' ) );
        CjwNewsletterArticlesBlockHandler::$editionNodeId = $edition ? (int)$edition->attribute( 'main_node_id' ) : 0;
        $prepared = expLayoutsRenderer::prepareLayout( $layout, CjwNewsletterEditionLayout::STATUS_PUBLISHED );
        if ( !is_array( $prepared ) )
            return $result;

        $removed = array();
        $templates = function ( $definitionIdentifier ) {
            return expLayoutsBlockHandlerFactory::mailTemplates( $definitionIdentifier );
        };
        $fetch = function ( $uri, array $block, array $children ) use ( $tpl, $skin, $language, &$removed ) {
            $html = '';
            if ( self::isFreeHtml( $block['definition_identifier'] ) )
            {
                $content = isset( $block['values']['content'] ) ? (string)$block['values']['content'] : '';
                $clean = CjwNewsletterLayoutHtmlFilter::clean( $content );
                $html = $clean['html'];
                if ( $clean['removed'] )
                    $removed[(int)$block['id']] = $clean['removed'];
            }
            $tpl->setVariable( 'block', $block );
            $tpl->setVariable( 'skin', $skin );
            $tpl->setVariable( 'children', $children );
            $tpl->setVariable( 'mail_html', $html );
            $tpl->setVariable( 'mail_text', $html === '' ? '' : CjwNewsletterLayoutHtmlFilter::toText( $html ) );
            $tpl->setVariable( 'newsletter_language', (string)$language );
            return $tpl->fetch( $uri );
        };
        $rendered = CjwNewsletterLayoutRenderer::render( $prepared, $templates, $fetch, isset( $skin['content_width'] ) ? (int)$skin['content_width'] : 600 );
        foreach ( array( 'block', 'children', 'mail_html', 'mail_text' ) as $name )
            $tpl->unsetVariable( $name );
        return array_merge( $result, $rendered, array( 'removed' => $removed ) );
    }

    /**
     * What the output array of the command carries for the check of a layout edition (no bodies: they are in
     * 'body' already).
     *
     * @param array $rendered render()
     * @return array( 'layout_id', 'published', 'left_out', 'removed', 'blocks' => array( id => definition identifier ) )
     */
    static function summary( array $rendered )
    {
        $blocks = array();
        foreach ( $rendered['blocks'] as $id => $block )
            $blocks[(int)$id] = array( 'definition_identifier' => $block['definition_identifier'], 'html' => $block['html'] );
        return array( 'layout_id' => (int)$rendered['layout_id'], 'published' => (bool)$rendered['published'],
                      'left_out' => array_values( $rendered['left_out'] ), 'removed' => $rendered['removed'], 'blocks' => $blocks );
    }
}
