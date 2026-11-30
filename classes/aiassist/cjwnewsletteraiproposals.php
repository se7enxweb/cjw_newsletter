<?php
/**
 * File containing the CjwNewsletterAiProposals class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage aiassist
 */

/**
 * Subject proposals for the A/B test: the request, the cleaning of the answer, the proposals remembered per edition
 * in the session, and the origin of a tested subject (ai only for a proposal used byte for byte). Kernel-free.
 *
 * @package cjw_newsletter
 * @subpackage aiassist
 */
class CjwNewsletterAiProposals
{
    /** the longest subject of a variant (cjwnl_ab_variant.subject) */
    const MAX_LENGTH = 255;

    /** the proposals remembered per edition */
    const REMEMBERED = 20;

    /**
     * @param array $input of CjwNewsletterAiInput
     * @param string $toneGuide
     * @param int $count
     * @param int $recommendedLength
     * @return array system, user
     */
    static function prompt( array $input, $toneGuide, $count, $recommendedLength )
    {
        $count = max( 1, (int)$count );
        $system = 'You propose subject lines for an e-mail newsletter edition. Write ' . $count . ' different subject lines in the language of the edition'
                . ' for an A/B test, each at most ' . max( 10, (int)$recommendedLength ) . ' characters, one line, no quotation marks around it.'
                . ' They must be true to the content: do not promise anything the edition does not say.'
                . "\nTone of the newsletter: " . trim( (string)$toneGuide )
                . "\n" . CjwNewsletterAiInput::placeholderRule()
                . "\nAnswer with JSON only, in this form: {\"subjects\": [\"...\", \"...\"]}";
        return array( 'system' => $system, 'user' => CjwNewsletterAiInput::asPromptText( $input ) );
    }

    /**
     * @param string $answer the text of the answer
     * @param int $count the most proposals
     * @return string[] the cleaned proposals (empty when the answer cannot be read)
     */
    static function parse( $answer, $count )
    {
        $data = self::json( $answer );
        if ( !is_array( $data ) || !isset( $data['subjects'] ) || !is_array( $data['subjects'] ) )
            return array();
        $out = array();
        $seen = array();
        foreach ( $data['subjects'] as $subject )
        {
            if ( !is_string( $subject ) )
                continue;
            $subject = self::clean( $subject );
            $key = mb_strtolower( $subject );
            if ( $subject === '' || isset( $seen[$key] ) )
                continue;
            $seen[$key] = true;
            $out[] = $subject;
            if ( count( $out ) >= max( 1, (int)$count ) )
                break;
        }
        return $out;
    }

    /**
     * @return string one line, without surrounding quotes, at most 255 characters
     */
    static function clean( $subject )
    {
        $subject = trim( preg_replace( '/\s+/u', ' ', (string)$subject ) );
        $subject = preg_replace( '/^(?:\d+[.)]\s+|[-*]\s+)/u', '', $subject );
        $quotes = '"\'“”„‟«»‹›‚‘’';
        while ( $subject !== '' && mb_strpos( $quotes, mb_substr( $subject, 0, 1 ) ) !== false && mb_strpos( $quotes, mb_substr( $subject, -1 ) ) !== false && mb_strlen( $subject ) > 1 )
            $subject = trim( mb_substr( $subject, 1, -1 ) );
        if ( mb_strlen( $subject ) > self::MAX_LENGTH )
            $subject = rtrim( mb_substr( $subject, 0, self::MAX_LENGTH ) );
        return $subject;
    }

    /**
     * @param string $answer
     * @return mixed the JSON object in the answer, null when there is none
     */
    static function json( $answer )
    {
        $answer = (string)$answer;
        if ( class_exists( 'expAiText', false ) && method_exists( 'expAiText', 'extractJson' ) )
        {
            $data = expAiText::extractJson( $answer );
            if ( is_array( $data ) )
                return $data;
        }
        $data = json_decode( trim( $answer ), true );
        if ( is_array( $data ) )
            return $data;
        $start = strpos( $answer, '{' );
        $end = strrpos( $answer, '}' );
        if ( $start === false || $end === false || $end <= $start )
            return null;
        $data = json_decode( substr( $answer, $start, $end - $start + 1 ), true );
        return is_array( $data ) ? $data : null;
    }

    /**
     * @param array $session the session variable (edition object id => subjects)
     * @param int $objectId
     * @param string[] $subjects new proposals
     * @return array the new session variable: the last 20 of the edition, newest last
     */
    static function remember( array $session, $objectId, array $subjects )
    {
        $objectId = (int)$objectId;
        $list = isset( $session[$objectId] ) && is_array( $session[$objectId] ) ? $session[$objectId] : array();
        foreach ( $subjects as $subject )
        {
            $subject = (string)$subject;
            $list = array_values( array_diff( $list, array( $subject ) ) );
            $list[] = $subject;
        }
        $session[$objectId] = array_slice( $list, -self::REMEMBERED );
        return $session;
    }

    /**
     * @param string $subject a tested subject
     * @param string[] $remembered the proposals of this edition
     * @return string ai when the subject is one of them byte for byte, else person
     */
    static function originOf( $subject, array $remembered )
    {
        return ( (string)$subject !== '' && in_array( (string)$subject, array_map( 'strval', $remembered ), true ) ) ? 'ai' : 'person';
    }
}

?>
