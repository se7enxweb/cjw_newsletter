<?php
/**
 * File containing the CjwNewsletterAiAssistHooks class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage aiassist
 */

/**
 * The AI assist on the send form ([ExtensionPointSettings] Handlers[] of cjw_newsletter.ini):
 *
 *  - sendFormValidate(): the findings of the copy check whose check is in [CopyCheckSettings] BlockingChecks[] stop
 *    the send (none by default). The test send does not pass here, so it is never stopped.
 *  - sendFormStored(): a variant of the new A/B test whose subject is byte for byte a proposal the editor received
 *    for this edition gets origin ai; the proposals of the edition are then forgotten.
 *  - the fetch functions of the send form part: copy_check and ai_available.
 *
 * @package cjw_newsletter
 * @subpackage aiassist
 */
class CjwNewsletterAiAssistHooks
{
    /** @var array object id/version => findings of this request */
    protected static $cache = array();

    // ------------------------------------------------------------------ extension points

    static function sendFormValidate( $http, $objectVersion )
    {
        $settings = CjwNewsletterCopyCheck::settings();
        if ( $settings['Enabled'] !== 'enabled' || !$settings['BlockingChecks'] || !is_object( $objectVersion ) )
            return array();
        $findings = self::findingsForVersion( $objectVersion );
        return self::blockingErrors( $findings, $settings['BlockingChecks'], function ( $finding ) {
            return CjwNewsletterAiAssistHooks::describe( $finding );
        } );
    }

    static function sendFormStored( $send, $http, $objectVersion )
    {
        $objectId = (int)$send->attribute( 'edition_contentobject_id' );
        if ( $objectId <= 0 && is_object( $objectVersion ) )
            $objectId = (int)$objectVersion->attribute( 'contentobject_id' );
        $session = self::session();
        $remembered = isset( $session[$objectId] ) ? (array)$session[$objectId] : array();
        if ( $remembered && class_exists( 'CjwNewsletterAbTester' ) )
        {
            $test = CjwNewsletterAbTester::forSend( $send );
            if ( $test )
            {
                $variants = array();
                $rows = array();
                foreach ( CjwNewsletterAbTester::variants( $test ) as $variant )
                {
                    $key = (string)$variant->attribute( 'variant_key' );
                    $variants[$key] = (string)$variant->attribute( 'subject' );
                    $rows[$key] = $variant;
                }
                foreach ( self::markOrigins( $variants, $remembered ) as $key => $origin )
                    if ( $origin === 'ai' )
                    {
                        $rows[$key]->setAttribute( 'origin', 'ai' );
                        $rows[$key]->store();
                    }
            }
        }
        unset( $session[$objectId] );
        self::storeSession( $session );
    }

    // ------------------------------------------------------------------ decisions (kernel-free)

    /**
     * @param array $variants variant key => stored subject
     * @param string[] $remembered the proposals of the edition
     * @return array variant key => person|ai; A (the edition's own subject) is always person
     */
    static function markOrigins( array $variants, array $remembered )
    {
        $out = array();
        foreach ( $variants as $key => $subject )
            $out[$key] = (string)$key === 'A' ? 'person' : CjwNewsletterAiProposals::originOf( (string)$subject, $remembered );
        return $out;
    }

    /**
     * @param array $findings of CjwNewsletterCopyCheck
     * @param string[] $blocking check ids that stop a send
     * @param callable $describe finding => text
     * @return string[] one error per finding of a blocking check
     */
    static function blockingErrors( array $findings, array $blocking, callable $describe )
    {
        $errors = array();
        foreach ( $findings as $finding )
            if ( in_array( $finding['id'], $blocking, true ) )
                $errors[] = CjwNewsletterAi::tr( 'Copy check: %finding', array( '%finding' => $describe( $finding ) ) );
        return $errors;
    }

