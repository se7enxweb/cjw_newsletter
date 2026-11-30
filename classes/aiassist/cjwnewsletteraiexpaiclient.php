<?php
/**
 * File containing the CjwNewsletterAiExpaiClient class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage aiassist
 */

/**
 * The AI assist through the extension expai, under all of expai's rules, checked in this order:
 *
 *  - expai is active and installed; [AiAssistSettings] Enabled
 *  - expai's master switch ([AISettings] Enabled, DisabledSiteAccesses[] of expai.ini)
 *  - expai's policy expai/write for the current user
 *  - the model: [AiAssistSettings] ExpaiModel, empty = the model expai uses for the user; expai must let the user use it
 *    (expai/model_use)
 *  - per request: expai's web budget for the model, expai's data policy for the edition object (refused before
 *    anything is sent), then the request goes through expai's usage recorder (veto hook, limits, usage log) with the
 *    action newsletter:<command> and the edition's main node.
 *
 * The tone guide is the Instruction of expai.ini [FieldAction_preset_newsletter_tone], the same text the "Newsletter
 * tone" field action uses (settings/expai.ini.append.php of this extension, overridden by the site).
 *
 * Every call into expai is a protected method of its own, so a test replaces them; no type of expai is named in a
 * signature, so the class loads on a site without expai.
 *
 * @package cjw_newsletter
 * @subpackage aiassist
 */
class CjwNewsletterAiExpaiClient implements CjwNewsletterAiClient
{
    /** the prefix of the usage log action: newsletter:subjects, newsletter:review */
    const ACTION_PREFIX = 'newsletter:';

    /** the tone guide's place in expai.ini */
    const TONE_GROUP = 'FieldAction_preset_newsletter_tone';

    /** @var array [AiAssistSettings] */
    protected $settings;

    /** @var object|null expAiConfig */
    protected $config;

    /** @var string|null the reason, once checked */
    protected $reason = null;

    /** @var string|null the model alias, once resolved */
    protected $alias = null;

    /**
     * @param array $settings [AiAssistSettings] values
     * @param object|null $config expAiConfig (default: expAiConfig::instance())
     */
    public function __construct( array $settings, $config = null )
    {
        $this->settings = $settings;
        $this->config = $config;
    }

    public function available()
    {
        return $this->unavailableReason() === '';
    }

    public function unavailableReason()
    {
        if ( $this->reason === null )
            $this->reason = $this->reason();
        return $this->reason;
    }

    public function complete( $system, $user, array $context )
    {
        $reason = $this->unavailableReason();
        if ( $reason !== '' )
            throw new CjwNewsletterAiException( $reason );
        try
        {
            $alias = $this->alias();
            $this->assertBudget( $alias );
            $provider = $this->providerFor( $alias );
            $objectId = isset( $context['object_id'] ) ? (int)$context['object_id'] : 0;
            $object = $objectId > 0 ? $this->contentObject( $objectId ) : null;
            if ( !$object )
                throw new CjwNewsletterAiException( CjwNewsletterAi::tr( 'The edition could not be found.' ) );
            // the data policy decides before anything is sent
            try
            {
                $this->checkDataPolicy( $provider->providerId(), $object );
            }
            catch ( Exception $e )
            {
                throw new CjwNewsletterAiException( CjwNewsletterAi::tr( 'The AI service may not be used for this edition: %reason',
                    array( '%reason' => self::fromExpai( $e )->getMessage() ) ) );
            }
            $recorder = $this->recorder( $provider, array( 'node_id' => $this->mainNodeId( $object ),
                                                           'action' => self::action( isset( $context['command'] ) ? $context['command'] : '' ) ) );
            $answer = $recorder->send( self::request( $system, $user, isset( $context['max_tokens'] ) ? (int)$context['max_tokens'] : 2000 ) );
        }
        catch ( CjwNewsletterAiException $e )
        {
            throw $e;
        }
        catch ( Exception $e )
        {
            throw self::fromExpai( $e );
        }
        return self::answerText( $answer );
    }

    public function toneGuide()
    {
        $ini = $this->expaiIni();
        $tone = ( $ini && $ini->hasVariable( self::TONE_GROUP, 'Instruction' ) ) ? trim( (string)$ini->variable( self::TONE_GROUP, 'Instruction' ) ) : '';
        return $tone !== '' ? $tone : CjwNewsletterAi::DEFAULT_TONE;
    }

