<?php
/**
 * File containing the CjwNewsletterAiAssistEndpoint class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage aiassist
 */

/**
 * The two AI requests of the send page (view newsletter/ai_assist), apart from the output so they can be tested:
 *
 *   POST Command=subjects|review, NodeID (the edition node), Language (optional, a locale of the edition)
 *   => array( status (HTTP), body: ok, items, note, error )
 *
 * subjects: proposals for the A/B test, remembered in the session for the edition (origin of a variant).
 * review:   findings of spelling, grammar, tone, spam-prone and unclear wording; nothing is stored.
 *
 * The request carries the edition's own content only (CjwNewsletterAiInput), never subscriber data.
 *
 * @package cjw_newsletter
 * @subpackage aiassist
 */
class CjwNewsletterAiAssistEndpoint
{
    /** @var CjwNewsletterAiClient|null replaces the client of CjwNewsletterAi::client() (tests) */
    public static $client = null;

    /** @var callable|null function( $object, $version, $language ) => input; replaces CjwNewsletterAiInput::forEdition() (tests) */
    public static $inputBuilder = null;

    /**
     * @param string $method the HTTP method
     * @param array $post the posted values
     * @return array status, body
     */
    static function handle( $method, array $post )
    {
        if ( strtoupper( (string)$method ) !== 'POST' )
            return self::error( 405, CjwNewsletterAi::tr( 'Only POST requests are accepted.' ) );
        $command = isset( $post['Command'] ) ? (string)$post['Command'] : '';
        if ( !in_array( $command, array( 'subjects', 'review' ), true ) )
            return self::error( 400, CjwNewsletterAi::tr( 'Unknown command.' ) );

        $user = eZUser::currentUser();
        $access = $user->hasAccessTo( 'newsletter', 'send' );
        if ( !isset( $access['accessWord'] ) || $access['accessWord'] === 'no' )
            return self::error( 403, CjwNewsletterAi::tr( 'You may not send newsletters.' ) );

        $node = eZContentObjectTreeNode::fetch( isset( $post['NodeID'] ) ? (int)$post['NodeID'] : 0 );
        if ( !$node || !$node->canRead() )
            return self::error( 404, CjwNewsletterAi::tr( 'The edition could not be found.' ) );
        if ( $node->attribute( 'class_identifier' ) !== 'cjw_newsletter_edition' )
            return self::error( 400, CjwNewsletterAi::tr( 'This is not a newsletter edition.' ) );
        $object = $node->object();
        $version = (int)$node->attribute( 'contentobject_version' );

        $client = self::$client ? self::$client : CjwNewsletterAi::client();
        if ( !$client->available() )
            return self::error( 200, $client->unavailableReason() );

        $languages = CjwNewsletterAiAssistHooks::languagesOf( $object, $version );
        $language = isset( $post['Language'] ) ? (string)$post['Language'] : '';
        if ( $language === '' || !in_array( $language, $languages, true ) )
            $language = $languages ? $languages[0] : '';

        $input = self::$inputBuilder ? call_user_func( self::$inputBuilder, $object, $version, $language ) : CjwNewsletterAiInput::forEdition( $object, $version, $language );
        if ( !empty( $input['error'] ) || ( $input['text'] === '' && $input['subject'] === '' ) )
            return self::error( 200, CjwNewsletterAi::tr( 'The edition could not be rendered.' ) );

        $context = array( 'command' => $command, 'object_id' => (int)$object->attribute( 'id' ), 'version' => $version, 'language' => $language );
        try
        {
            if ( $command === 'subjects' )
            {
                $settings = CjwNewsletterAi::settings();
                $copy = CjwNewsletterCopyCheck::settings();
                $prompt = CjwNewsletterAiProposals::prompt( $input, $client->toneGuide(), $settings['ProposalCount'], $copy['SubjectRecommendedLength'] );
                $items = CjwNewsletterAiProposals::parse( $client->complete( $prompt['system'], $prompt['user'], $context ), $settings['ProposalCount'] );
                if ( !$items )
                    return self::error( 200, CjwNewsletterAi::tr( 'The AI service gave no usable proposals. Try again.' ) );
                CjwNewsletterAiAssistHooks::storeSession( CjwNewsletterAiProposals::remember( CjwNewsletterAiAssistHooks::session(), (int)$object->attribute( 'id' ), $items ) );
                return self::answer( $items, '' );
            }
            $prompt = CjwNewsletterAiReview::prompt( $input, $client->toneGuide() );
            $items = CjwNewsletterAiReview::parse( $client->complete( $prompt['system'], $prompt['user'], $context ) );
            if ( $items === null )
                return self::error( 200, CjwNewsletterAi::tr( 'The answer of the AI service could not be read.' ) );
            $note = CjwNewsletterAiReview::note( $input );
            if ( !$items )
                $note = trim( CjwNewsletterAi::tr( 'The AI review found nothing.' ) . ' ' . $note );
            return self::answer( $items, $note );
        }
        catch ( CjwNewsletterAiException $e )
        {
            return self::error( 200, $e->getMessage() );
        }
    }

    protected static function answer( array $items, $note )
    {
        return array( 'status' => 200, 'body' => array( 'ok' => true, 'items' => $items, 'note' => (string)$note, 'error' => '' ) );
    }

    protected static function error( $status, $message )
    {
        return array( 'status' => (int)$status, 'body' => array( 'ok' => false, 'items' => array(), 'note' => '', 'error' => (string)$message ) );
    }
}

?>
