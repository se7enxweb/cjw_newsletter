<?php
/**
 * File containing the CjwNewsletterAiInput class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage aiassist
 */

/**
 * What a request to the AI service may contain: the edition's own content as rendered for the send, before any
 * subscriber's values are put in (CjwNewsletterEdition::getOutputRaw()), with its placeholders and conditions as
 * they are, the list's name and the language. Nothing of a subscriber, a statistic or a segment is ever read here.
 *
 * @package cjw_newsletter
 * @subpackage aiassist
 */
class CjwNewsletterAiInput
{
    /**
     * Builds the input from rendered outputs (pure).
     *
     * @param array $outputs output format id => array( subject, html, text )
     * @param string $listName
     * @param string $languageName
     * @param int $max the most characters of text
     * @return array subject, text, truncated (bool), list, language
     */
    static function fromOutputs( array $outputs, $listName, $languageName, $max )
    {
        $subject = '';
        $text = '';
        $html = '';
        foreach ( $outputs as $output )
        {
            if ( $subject === '' && isset( $output['subject'] ) )
                $subject = trim( (string)$output['subject'] );
            if ( $text === '' && isset( $output['text'] ) )
                $text = trim( (string)$output['text'] );
            if ( $html === '' && isset( $output['html'] ) )
                $html = trim( (string)$output['html'] );
        }
        if ( $text === '' && $html !== '' )
            $text = self::htmlToText( $html );
        $text = self::normalise( $text );
        $max = max( 1, (int)$max );
        $truncated = mb_strlen( $text ) > $max;
        if ( $truncated )
            $text = rtrim( mb_substr( $text, 0, $max ) );
        return array( 'subject' => self::normalise( $subject ), 'text' => $text, 'truncated' => $truncated,
                      'list' => trim( (string)$listName ), 'language' => trim( (string)$languageName ), 'max' => $max );
    }

    /**
     * @param string $html
     * @return string the text of the HTML: line breaks for blocks, entities decoded
     */
    static function htmlToText( $html )
    {
        $html = preg_replace( '#<(script|style|head)\b[^>]*>.*?</\1>#is', ' ', (string)$html );
        $html = preg_replace( '#<br\s*/?>#i', "\n", $html );
        $html = preg_replace( '#</(p|div|h[1-6]|li|tr|table|blockquote)>#i', "\n", $html );
        return html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }

    /** @return string spaces collapsed per line, at most one empty line in a row */
    static function normalise( $text )
    {
        $text = str_replace( array( "\r\n", "\r" ), "\n", (string)$text );
        $text = preg_replace( "/[ \t\x{00A0}]+/u", ' ', $text );
        $text = preg_replace( "/ *\n */", "\n", $text );
        $text = preg_replace( "/\n{3,}/", "\n\n", $text );
        return trim( $text );
    }

    /**
     * @param array $input of fromOutputs()
     * @return string the input as the content of a request
     */
    static function asPromptText( array $input )
    {
        return "Newsletter list: " . $input['list'] . "\n"
             . "Language: " . $input['language'] . "\n"
             . "Subject: " . $input['subject'] . "\n\n"
             . "Text" . ( $input['truncated'] ? ' (the start only)' : '' ) . ":\n" . $input['text'];
    }

    /**
     * @return string the instruction about placeholders every request carries
     */
    static function placeholderRule()
    {
        return 'Tokens like [[first_name]], [[unsubscribe_url]] or #_hash_unsubscribe_# are placeholders that are filled in for each reader later: keep them exactly as they are, never invent values for them.';
    }

    /**
     * Builds the input of an edition: its outputs as getOutputRaw() renders them for the send, in one language.
     *
     * @param eZContentObject $editionObject
     * @param int $version
     * @param string $language a locale ('' = the list's main language)
     * @param int|null $max (default [AiAssistSettings] MaxInputCharacters)
     * @return array of fromOutputs(), plus error (bool) when nothing could be rendered
     */
    static function forEdition( $editionObject, $version, $language, $max = null )
    {
        $outputs = self::outputs( $editionObject, $version, $language, $list );
        $languageName = (string)$language;
        if ( $languageName !== '' && class_exists( 'eZContentLanguage' ) )
        {
            $lang = eZContentLanguage::fetchByLocale( $languageName );
            if ( $lang )
                $languageName = $lang->attribute( 'name' ) . ' (' . $language . ')';
        }
        $listName = '';
        if ( $list )
        {
            $listObject = eZContentObject::fetch( (int)$list->attribute( 'contentobject_id' ) );
            $listName = $listObject ? (string)$listObject->attribute( 'name' ) : '';
        }
        $settings = CjwNewsletterAi::settings();
        $input = self::fromOutputs( $outputs, $listName, $languageName, $max === null ? $settings['MaxInputCharacters'] : $max );
        $input['error'] = !$outputs;
        return $input;
    }

    /**
     * The raw outputs of an edition (before conditions and placeholders are resolved), per output format of its list.
     *
     * @param eZContentObject $editionObject
     * @param int $version
     * @param string $language '' or the main language: the main output
     * @param CjwNewsletterList|null $list set to the edition's list
     * @return array format id => array( subject, html, text )
     */
    static function outputs( $editionObject, $version, $language, &$list = null )
    {
        $list = null;
        $edition = self::edition( $editionObject, $version );
        if ( !$edition )
            return array();
        $list = $edition->attribute( 'list_attribute_content' );
        if ( !is_object( $list ) )
            return array();
        $main = CjwNewsletterRendering::mainLanguage( $list );
        $language = ( (string)$language === '' || (string)$language === $main ) ? '' : (string)$language;
        $outputs = array();
        foreach ( (array)$list->attribute( 'output_format_array' ) as $formatId => $formatName )
        {
            $raw = CjwNewsletterEdition::getOutputRaw( (int)$editionObject->attribute( 'id' ), (int)$version, (int)$formatId,
                $list->attribute( 'main_siteaccess' ), (string)$list->attribute( 'skin_name' ), 0, $language );
            if ( !empty( $raw['error'] ) )
                continue;
            $outputs[(int)$formatId] = array( 'name' => (string)$formatName, 'subject' => isset( $raw['subject'] ) ? (string)$raw['subject'] : '',
                'html' => isset( $raw['body']['html'] ) ? (string)$raw['body']['html'] : '',
                'text' => isset( $raw['body']['text'] ) ? (string)$raw['body']['text'] : '' );
        }
        return $outputs;
    }

    /**
     * @return CjwNewsletterEdition|null the edition content of the object version
     */
    static function edition( $editionObject, $version )
    {
        if ( !is_object( $editionObject ) )
            return null;
        $objectVersion = $editionObject->version( (int)$version );
        if ( !$objectVersion )
            return null;
        $dataMap = $objectVersion->attribute( 'data_map' );
        if ( !isset( $dataMap['newsletter_edition'] ) )
            return null;
        $content = $dataMap['newsletter_edition']->attribute( 'content' );
        return $content instanceof CjwNewsletterEdition ? $content : null;
    }
}

?>
