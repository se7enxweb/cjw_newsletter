<?php
/**
 * Test doubles of the AI assist tests: a provider that records what it gets, an expai client whose calls into expai
 * are replaced, and a fake client of the seam. Nothing here talks to an AI service or loads a class of expai.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

/** A provider that records every request and answers with a fixed text. */
class cjwNewsletterAiTestProvider
{
    public $requests = array();
    public $answer;

    function __construct( $answer = '{"subjects":["Spring news"]}' )
    {
        $this->answer = $answer;
    }

    function providerId()
    {
        return 'test';
    }

    function modelName()
    {
        return 'test-model';
    }

    function send( array $request )
    {
        $this->requests[] = $request;
        return array( 'content' => array( array( 'type' => 'text', 'text' => $this->answer ) ), 'stop_reason' => 'end_turn' );
    }
}

/** The expai client with every call into expai replaced by the values of $overrides. */
class cjwNewsletterAiTestExpaiClient extends CjwNewsletterAiExpaiClient
{
    public $calls = array();
    public $provider;
    public $recorderContext = null;
    private $o;

    function __construct( array $settings, array $overrides = array() )
    {
        parent::__construct( $settings );
        $this->o = $overrides + array( 'present' => true, 'switchedOff' => '', 'policy' => true, 'alias' => 'test.model', 'mayUseModel' => true,
                                       'budget' => '', 'object' => true, 'dataPolicy' => '', 'tone' => null );
        $this->provider = new cjwNewsletterAiTestProvider();
    }

    protected function expaiPresent()
    {
        return $this->o['present'];
    }

    protected function switchedOff()
    {
        return $this->o['switchedOff'];
    }

    protected function translateExpai( $text )
    {
        return $text;
    }

    protected function hasExpaiPolicy()
    {
        $this->calls[] = 'policy';
        return $this->o['policy'];
    }

    protected function alias()
    {
        return $this->o['alias'];
    }

    protected function mayUseModel( $alias )
    {
        $this->calls[] = 'model';
        return $this->o['mayUseModel'];
    }

    protected function assertBudget( $alias )
    {
        if ( $this->o['budget'] !== '' )
            throw new RuntimeException( $this->o['budget'] );
    }

    protected function providerFor( $alias )
    {
        return $this->provider;
    }

    protected function contentObject( $objectId )
    {
        return $this->o['object'] ? new stdClass() : null;
    }

    protected function mainNodeId( $object )
    {
        return 77;
    }

    protected function checkDataPolicy( $providerId, $object )
    {
        if ( $this->o['dataPolicy'] !== '' )
            throw new RuntimeException( $this->o['dataPolicy'] );
    }

    protected function recorder( $provider, array $context )
    {
        $this->recorderContext = $context;
        return $provider;
    }

    protected function expaiIni()
    {
        if ( $this->o['tone'] === null )
            return null;
        $tone = $this->o['tone'];
        return new class( $tone )
        {
            private $tone;
            function __construct( $tone ) { $this->tone = $tone; }
            function hasVariable( $group, $name ) { return $group === 'FieldAction_preset_newsletter_tone' && $name === 'Instruction'; }
            function variable( $group, $name ) { return $this->tone; }
        };
    }
}

/** A client of the seam that records the requests and answers with fixed texts in order. */
class cjwNewsletterAiFakeClient implements CjwNewsletterAiClient
{
    public $requests = array();
    public $answers;
    public $isAvailable = true;

    function __construct( array $answers = array() )
    {
        $this->answers = $answers;
    }

    function available()
    {
        return $this->isAvailable;
    }

    function unavailableReason()
    {
        return $this->isAvailable ? '' : 'The AI service is not available.';
    }

    function complete( $system, $user, array $context )
    {
        $this->requests[] = array( 'system' => $system, 'user' => $user, 'context' => $context );
        return $this->answers ? array_shift( $this->answers ) : '';
    }

    function toneGuide()
    {
        return 'friendly and clear';
    }
}
