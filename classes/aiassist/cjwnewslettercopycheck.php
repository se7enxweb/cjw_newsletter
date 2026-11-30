<?php
/**
 * File containing the CjwNewsletterCopyCheck class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage aiassist
 */

/**
 * The rule checks of an edition before it is sent, without any AI request. Kernel-free: the outputs, the settings,
 * the link state and the AI marks are given.
 *
 * A finding is array( id, level (warning|info), format (output format id, null for the edition as a whole), place,
 * args (values for the text) ). The ids:
 *
 *   subject_length       the subject (placeholders counted as written) is longer than SubjectRecommendedLength
 *   preheader            the element with PreheaderClass is missing or longer than PreheaderRecommendedLength
 *   unsubscribe_link     no unsubscribe link or placeholder in a body
 *   required_text        a text of RequiredText[] is missing in a body (case-insensitive)
 *   image_alt            an image without alt attribute (alt="" is fine: a decorative image)
 *   empty_link           a link without a target (no href, empty, or #)
 *   broken_link          a link the site's link check found not valid
 *   unchecked_link       a link the link check has not checked (info)
 *   subject_caps         the letters of the subject are mostly capitals (CapitalsShare)
 *   subject_exclamation  more exclamation marks than MaxExclamationMarks
 *   image_only           HTML with images and less text than MinTextCharacters
 *   unchecked_ai         a field of the edition or an article still marked as unchecked AI text
 *
 * @package cjw_newsletter
 * @subpackage aiassist
 */
class CjwNewsletterCopyCheck
{
    /** every check id, in the order they are shown */
    static $ids = array( 'unsubscribe_link', 'required_text', 'broken_link', 'empty_link', 'image_alt', 'subject_length', 'preheader',
                         'subject_caps', 'subject_exclamation', 'image_only', 'unchecked_ai', 'unchecked_link' );

    /** what counts as an unsubscribe link */
    static $unsubscribeTokens = array( '#_hash_unsubscribe_#', '[[unsubscribe_url]]', '[[manage_url]]', 'newsletter/unsubscribe/' );

    /**
     * @return array the defaults of [CopyCheckSettings]
     */
    static function defaults()
    {
        return array( 'Enabled' => 'enabled', 'SubjectRecommendedLength' => 60, 'PreheaderClass' => '', 'PreheaderRecommendedLength' => 100,
                      'RequiredText' => array(), 'CapitalsShare' => 0.6, 'MaxExclamationMarks' => 1, 'MinTextCharacters' => 200,
                      'BlockingChecks' => array() );
    }

    /**
     * @return array [CopyCheckSettings] of cjw_newsletter.ini with the defaults filled in
     */
    static function settings()
    {
        $settings = self::defaults();
        if ( class_exists( 'eZINI', false ) )
        {
            $ini = eZINI::instance( 'cjw_newsletter.ini' );
            foreach ( array_keys( $settings ) as $name )
                if ( $ini->hasVariable( 'CopyCheckSettings', $name ) )
                    $settings[$name] = $ini->variable( 'CopyCheckSettings', $name );
        }
        return self::normaliseSettings( $settings );
    }

    /** @return array the settings with their types */
    static function normaliseSettings( array $settings )
    {
        $settings = array_merge( self::defaults(), $settings );
        foreach ( array( 'SubjectRecommendedLength', 'PreheaderRecommendedLength', 'MaxExclamationMarks', 'MinTextCharacters' ) as $name )
            $settings[$name] = max( 0, (int)$settings[$name] );
        $settings['CapitalsShare'] = (float)str_replace( ',', '.', (string)$settings['CapitalsShare'] );
        $settings['PreheaderClass'] = trim( (string)$settings['PreheaderClass'] );
        foreach ( array( 'RequiredText', 'BlockingChecks' ) as $name )
            $settings[$name] = array_values( array_filter( array_map( 'trim', array_map( 'strval', (array)$settings[$name] ) ), 'strlen' ) );
        return $settings;
    }

