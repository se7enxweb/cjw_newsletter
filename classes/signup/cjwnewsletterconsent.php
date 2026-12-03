<?php
/**
 * The consent text a newsletter sign-up shows and the version it records (cjw_newsletter.ini [ConsentSettings]).
 *
 * The siteaccess has one text and version (Version, Text); a list can have its own (ListVersion[<list object id>],
 * ListText[<list object id>], both needed). An empty Text with a Version takes the package's default text, translated
 * into the language of the siteaccess. An empty Version switches the consent off: the form asks for no consent and
 * the API offers no list.
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage signup
 */
class CjwNewsletterConsent
{
    /** The translation context of the default text. */
    const CONTEXT = 'cjw_newsletter/consent';

    /** The default text: short and plain, for sites that configure none of their own (Version=1 in the shipped settings). */
    const DEFAULT_TEXT = 'Yes, I would like to receive the newsletter by e-mail. My e-mail address and the details I enter are used only to send the newsletter. I can withdraw my consent at any time with the unsubscribe link in every newsletter.';

    /**
     * The consent that applies to a list in the current siteaccess.
     *
     * @param int $listObjectId the content object id of the list
     * @param eZINI|object|null $ini cjw_newsletter.ini (anything with hasVariable() and variable())
     * @param callable|null $translate function( string $source ): string, for the default text
     * @return array|null array( 'version' => string, 'text' => string ), null when none applies
     */
    public static function forList( $listObjectId, $ini = null, $translate = null )
    {
        $ini = $ini === null ? eZINI::instance( 'cjw_newsletter.ini' ) : $ini;
        $listObjectId = (int)$listObjectId;
        $listVersions = self::arrayValue( $ini, 'ListVersion' );
        $listTexts = self::arrayValue( $ini, 'ListText' );
        if ( isset( $listVersions[$listObjectId], $listTexts[$listObjectId] )
             && trim( (string)$listVersions[$listObjectId] ) !== '' && trim( (string)$listTexts[$listObjectId] ) !== '' )
            return array( 'version' => trim( (string)$listVersions[$listObjectId] ), 'text' => trim( (string)$listTexts[$listObjectId] ) );
        $version = trim( self::stringValue( $ini, 'Version' ) );
        if ( $version === '' )
            return null;
        $text = trim( self::stringValue( $ini, 'Text' ) );
        if ( $text === '' )
            $text = self::defaultText( $translate );
        return array( 'version' => $version, 'text' => $text );
    }

    /**
     * The different consents that apply to some lists, each with the lists it applies to, in the order of the lists.
     *
     * @param int[] $listObjectIds
     * @param eZINI|object|null $ini
     * @param callable|null $translate
     * @return array[] array( 'version', 'text', 'list_ids' )
     */
    public static function distinct( array $listObjectIds, $ini = null, $translate = null )
    {
        $out = array();
        foreach ( $listObjectIds as $listObjectId )
        {
            $consent = self::forList( $listObjectId, $ini, $translate );
            if ( $consent === null )
                continue;
            $key = $consent['version'] . "\n" . $consent['text'];
            if ( !isset( $out[$key] ) )
                $out[$key] = $consent + array( 'list_ids' => array() );
            $out[$key]['list_ids'][] = (int)$listObjectId;
        }
        return array_values( $out );
    }

    /**
     * Every consent configured in the siteaccess, as a sign-up form shows them: the siteaccess's own (list_ids
     * empty) and each list's own (list_ids: that list), the same version and text only once.
     *
     * @param eZINI|object|null $ini
     * @param callable|null $translate
     * @return array[] array( 'version', 'text', 'list_ids' )
     */
    public static function configured( $ini = null, $translate = null )
    {
        $ini = $ini === null ? eZINI::instance( 'cjw_newsletter.ini' ) : $ini;
        $out = array();
        $siteaccess = self::forList( 0, $ini, $translate );
        if ( $siteaccess !== null )
            $out[$siteaccess['version'] . "\n" . $siteaccess['text']] = $siteaccess + array( 'list_ids' => array() );
        foreach ( array_keys( self::arrayValue( $ini, 'ListVersion' ) ) as $listObjectId )
        {
            if ( (int)$listObjectId <= 0 )
                continue;
            $consent = self::forList( (int)$listObjectId, $ini, $translate );
            if ( $consent === null )
                continue;
            $key = $consent['version'] . "\n" . $consent['text'];
            if ( !isset( $out[$key] ) )
                $out[$key] = $consent + array( 'list_ids' => array() );
            if ( $siteaccess === null || $key !== $siteaccess['version'] . "\n" . $siteaccess['text'] )
                $out[$key]['list_ids'][] = (int)$listObjectId;
        }
        return array_values( $out );
    }

    /**
     * What the consent log records as the wording of a sign-up: the text shown, its version and the channel.
     *
     * @param array $consent array( 'version', 'text' )
     * @param string $channel form or graphql
     * @return string
     */
    public static function wording( array $consent, $channel )
    {
        return $consent['text'] . ' [consent version ' . $consent['version'] . ', ' . $channel . ']';
    }

    /**
     * @param callable|null $translate
     * @return string the default text in the language of the siteaccess
     */
    public static function defaultText( $translate = null )
    {
        if ( $translate !== null )
            return (string)call_user_func( $translate, self::DEFAULT_TEXT );
        return class_exists( 'ezpI18n' ) ? (string)ezpI18n::tr( self::CONTEXT, self::DEFAULT_TEXT ) : self::DEFAULT_TEXT;
    }

    protected static function stringValue( $ini, $name )
    {
        return $ini->hasVariable( 'ConsentSettings', $name ) && is_scalar( $ini->variable( 'ConsentSettings', $name ) )
            ? (string)$ini->variable( 'ConsentSettings', $name ) : '';
    }

    protected static function arrayValue( $ini, $name )
    {
        if ( !$ini->hasVariable( 'ConsentSettings', $name ) )
            return array();
        $value = $ini->variable( 'ConsentSettings', $name );
        return is_array( $value ) ? $value : array();
    }
}

?>
