<?php
/**
 * File containing the CjwNewsletterLayoutCheck class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage layout
 */

/**
 * The mail check of a layout edition: what in the rendered mail will not work in every mail program. Every finding
 * is a warning that names its block (0 for the whole mail); none stops a send. The check reads the mail as it is
 * rendered, it does not open it in mail programs. Kernel-free.
 *
 * Codes: size (the HTML part is above the clipping limit), alt_missing (an image without alternative text),
 * width_unknown (an image given by its address, scaled by the mail program), left_out (a block without a mail
 * rendering), html_removed (free HTML that lost elements or attributes), html_style (free HTML with a style element
 * or classes), shared_text (text written into a block, the same in every language of the list).
 *
 * @package cjw_newsletter
 * @subpackage layout
 */
class CjwNewsletterLayoutCheck
{
    const CONTEXT = 'cjw_newsletter/layout';

    /** the blocks whose own text has no language */
    const TEXT_BLOCKS = array( 'title', 'text', 'rich_text', 'html', 'button', 'quote', 'card' );

    /** the blocks that show an image given by its address */
    const ADDRESS_IMAGE_BLOCKS = array( 'image', 'card' );

    /** the blocks of free HTML (as CjwNewsletterLayoutOutput::FREE_HTML) */
    const FREE_HTML_BLOCKS = array( 'html', 'rich_text' );

    /**
     * @param string $html the HTML part of the mail
     * @param string $text the text part
     * @param array $blocks block id => array( 'definition_identifier', 'html' ) (CjwNewsletterLayoutOutput::summary())
     * @param string[] $listLanguages the languages of the list
     * @param int[] $leftOut the blocks left out of the mail
     * @param array $removed block id => string[] what the HTML filter removed
     * @param int $limit the clipping limit in bytes
     * @param callable|null $tr function ( string $text, array $values ): string; null: ezpI18n
     * @return array[] array( 'level' => 'warning', 'block_id' => int, 'code' => string, 'message' => string )
     */
    static function check( $html, $text, array $blocks, array $listLanguages, array $leftOut, array $removed, $limit = 102400, $tr = null )
    {
        if ( $tr === null )
            $tr = function ( $message, array $values = array() ) { return ezpI18n::tr( self::CONTEXT, $message, null, $values ); };
        $out = array();
        $add = function ( $blockId, $code, $message ) use ( &$out ) {
            $out[] = array( 'level' => 'warning', 'block_id' => (int)$blockId, 'code' => $code, 'message' => $message );
        };

        $size = strlen( (string)$html );
        if ( $limit > 0 && $size > $limit )
            $add( 0, 'size', $tr( 'The HTML part has %size bytes, more than %limit: some mail programs cut the mail and show the rest only behind a link.',
                                  array( '%size' => $size, '%limit' => (int)$limit ) ) );

        foreach ( $leftOut as $id )
            $add( $id, 'left_out', $tr( 'This block has no mail rendering and is not shown in the mail.' ) );

        $multiLanguage = count( array_unique( $listLanguages ) ) > 1;
        foreach ( $blocks as $id => $block )
        {
            $definition = isset( $block['definition_identifier'] ) ? (string)$block['definition_identifier'] : '';
            $blockHtml = isset( $block['html'] ) ? (string)$block['html'] : '';
            preg_match_all( '#<img\b[^>]*>#i', $blockHtml, $images );
            foreach ( $images[0] as $img )
            {
                if ( !preg_match( '#\salt\s*=\s*"\s*[^"\s][^"]*"#i', $img ) )
                {
                    $add( $id, 'alt_missing', $tr( 'An image of this block has no alternative text: readers who block images, and screen readers, get nothing in its place.' ) );
                    break;
                }
            }
            if ( $images[0] && in_array( $definition, self::ADDRESS_IMAGE_BLOCKS, true ) )
                $add( $id, 'width_unknown', $tr( 'The image is given by its address and its size is not known: the mail shows it at the width of its place and the mail program scales it.' ) );
            if ( isset( $removed[$id] ) && $removed[$id] )
                $add( $id, 'html_removed', $tr( 'Removed from the HTML of this block, as mail programs do not run or show it: %list.',
                                                array( '%list' => implode( ', ', (array)$removed[$id] ) ) ) );
            if ( in_array( $definition, self::FREE_HTML_BLOCKS, true ) && CjwNewsletterLayoutHtmlFilter::findings( $blockHtml ) )
                $add( $id, 'html_style', $tr( 'The HTML of this block has style elements or classes: several mail programs ignore them. Inline styles work.' ) );
            if ( $multiLanguage && in_array( $definition, self::TEXT_BLOCKS, true ) )
                $add( $id, 'shared_text', $tr( 'The text of this block is the same in every language of the list: block text has no translation.' ) );
        }
        return $out;
    }
}