    /**
     * @param string $command
     * @return string newsletter:<command>
     */
    static function action( $command )
    {
        $command = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string)$command ) );
        return self::ACTION_PREFIX . ( $command !== '' ? substr( $command, 0, 40 ) : 'unknown' );
    }

    /**
     * @return array expai's request (system, one user message, max_tokens)
     */
    static function request( $system, $user, $maxTokens )
    {
        return array( 'system' => (string)$system,
                      'messages' => array( array( 'role' => 'user', 'content' => (string)$user ) ),
                      'max_tokens' => max( 16, (int)$maxTokens ) );
    }

    /**
     * @param mixed $answer expai's answer (content blocks)
     * @return string the text blocks joined, without the reasoning of a reasoning model
     * @throws CjwNewsletterAiException
     */
    static function answerText( $answer )
    {
        if ( !is_array( $answer ) || !isset( $answer['content'] ) || !is_array( $answer['content'] ) )
            throw new CjwNewsletterAiException( CjwNewsletterAi::tr( 'The answer of the AI service could not be read.' ) );
        $text = '';
        foreach ( $answer['content'] as $block )
            if ( is_array( $block ) && isset( $block['type'], $block['text'] ) && $block['type'] === 'text' && is_string( $block['text'] ) )
                $text .= $block['text'];
        if ( class_exists( 'expAiText', false ) && method_exists( 'expAiText', 'stripReasoning' ) )
            $text = expAiText::stripReasoning( $text );
        if ( trim( $text ) === '' )
            throw new CjwNewsletterAiException( CjwNewsletterAi::tr( 'The AI service gave no answer.' ) );
        return $text;
    }

    /**
     * An error of expai as a message for the editor: expai's own message (meant for editors), translated in expai's
     * context with its placeholders filled in.
     *
     * @return CjwNewsletterAiException
     */
    static function fromExpai( Exception $e )
    {
        $arguments = method_exists( $e, 'arguments' ) ? array_map( 'strval', (array)$e->arguments() ) : array();
        $message = ( class_exists( 'eZINI', false ) && method_exists( $e, 'translatedMessage' ) ) ? (string)$e->translatedMessage() : strtr( $e->getMessage(), $arguments );
        if ( trim( $message ) === '' )
            $message = CjwNewsletterAi::tr( 'The request to the AI service failed.' );
        return new CjwNewsletterAiException( $message, (int)$e->getCode() );
    }

    /**
     * @return string '' when the AI parts may be offered, else the reason for the editor
     */
    protected function reason()
    {
        if ( !$this->expaiPresent() || ( isset( $this->settings['Enabled'] ) && $this->settings['Enabled'] !== 'enabled' ) )
            return CjwNewsletterAi::tr( CjwNewsletterAiNullClient::REASON );
        try
        {
            $off = $this->switchedOff();
            if ( $off !== '' )
                return $this->translateExpai( $off );
            if ( !$this->hasExpaiPolicy() )
                return CjwNewsletterAi::tr( 'You may not use the AI service.' );
            $alias = $this->alias();
            if ( !$this->mayUseModel( $alias ) )
                return CjwNewsletterAi::tr( 'You may not use the model of the AI service.' );
        }
        catch ( Exception $e )
        {
            return CjwNewsletterAi::tr( 'The AI service is not configured correctly.' );
        }
        return '';
    }

    /** @return bool expai is active and installed */
    protected function expaiPresent()
    {
        return CjwNewsletterAi::expaiActive();
    }

    /** @return object expAiConfig */
    protected function config()
    {
        if ( !$this->config )
            $this->config = expAiConfig::instance();
        return $this->config;
    }

    /** @return string '' when expai is switched on, else expai's text */
    protected function switchedOff()
    {
        return (string)expAiGate::switchedOff( $this->config() );
    }

    /** @return string a text of expai in expai's context */
    protected function translateExpai( $text )
    {
        return class_exists( 'eZINI', false ) && class_exists( 'ezpI18n' ) ? ezpI18n::tr( 'expai', $text ) : $text;
    }

    /** @return bool the current user has expai/write (a registered user, any access word but no) */
    protected function hasExpaiPolicy()
    {
        $user = eZUser::currentUser();
        if ( !$user instanceof eZUser || !$user->isRegistered() )
            return false;
        $access = $user->hasAccessTo( 'expai', 'write' );
        return isset( $access['accessWord'] ) && $access['accessWord'] !== 'no';
    }

    /**
     * @return string the model alias: ExpaiModel, else the model expai uses for the current user
     * @throws Exception when there is none
     */
    protected function alias()
    {
        if ( $this->alias !== null )
            return $this->alias;
        $config = $this->config();
        $wanted = isset( $this->settings['ExpaiModel'] ) ? trim( (string)$this->settings['ExpaiModel'] ) : '';
        $alias = $wanted === '' ? (string)$config->effectiveModel() : (string)$config->registry()->resolveAlias( $wanted );
        if ( $alias === '' )
            throw new CjwNewsletterAiException( CjwNewsletterAi::tr( 'The AI service is not configured correctly.' ) );
        return $this->alias = $alias;
    }

    /** @return bool expai lets the current user use the model */
    protected function mayUseModel( $alias )
    {
        return (bool)$this->config()->mayUseModel( $alias );
    }

    /** refuses a model that is too slow for a web request (expai's web budget) */
    protected function assertBudget( $alias )
    {
        if ( class_exists( 'expAiWebBudget' ) )
            expAiWebBudget::assertFits( $alias, 'field', $this->config() );
    }

    /** @return object expAiProvider of the model */
    protected function providerFor( $alias )
    {
        return $this->config()->registry()->providerFor( $alias );
    }

    /** @return eZContentObject|null */
    protected function contentObject( $objectId )
    {
        $object = eZContentObject::fetch( (int)$objectId );
        return $object instanceof eZContentObject ? $object : null;
    }

    /** @return int the main node of the object (0 without one) */
    protected function mainNodeId( $object )
    {
        $node = $object->mainNode();
        return $node ? (int)$node->attribute( 'node_id' ) : 0;
    }

    /**
     * expai's data policy: may the edition's content go to this provider?
     *
     * @throws Exception expai's refusal
     */
    protected function checkDataPolicy( $providerId, $object )
    {
        expAiDataPolicy::forProvider( $this->config(), $providerId )->assertObject( $object );
    }

    /** @return object the provider wrapped in expai's usage recorder */
    protected function recorder( $provider, array $context )
    {
        return new expAiUsageRecorder( $provider, $context );
    }

    /** @return eZINI|null expai.ini */
    protected function expaiIni()
    {
        return class_exists( 'eZINI', false ) ? eZINI::instance( 'expai.ini' ) : null;
    }
}

?>
