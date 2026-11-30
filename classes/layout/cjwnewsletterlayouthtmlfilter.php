<?php
/**
 * File containing the CjwNewsletterLayoutHtmlFilter class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage layout
 */

/**
 * Free HTML of a layout block (the html and rich_text blocks) on its way into a mail: removes what a mail must not
 * carry (scripts, frames, forms, embedded media, external style sheets, event attributes, javascript: links) and
 * says what it removed, so that the mail check can name the block. Style elements and class attributes stay and are
 * reported by findings(): they are not dangerous, but several mail programs ignore them. Kernel-free (DOM).
 *
 * HTML that needs no change is returned exactly as it came; placeholders and condition markers ([[...]]) are kept
 * as they are.
 *
 * @package cjw_newsletter
 * @subpackage layout
 */
class CjwNewsletterLayoutHtmlFilter
{
    /** the elements removed with their content */
    const ELEMENTS = array( 'script', 'noscript', 'iframe', 'frame', 'frameset', 'form', 'object', 'embed', 'applet',
                            'video', 'audio', 'link', 'base', 'meta' );

    /**
     * @param string $html
     * @return array( 'html' => string, 'removed' => string[] ) the removed element names, event attribute names and
     *               "javascript:" for a removed link, each once, in that order
     */
    static function clean( $html )
    {
        $html = (string)$html;
        if ( trim( $html ) === '' || strpos( $html, '<' ) === false )
            return array( 'html' => $html, 'removed' => array() );

        // placeholders and markers stay out of the parser (an attribute serialiser would escape their brackets)
        $tokens = array();
        $prepared = preg_replace_callback( '#\[\[[^\[\]<>]{1,200}\]\]#', function ( $m ) use ( &$tokens ) {
            $key = 'cjwnltoken' . count( $tokens ) . 'x';
            $tokens[$key] = $m[0];
            return $key;
        }, $html );

        $doc = new DOMDocument( '1.0', 'UTF-8' );
        $previous = libxml_use_internal_errors( true );
        $loaded = $doc->loadHTML( '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="cjwnlfilterroot">'
                                  . $prepared . '</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
        libxml_clear_errors();
        libxml_use_internal_errors( $previous );
        $root = $loaded ? $doc->getElementById( 'cjwnlfilterroot' ) : null;
        if ( !$root )
            return array( 'html' => '', 'removed' => array( 'unreadable' ) );

        $removed = array();
        $xpath = new DOMXPath( $doc );
        // in document order; one the parser put inside another is reported as well
        $nodes = array();
        foreach ( $xpath->query( './/*', $root ) as $node )
        {
            $name = strtolower( $node->nodeName );
            if ( in_array( $name, self::ELEMENTS, true ) )
            {
                $nodes[] = $node;
                $removed[$name] = true;
            }
        }
        foreach ( $nodes as $node )
        {
            if ( $node->parentNode )
                $node->parentNode->removeChild( $node );
        }
        foreach ( $xpath->query( './/*', $root ) as $element )
        {
            $names = array();
            foreach ( $element->attributes as $attribute )
                $names[] = $attribute->nodeName;
            foreach ( $names as $name )
            {
                $lower = strtolower( $name );
                if ( strpos( $lower, 'on' ) === 0 )
                {
                    $element->removeAttribute( $name );
                    $removed[$lower] = true;
                }
            }
        }
        foreach ( $xpath->query( './/*[@href or @src or @action or @formaction]', $root ) as $element )
        {
            foreach ( array( 'href', 'src', 'action', 'formaction' ) as $name )
            {
                if ( !$element->hasAttribute( $name ) )
                    continue;
                $value = preg_replace( '/[\x00-\x20]+/', '', html_entity_decode( $element->getAttribute( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
                if ( preg_match( '/^(javascript|vbscript|data:text\/html)/i', $value ) )
                {
                    $element->removeAttribute( $name );
                    $removed['javascript:'] = true;
                }
            }
        }
        if ( !$removed )
            return array( 'html' => $html, 'removed' => array() );

        $out = '';
        foreach ( $root->childNodes as $child )
            $out .= $doc->saveHTML( $child );
        $out = strtr( $out, $tokens );
        return array( 'html' => $out, 'removed' => array_keys( $removed ) );
    }

    /**
     * HTML as plain text for the text part: block elements end a paragraph, list items get "- ", a link is its text
     * followed by its address in brackets (only once when both are the same), an image is its alternative text in
     * square brackets; scripts and style elements are dropped.
     *
     * @param string $html
     * @return string
     */
    static function toText( $html )
    {
        $text = preg_replace( '#<(script|style|noscript)\b.*?</\1\s*>#is', '', (string)$html );
        $text = preg_replace_callback( '#<a\b[^>]*\bhref\s*=\s*"([^"]*)"[^>]*>(.*?)</a\s*>#is', function ( $m ) {
            $label = trim( strip_tags( $m[2] ) );
            $href = html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            return $label === '' || $label === $href || html_entity_decode( $label, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) === $href ? $href : $label . ' (' . $href . ')';
        }, $text );
        $text = preg_replace_callback( '#<img\b[^>]*>#i', function ( $m ) {
            return preg_match( '#\balt\s*=\s*"([^"]+)"#i', $m[0], $alt ) && trim( $alt[1] ) !== '' ? '[' . trim( $alt[1] ) . ']' : '';
        }, $text );
        $text = preg_replace( '#<br\s*/?>#i', "\n", $text );
        $text = preg_replace( '#<li\b[^>]*>#i', "\n- ", $text );
        $text = preg_replace( '#</?(p|div|h[1-6]|ul|ol|table|tr|blockquote|section|article|header|footer|hr)\b[^>]*>#i', "\n\n", $text );
        $text = preg_replace( '#</li\s*>#i', '', $text );
        $text = html_entity_decode( strip_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $lines = array();
        foreach ( explode( "\n", str_replace( array( "\r\n", "\r", "\t" ), array( "\n", "\n", ' ' ), $text ) ) as $line )
            $lines[] = trim( preg_replace( '/[ \x{00A0}]+/u', ' ', $line ) );
        $text = implode( "\n", $lines );
        $text = preg_replace( "/\n{3,}/", "\n\n", $text );
        // list items follow each other without an empty line
        $text = preg_replace( "/(^|\n)(- [^\n]*)\n\n(?=- )/", "$1$2\n", $text );
        $text = preg_replace( "/(^|\n)(- [^\n]*)\n\n(?=- )/", "$1$2\n", $text );
        return trim( $text );
    }

    /**
     * What stays in mail HTML but works in few mail programs.
     *
     * @param string $html
     * @return string[] "style" (a style element), "class" (a class attribute)
     */
    static function findings( $html )
    {
        $out = array();
        if ( preg_match( '#<style\b#i', (string)$html ) )
            $out[] = 'style';
        if ( preg_match( '#<[a-z][^>]*\sclass\s*=#i', (string)$html ) )
            $out[] = 'class';
        return $out;
    }
}