    /**
     * @param array $finding of CjwNewsletterCopyCheck
     * @return string the finding for the editor
     */
    static function describe( array $finding )
    {
        $args = isset( $finding['args'] ) ? (array)$finding['args'] : array();
        if ( isset( $args['%checked'] ) )
            $args['%checked'] = $args['%checked'] > 0 ? ( class_exists( 'eZLocale', false ) ? eZLocale::instance()->formatShortDateTime( $args['%checked'] ) : date( 'Y-m-d H:i', $args['%checked'] ) )
                                                      : CjwNewsletterAi::tr( 'unknown' );
        switch ( $finding['id'] )
        {
            case 'subject_length':
                return CjwNewsletterAi::tr( 'The subject has %length characters; more than %limit are often cut off on phones.', $args );
            case 'preheader':
                return isset( $args['%length'] )
                    ? CjwNewsletterAi::tr( 'The preheader (class %class) has %length characters; recommended are at most %limit.', $args )
                    : CjwNewsletterAi::tr( 'The skin has no preheader (an element with the class %class).', $args );
            case 'unsubscribe_link':
                return CjwNewsletterAi::tr( 'No unsubscribe link.' );
            case 'required_text':
                return CjwNewsletterAi::tr( 'The required text "%text" is missing (%part).', $args );
            case 'image_alt':
                return CjwNewsletterAi::tr( 'An image has no alternative text.' );
            case 'empty_link':
                return CjwNewsletterAi::tr( 'A link has no target.' );
            case 'broken_link':
                return CjwNewsletterAi::tr( 'The link check found this address not valid (last checked: %checked).', $args );
            case 'unchecked_link':
                return CjwNewsletterAi::tr( 'The link check has not checked this address yet.' );
            case 'subject_caps':
                return CjwNewsletterAi::tr( 'The subject is mostly in capitals, which spam filters often punish.' );
            case 'subject_exclamation':
                return CjwNewsletterAi::tr( 'The subject has %count exclamation marks; more than %limit often trigger spam filters.', $args );
            case 'image_only':
                return CjwNewsletterAi::tr( 'The HTML version has images but only %count characters of text (at least %limit recommended).', $args );
            case 'unchecked_ai':
                return CjwNewsletterAi::tr( 'The field "%field" of "%object" still holds AI text nobody has checked.', $args );
        }
        return (string)$finding['id'];
    }

    // ------------------------------------------------------------------ the page

    /**
     * {fetch( 'newsletter', 'copy_check', hash( 'node_id', $node_id ) )}
     *
     * @return array result: enabled, findings (with text, format_name), blocking (check ids)
     */
    static function fetchCopyCheck( $nodeId )
    {
        $settings = CjwNewsletterCopyCheck::settings();
        $result = array( 'enabled' => $settings['Enabled'] === 'enabled', 'findings' => array(), 'blocking' => $settings['BlockingChecks'],
                         'ai_marks' => self::provenanceAvailable() );
        $node = $result['enabled'] ? eZContentObjectTreeNode::fetch( (int)$nodeId ) : null;
        if ( $node && $node->canRead() )
        {
            $objectVersion = $node->attribute( 'contentobject_version_object' );
            $names = class_exists( 'CjwNewsletterList' ) ? CjwNewsletterList::getAvailableOutputFormatArray() : array();
            foreach ( self::findingsForVersion( $objectVersion ) as $finding )
            {
                $finding['text'] = self::describe( $finding );
                $finding['format_name'] = $finding['format'] !== null && isset( $names[$finding['format']] ) ? $names[$finding['format']] : '';
                $finding['blocking'] = in_array( $finding['id'], $settings['BlockingChecks'], true );
                $result['findings'][] = $finding;
            }
        }
        return array( 'result' => $result );
    }

    /**
     * {fetch( 'newsletter', 'ai_available', hash() )}
     *
     * @return array result: true when the AI parts may be offered to the current user
     */
    static function fetchAiAvailable()
    {
        return array( 'result' => CjwNewsletterAi::client()->available() );
    }

    /**
     * {fetch( 'newsletter', 'ai_languages', hash( 'node_id', $node_id ) )}
     *
     * @return array result: locale => name, the languages an AI review may be asked for (main language first)
     */
    static function fetchAiLanguages( $nodeId )
    {
        $node = eZContentObjectTreeNode::fetch( (int)$nodeId );
        $out = array();
        if ( $node && $node->canRead() )
            foreach ( self::languagesOf( $node->object(), (int)$node->attribute( 'contentobject_version' ) ) as $locale )
            {
                $language = eZContentLanguage::fetchByLocale( $locale );
                $out[$locale] = $language ? (string)$language->attribute( 'name' ) : $locale;
            }
        return array( 'result' => $out );
    }

    /**
     * @return string[] the locales the edition is rendered in: the list's main language, then the list's languages
     *                  the edition exists in
     */
    static function languagesOf( $object, $version )
    {
        $edition = CjwNewsletterAiInput::edition( $object, $version );
        $list = $edition ? $edition->attribute( 'list_attribute_content' ) : null;
        if ( !is_object( $list ) )
            return array();
        $main = CjwNewsletterRendering::mainLanguage( $list );
        $have = array_values( (array)$object->availableLanguages() );
        return array_values( array_unique( array_merge( array( $main ), array_intersect( CjwNewsletterRendering::listLanguages( $list ), $have ) ) ) );
    }

