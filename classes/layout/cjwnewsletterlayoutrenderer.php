<?php
/**
 * File containing the CjwNewsletterLayoutRenderer class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage layout
 */

/**
 * The mail rendering of a layout: walks a prepared layout (expLayoutsRenderer::prepareLayout()) zone by zone and
 * block by block, renders each block with its mail templates (HTML and text) and puts container children inside
 * their container. A block without mail templates is left out, with its children, and reported. Kernel-free: the
 * templates are looked up and fetched through the two callbacks.
 *
 * @package cjw_newsletter
 * @subpackage layout
 */
class CjwNewsletterLayoutRenderer
{
    /** pixels on the left and on the right of a block that is not inside a container */
    const SIDE_PADDING = 24;
    /** pixels between the two cells of a two_columns block */
    const COLUMN_GAP = 24;

    /**
     * @param array $layout the prepared layout: zones, each with blocks (id, definition_identifier, parent_id,
     *                      placeholder, values ...) in their order
     * @param callable $templates function ( string $definitionIdentifier ): array( 'html' => uri, 'text' => uri )|false
     * @param callable $fetch function ( string $uri, array $block, array $children ): string, where $children is
     *                        array( 'html' => string, 'text' => string, 'placeholders' => array( name => array( 'html', 'text' ) ) )
     *                        with the rendered children of a container
     * @param int $contentWidth the content width of the skin: every block passed to $fetch carries mail_width (the
     *                          pixels its content may use) and mail_nested (true inside a container, which pads it)
     * @return array( 'html' => string, 'text' => string, 'left_out' => int[], 'blocks' => array( id => array(
     *               'definition_identifier', 'html', 'text' ) ) ) blocks in the order they were rendered
     */
    static function render( array $layout, callable $templates, callable $fetch, $contentWidth = 600 )
    {
        $topWidth = max( 100, (int)$contentWidth - 2 * self::SIDE_PADDING );
        $result = array( 'html' => '', 'text' => '', 'left_out' => array(), 'blocks' => array() );
        $zones = isset( $layout['zones'] ) && is_array( $layout['zones'] ) ? $layout['zones'] : array();
        foreach ( $zones as $zone )
        {
            $blocks = array();
            foreach ( is_array( $zone ) && isset( $zone['blocks'] ) && is_array( $zone['blocks'] ) ? $zone['blocks'] : array() as $block )
            {
                if ( is_array( $block ) && isset( $block['id'] ) && (int)$block['id'] > 0 && isset( $block['definition_identifier'] ) )
                    $blocks[(int)$block['id']] = $block;
            }
            $children = array();
            foreach ( $blocks as $id => $block )
            {
                $parent = isset( $block['parent_id'] ) ? (int)$block['parent_id'] : 0;
                // a parent outside the zone counts as none
                $children[$parent > 0 && isset( $blocks[$parent] ) ? $parent : 0][] = $id;
            }
            foreach ( isset( $children[0] ) ? $children[0] : array() as $id )
            {
                $part = self::renderBlock( $id, $blocks, $children, $templates, $fetch, $result, array(), $topWidth, false );
                $result['html'] .= $part['html'];
                $result['text'] .= $part['text'];
            }
        }
        return $result;
    }

    /**
     * @return array( 'html' => string, 'text' => string )
     */
    protected static function renderBlock( $id, array $blocks, array $children, callable $templates, callable $fetch, array &$result, array $path, $width, $nested )
    {
        $empty = array( 'html' => '', 'text' => '' );
        if ( in_array( $id, $path, true ) )
            return $empty;
        $block = $blocks[$id];
        $block['mail_width'] = (int)$width;
        $block['mail_nested'] = (bool)$nested;
        $columns = $block['definition_identifier'] === 'two_columns'
            ? self::columnWidths( isset( $block['view_type'] ) ? (string)$block['view_type'] : '', $width ) : null;
        if ( $columns )
            $block['mail_columns'] = $columns;
        $uris = $templates( (string)$block['definition_identifier'] );
        if ( !is_array( $uris ) || empty( $uris['html'] ) || empty( $uris['text'] ) )
        {
            $result['left_out'][] = (int)$id;
            return $empty;
        }

        $inner = array( 'html' => '', 'text' => '', 'placeholders' => array() );
        $path[] = $id;
        foreach ( isset( $children[$id] ) ? $children[$id] : array() as $childId )
        {
            $placeholder = isset( $blocks[$childId]['placeholder'] ) ? (string)$blocks[$childId]['placeholder'] : '';
            $childWidth = $columns ? ( $placeholder === 'right' ? $columns[1] : $columns[0] ) : $width;
            $part = self::renderBlock( $childId, $blocks, $children, $templates, $fetch, $result, $path, $childWidth, true );
            if ( !isset( $inner['placeholders'][$placeholder] ) )
                $inner['placeholders'][$placeholder] = $empty;
            $inner['placeholders'][$placeholder]['html'] .= $part['html'];
            $inner['placeholders'][$placeholder]['text'] .= $part['text'];
            $inner['html'] .= $part['html'];
            $inner['text'] .= $part['text'];
        }

        $html = (string)$fetch( (string)$uris['html'], $block, $inner );
        $text = (string)$fetch( (string)$uris['text'], $block, $inner );
        $result['blocks'][(int)$id] = array( 'definition_identifier' => (string)$block['definition_identifier'], 'html' => $html, 'text' => $text );
        return array( 'html' => $html, 'text' => $text );
    }

    /**
     * The pixel widths of the two cells of a two_columns block (its view type gives the split; the cells have
     * COLUMN_GAP between them).
     *
     * @param string $viewType two_columns_50_50 (default), two_columns_33_66, two_columns_66_33
     * @param int $width
     * @return int[] left, right
     */
    static function columnWidths( $viewType, $width )
    {
        $inner = max( 0, (int)$width - self::COLUMN_GAP );
        switch ( $viewType )
        {
            case 'two_columns_33_66':
                $left = (int)floor( $inner / 3 );
                break;
            case 'two_columns_66_33':
                $left = $inner - (int)floor( $inner / 3 );
                break;
            default:
                $left = (int)floor( $inner / 2 );
        }
        return array( $left, $inner - $left );
    }
}
