<?php
/**
 * File containing the CjwNewsletterAi class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage aiassist
 */

/**
 * Entry point of the AI assist: the settings ([AiAssistSettings] of cjw_newsletter.ini) and the client.
 *
 * A site without expai never loads a class of expai: the active extension list is checked before class_exists().
 *
 * @package cjw_newsletter
 * @subpackage aiassist
 */
class CjwNewsletterAi
{
    /** the i18n context of every string of the AI assist */
    const I18N = 'cjw_newsletter/aiassist';

    /** the session variable: edition object id => the subjects proposed for it (newest last) */
    const SESSION_KEY = 'CJWNL_AI_PROPOSALS';

    /** the tone guide when the site defines none */
    const DEFAULT_TONE = 'Friendly, clear and direct. Keep every fact, link and placeholder as it is.';

    /**
     * @return array the defaults of [AiAssistSettings]
     */
    static function defaults()
    {
        return array( 'Enabled' => 'enabled', 'ExpaiModel' => '', 'ProposalCount' => 5, 'MaxInputCharacters' => 20000 );
    }

    /**
     * @param array|null $override values that win over the settings (tests)
     * @return array [AiAssistSettings] with the defaults filled in
     */
    static function settings( ?array $override = null )
    {
        $settings = self::defaults();
        if ( $override === null && class_exists( 'eZINI', false ) )
        {
            $ini = eZINI::instance( 'cjw_newsletter.ini' );
            foreach ( array_keys( $settings ) as $name )
                if ( $ini->hasVariable( 'AiAssistSettings', $name ) )
                    $settings[$name] = $ini->variable( 'AiAssistSettings', $name );
        }
        elseif ( $override !== null )
            $settings = array_merge( $settings, $override );
        $settings['ProposalCount'] = max( 1, min( 20, (int)$settings['ProposalCount'] ) );
        $settings['MaxInputCharacters'] = max( 500, (int)$settings['MaxInputCharacters'] );
        $settings['ExpaiModel'] = trim( (string)$settings['ExpaiModel'] );
        return $settings;
    }

    /**
     * @param array|null $activeExtensions eZExtension::activeExtensions() when null
     * @return bool expai is active and its classes are there
     */
    static function expaiActive( ?array $activeExtensions = null )
    {
        if ( $activeExtensions === null )
            $activeExtensions = class_exists( 'eZExtension' ) ? (array)eZExtension::activeExtensions() : array();
        return in_array( 'expai', $activeExtensions, true ) && class_exists( 'expAiConfig' ) && class_exists( 'expAiUsageRecorder' );
    }

    /**
     * @param array|null $activeExtensions
     * @param array|null $settings [AiAssistSettings] (default: the settings)
     * @return CjwNewsletterAiClient
     */
    static function client( ?array $activeExtensions = null, ?array $settings = null )
    {
        $settings = self::settings( $settings );
        if ( $settings['Enabled'] !== 'enabled' || !self::expaiActive( $activeExtensions ) )
            return new CjwNewsletterAiNullClient();
        return new CjwNewsletterAiExpaiClient( $settings );
    }

    /**
     * Translates a string of the AI assist; without the kernel the placeholders are filled in only.
     *
     * @param string $text
     * @param array $arguments %name => value
     * @return string
     */
    static function tr( $text, array $arguments = array() )
    {
        if ( class_exists( 'eZINI', false ) && class_exists( 'ezpI18n' ) )
            return ezpI18n::tr( self::I18N, $text, null, $arguments );
        return strtr( $text, $arguments );
    }
}

?>