    /**
     * The rule checks of an object version: its outputs in the list's main language, the link state of the link
     * check, and the AI marks when expai records them.
     *
     * @param eZContentObjectVersion $objectVersion
     * @return array findings
     */
    static function findingsForVersion( $objectVersion )
    {
        if ( !is_object( $objectVersion ) )
            return array();
        $object = $objectVersion->attribute( 'contentobject' );
        $version = (int)$objectVersion->attribute( 'version' );
        if ( !$object )
            return array();
        $key = (int)$object->attribute( 'id' ) . '/' . $version;
        if ( isset( self::$cache[$key] ) )
            return self::$cache[$key];
        $outputs = CjwNewsletterAiInput::outputs( $object, $version, '' );
        $aiMarks = self::provenanceAvailable() ? function () use ( $object, $version ) {
            return CjwNewsletterAiAssistHooks::aiMarks( $object, $version );
        } : null;
        return self::$cache[$key] = CjwNewsletterCopyCheck::check( $outputs, CjwNewsletterCopyCheck::settings(), array( __CLASS__, 'urlState' ), $aiMarks );
    }

    static function resetCache()
    {
        self::$cache = array();
    }

    /**
     * @param string $url
     * @return array state (valid|broken|unknown), last_checked: what the site's link check last found
     */
    static function urlState( $url )
    {
        $row = class_exists( 'eZURL' ) ? eZURL::fetchExactByUrl( $url ) : null;
        if ( !is_object( $row ) || (int)$row->attribute( 'last_checked' ) <= 0 )
            return array( 'state' => 'unknown', 'last_checked' => 0 );
        return array( 'state' => (int)$row->attribute( 'is_valid' ) ? 'valid' : 'broken', 'last_checked' => (int)$row->attribute( 'last_checked' ) );
    }

    /**
     * @return bool expai records which fields hold unchecked AI text (its field provenance)
     */
    static function provenanceAvailable()
    {
        return CjwNewsletterAi::expaiActive() && class_exists( 'expAiFieldProvenance' ) && method_exists( 'expAiFieldProvenance', 'states' );
    }

    /**
     * @return array of array( object, field ): the fields of the edition and its articles still marked as AI text
     */
    static function aiMarks( $object, $version )
    {
        $marks = array();
        $targets = array( array( $object, (int)$version ) );
        $node = $object->mainNode();
        if ( $node )
            foreach ( (array)$node->subTree( array( 'Depth' => 1, 'ClassFilterType' => 'include', 'ClassFilterArray' => array( 'cjw_newsletter_article' ) ) ) as $child )
                $targets[] = array( $child->object(), (int)$child->attribute( 'contentobject_version' ) );
        foreach ( $targets as $target )
        {
            list( $targetObject, $targetVersion ) = $target;
            if ( !$targetObject )
                continue;
            $language = (string)$targetObject->attribute( 'initial_language_code' );
            foreach ( (array)expAiFieldProvenance::states( $targetObject, $targetVersion, $language ) as $classAttributeId => $state )
            {
                if ( $state !== 'ai' )
                    continue;
                $classAttribute = eZContentClassAttribute::fetch( (int)$classAttributeId );
                $marks[] = array( 'object' => (string)$targetObject->attribute( 'name' ),
                                  'field' => $classAttribute ? (string)$classAttribute->attribute( 'name' ) : (string)$classAttributeId );
            }
        }
        return $marks;
    }

    // ------------------------------------------------------------------ the session

    /** @var array|null replaces the session (tests, scripts without a session) */
    public static $sessionOverride = null;

    /** @return bool there is a session to read and write */
    protected static function hasSession()
    {
        return class_exists( 'eZSession' ) && eZSession::hasStarted();
    }

    /** @return array edition object id => proposals */
    static function session()
    {
        if ( self::$sessionOverride !== null )
            return self::$sessionOverride;
        if ( !self::hasSession() )
            return array();
        $http = eZHTTPTool::instance();
        $value = $http->hasSessionVariable( CjwNewsletterAi::SESSION_KEY ) ? $http->sessionVariable( CjwNewsletterAi::SESSION_KEY ) : array();
        return is_array( $value ) ? $value : array();
    }

    static function storeSession( array $session )
    {
        if ( self::$sessionOverride !== null )
        {
            self::$sessionOverride = $session;
            return;
        }
        if ( !self::hasSession() )
            return;
        $http = eZHTTPTool::instance();
        if ( $session )
            $http->setSessionVariable( CjwNewsletterAi::SESSION_KEY, $session );
        elseif ( $http->hasSessionVariable( CjwNewsletterAi::SESSION_KEY ) )
            $http->removeSessionVariable( CjwNewsletterAi::SESSION_KEY );
    }
}

?>