    /**
     * @param array $outputs output format id => array( subject, html, text )
     * @param array $settings [CopyCheckSettings]
     * @param callable $urlState function( $url ) => array( state => valid|broken|unknown, last_checked => int )
     * @param callable|null $aiMarks function() => array of array( object, field ); null without the AI marks
     * @return array the findings
     */
    static function check( array $outputs, array $settings, callable $urlState, ?callable $aiMarks = null )
    {
        $settings = self::normaliseSettings( $settings );
        $findings = array();
        $subjects = array();
        $urls = array();
        foreach ( $outputs as $formatId => $output )
        {
            $subject = isset( $output['subject'] ) ? trim( (string)$output['subject'] ) : '';
            $html = isset( $output['html'] ) ? (string)$output['html'] : '';
            $text = isset( $output['text'] ) ? (string)$output['text'] : '';
            if ( $subject !== '' && !isset( $subjects[$subject] ) )
            {
                $subjects[$subject] = true;
                $findings = array_merge( $findings, self::subjectChecks( $subject, $formatId, $settings ) );
            }
            $bodies = array();
            if ( trim( $html ) !== '' )
                $bodies['html'] = $html;
            if ( trim( $text ) !== '' )
                $bodies['text'] = $text;
            if ( !$bodies )
                continue;

            $all = implode( "\n", $bodies );
            $found = false;
            foreach ( self::$unsubscribeTokens as $token )
                if ( stripos( $all, $token ) !== false )
                    $found = true;
            if ( !$found )
                $findings[] = self::finding( 'unsubscribe_link', $formatId );

            foreach ( $settings['RequiredText'] as $required )
                foreach ( $bodies as $part => $body )
                {
                    $plain = $part === 'html' ? CjwNewsletterAiInput::htmlToText( $body ) . ' ' . $body : $body;
                    if ( mb_stripos( $plain, $required ) === false )
                        $findings[] = self::finding( 'required_text', $formatId, $required, array( '%text' => $required, '%part' => $part ) );
                }

            if ( isset( $bodies['html'] ) )
                $findings = array_merge( $findings, self::htmlChecks( $bodies['html'], $formatId, $settings, $urlState, $urls ) );
        }
        if ( $aiMarks !== null )
            foreach ( (array)$aiMarks() as $mark )
                $findings[] = self::finding( 'unchecked_ai', null, $mark['object'] . ': ' . $mark['field'],
                                             array( '%object' => $mark['object'], '%field' => $mark['field'] ) );
        return self::sorted( $findings );
    }

    /** @return array the findings in the order of $ids, each id's findings in their order */
    protected static function sorted( array $findings )
    {
        $order = array_flip( self::$ids );
        $keyed = array();
        foreach ( array_values( $findings ) as $i => $finding )
            $keyed[] = array( $order[$finding['id']], $i, $finding );
        sort( $keyed );
        return array_column( $keyed, 2 );
    }

    protected static function finding( $id, $format, $place = '', array $args = array() )
    {
        return array( 'id' => $id, 'level' => $id === 'unchecked_link' ? 'info' : 'warning', 'format' => $format === null ? null : (int)$format,
                      'place' => (string)$place, 'args' => $args );
    }

    protected static function subjectChecks( $subject, $formatId, array $settings )
    {
        $findings = array();
        $length = mb_strlen( $subject );
        if ( $settings['SubjectRecommendedLength'] > 0 && $length > $settings['SubjectRecommendedLength'] )
            $findings[] = self::finding( 'subject_length', $formatId, $subject, array( '%length' => $length, '%limit' => $settings['SubjectRecommendedLength'] ) );
        // placeholders are not the editor's letters
        $letters = preg_replace( '/\[\[[^\]]*\]\]|#_[a-z0-9_]+_#/i', '', $subject );
        $all = preg_match_all( '/\p{L}/u', $letters );
        $upper = preg_match_all( '/\p{Lu}/u', $letters );
        if ( $all >= 4 && $settings['CapitalsShare'] > 0 && $upper / $all >= $settings['CapitalsShare'] )
            $findings[] = self::finding( 'subject_caps', $formatId, $subject );
        $marks = substr_count( $subject, '!' );
        if ( $marks > $settings['MaxExclamationMarks'] )
            $findings[] = self::finding( 'subject_exclamation', $formatId, $subject, array( '%count' => $marks, '%limit' => $settings['MaxExclamationMarks'] ) );
        return $findings;
    }

