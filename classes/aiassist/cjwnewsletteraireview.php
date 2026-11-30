<?php
/**
 * File containing the CjwNewsletterAiReview class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage aiassist
 */

/**
 * The AI review of an edition's text: the request and the findings read from the answer (spelling, grammar, tone,
 * spam-prone or unclear wording, each with the passage and a suggestion). Nothing is stored. Kernel-free.
 *
 * @package cjw_newsletter
 * @subpackage aiassist
 */
class CjwNewsletterAiReview
{
    /** the kinds of finding; anything else becomes unclear */
    static $kinds = array( 'spelling', 'grammar', 'tone', 'spam', 'unclear' );

    const MAX_PASSAGE = 200;
    const MAX_SUGGESTION = 500;
    const MAX_FINDINGS = 50;

    /**
     * @param array $input of CjwNewsletterAiInput
     * @param string $toneGuide
     * @return array system, user
     */
    static function prompt( array $input, $toneGuide )
    {
        $system = 'You review the text of an e-mail newsletter edition before it is sent. Report spelling and grammar mistakes,'
                . ' wording that does not fit the tone below, wording that often triggers spam filters, and unclear wording.'
                . ' Quote the passage exactly as it is written and give a suggestion. Do not rewrite the whole text. Report nothing when you find nothing.'
                . "\nTone of the newsletter: " . trim( (string)$toneGuide )
                . "\n" . CjwNewsletterAiInput::placeholderRule() . ' Placeholders are not mistakes.'
                . "\nAnswer with JSON only, in this form: {\"findings\": [{\"kind\": \"spelling|grammar|tone|spam|unclear\", \"passage\": \"...\", \"suggestion\": \"...\"}]}";
        return array( 'system' => $system, 'user' => CjwNewsletterAiInput::asPromptText( $input ) );
    }

    /**
     * @param string $answer
     * @return array|null the findings (kind, passage, suggestion), null when the answer cannot be read
     */
    static function parse( $answer )
    {
        $data = CjwNewsletterAiProposals::json( $answer );
        if ( !is_array( $data ) || !isset( $data['findings'] ) || !is_array( $data['findings'] ) )
            return null;
        $out = array();
        foreach ( $data['findings'] as $finding )
        {
            if ( !is_array( $finding ) )
                continue;
            $passage = isset( $finding['passage'] ) && is_string( $finding['passage'] ) ? trim( $finding['passage'] ) : '';
            $suggestion = isset( $finding['suggestion'] ) && is_string( $finding['suggestion'] ) ? trim( $finding['suggestion'] ) : '';
            if ( $passage === '' && $suggestion === '' )
                continue;
            $kind = isset( $finding['kind'] ) && is_string( $finding['kind'] ) ? strtolower( trim( $finding['kind'] ) ) : '';
            if ( !in_array( $kind, self::$kinds, true ) )
                $kind = 'unclear';
            if ( mb_strlen( $passage ) > self::MAX_PASSAGE )
                $passage = rtrim( mb_substr( $passage, 0, self::MAX_PASSAGE ) ) . '…';
            if ( mb_strlen( $suggestion ) > self::MAX_SUGGESTION )
                $suggestion = rtrim( mb_substr( $suggestion, 0, self::MAX_SUGGESTION ) ) . '…';
            $out[] = array( 'kind' => $kind, 'passage' => $passage, 'suggestion' => $suggestion );
            if ( count( $out ) >= self::MAX_FINDINGS )
                break;
        }
        return $out;
    }

    /**
     * @param array $input of CjwNewsletterAiInput
     * @return string the note shown with the findings ('' when the whole text was reviewed)
     */
    static function note( array $input )
    {
        if ( empty( $input['truncated'] ) )
            return '';
        return CjwNewsletterAi::tr( 'The edition is longer than the review limit: only the first %count characters were reviewed.',
                                    array( '%count' => (int)$input['max'] ) );
    }
}

?>