    /** @return DOMDocument the HTML parsed, errors suppressed */
    static function dom( $html )
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors( true );
        $dom->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NONET );
        libxml_clear_errors();
        libxml_use_internal_errors( $previous );
        // style sheets and scripts are no text of the mail
        foreach ( array( 'style', 'script' ) as $tag )
            foreach ( iterator_to_array( $dom->getElementsByTagName( $tag ) ) as $node )
                $node->parentNode->removeChild( $node );
        return $dom;
    }

    protected static function htmlChecks( $html, $formatId, array $settings, callable $urlState, array &$urls )
    {
        $findings = array();
        $dom = self::dom( $html );
        $xpath = new DOMXPath( $dom );

        if ( $settings['PreheaderClass'] !== '' )
        {
            $nodes = $xpath->query( "//*[contains(concat(' ', normalize-space(@class), ' '), ' " . str_replace( "'", '', $settings['PreheaderClass'] ) . " ')]" );
            if ( !$nodes || $nodes->length === 0 )
                $findings[] = self::finding( 'preheader', $formatId, '', array( '%class' => $settings['PreheaderClass'] ) );
            else
            {
                $preheader = trim( preg_replace( '/\s+/u', ' ', $nodes->item( 0 )->textContent ) );
                if ( $preheader === '' || mb_strlen( $preheader ) > $settings['PreheaderRecommendedLength'] )
                    $findings[] = self::finding( 'preheader', $formatId, $preheader,
                        array( '%class' => $settings['PreheaderClass'], '%length' => mb_strlen( $preheader ), '%limit' => $settings['PreheaderRecommendedLength'] ) );
            }
        }

        $images = $dom->getElementsByTagName( 'img' );
        foreach ( $images as $img )
            if ( !$img->hasAttribute( 'alt' ) )
                $findings[] = self::finding( 'image_alt', $formatId, (string)$img->getAttribute( 'src' ) );

        foreach ( $dom->getElementsByTagName( 'a' ) as $a )
        {
            $label = trim( preg_replace( '/\s+/u', ' ', $a->textContent ) );
            if ( !$a->hasAttribute( 'href' ) )
            {
                // a named anchor is a target, not a link
                if ( !$a->hasAttribute( 'name' ) && !$a->hasAttribute( 'id' ) )
                    $findings[] = self::finding( 'empty_link', $formatId, $label );
                continue;
            }
            $href = trim( (string)$a->getAttribute( 'href' ) );
            if ( $href === '' || $href === '#' )
            {
                $findings[] = self::finding( 'empty_link', $formatId, $label );
                continue;
            }
            if ( !preg_match( '#^https?://#i', $href ) || strpos( $href, '[[' ) !== false || preg_match( '/#_[a-z0-9_]+_#/i', $href ) )
                continue;
            if ( isset( $urls[$href] ) )
                continue;
            $urls[$href] = true;
            $state = $urlState( $href );
            $state = is_array( $state ) ? $state : array( 'state' => 'unknown', 'last_checked' => 0 );
            if ( $state['state'] === 'broken' )
                $findings[] = self::finding( 'broken_link', $formatId, $href, array( '%url' => $href, '%checked' => isset( $state['last_checked'] ) ? (int)$state['last_checked'] : 0 ) );
            elseif ( $state['state'] === 'unknown' )
                $findings[] = self::finding( 'unchecked_link', $formatId, $href, array( '%url' => $href ) );
        }

        if ( $images->length > 0 )
        {
            $body = $dom->getElementsByTagName( 'body' )->item( 0 );
            $text = $body ? $body->textContent : $dom->textContent;
            $count = mb_strlen( trim( preg_replace( '/\s+/u', ' ', $text ) ) );
            if ( $count < $settings['MinTextCharacters'] )
                $findings[] = self::finding( 'image_only', $formatId, '', array( '%count' => $count, '%limit' => $settings['MinTextCharacters'], '%images' => $images->length ) );
        }
        return $findings;
    }
}

?>
