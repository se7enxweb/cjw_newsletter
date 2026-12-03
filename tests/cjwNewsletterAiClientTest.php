<?php
/**
 * The client seam of the AI assist: without expai (or switched off in [AiAssistSettings]) the client is the null
 * client; the expai client checks expai's switch, policy, model and data policy in that order, never calls the
 * provider when one refuses, records the request under the action newsletter:<command>, and reads the tone guide
 * from expai.ini. No expai class is loaded: every call into expai is replaced by the test subclass, the provider is a
 * fake that records what it gets. Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterAiClientTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiclient.php';
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiexception.php';
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletterai.php';
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletterainullclient.php';
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiexpaiclient.php';
require_once __DIR__ . '/fixtures/aiassist/cjwnewsletteraitestdoubles.php';

class cjwNewsletterAiClientTest extends TestCase
{
    private function client( array $overrides = array() )
    {
        return new cjwNewsletterAiTestExpaiClient( array( 'Enabled' => 'enabled', 'ExpaiModel' => '' ), $overrides );
    }

    public function testWithoutExpaiTheClientIsTheNullClient()
    {
        $client = CjwNewsletterAi::client( array( 'cjw_newsletter' ), array() );
        $this->assertInstanceOf( 'CjwNewsletterAiNullClient', $client );
        $this->assertFalse( $client->available() );
        $this->assertSame( 'The AI service is not available.', $client->unavailableReason() );
        $this->assertSame( '', $client->toneGuide() );
        try
        {
            $client->complete( 's', 'u', array() );
            $this->fail( 'the null client refuses every request' );
        }
        catch ( CjwNewsletterAiException $e )
        {
            $this->assertSame( 'The AI service is not available.', $e->getMessage() );
        }
    }

    public function testDisabledSettingGivesTheNullClient()
    {
        $this->assertInstanceOf( 'CjwNewsletterAiNullClient', CjwNewsletterAi::client( array( 'expai' ), array( 'Enabled' => 'disabled' ) ) );
    }

    public function testExpaiActiveWithoutItsClassesGivesTheNullClient()
    {
        if ( class_exists( 'expAiConfig', false ) )
            $this->markTestSkipped( 'expai is loaded in this process' );
        // the extension list alone is not enough: expai's classes must be there (autoload of an inactive copy aside)
        $this->assertFalse( CjwNewsletterAi::expaiActive( array( 'cjw_newsletter' ) ) );
    }

    public function testSettingsDefaults()
    {
        $settings = CjwNewsletterAi::settings( array() );
        $this->assertSame( 'enabled', $settings['Enabled'] );
        $this->assertSame( '', $settings['ExpaiModel'] );
        $this->assertSame( 5, $settings['ProposalCount'] );
        $this->assertSame( 20000, $settings['MaxInputCharacters'] );
    }

    public function testAvailableWhenEverythingAllows()
    {
        $client = $this->client();
        $this->assertTrue( $client->available() );
        $this->assertSame( '', $client->unavailableReason() );
    }

    public function testSwitchedOffIsUnavailableWithExpaisMessage()
    {
        $client = $this->client( array( 'switchedOff' => 'Exponential Intelligence is switched off.' ) );
        $this->assertFalse( $client->available() );
        $this->assertSame( 'Exponential Intelligence is switched off.', $client->unavailableReason() );
        $this->assertSame( array(), $client->calls, 'nothing is looked up after the switch' );
    }

    public function testWithoutExpaiWriteIsRefused()
    {
        $client = $this->client( array( 'policy' => false ) );
        $this->assertFalse( $client->available() );
        $this->assertSame( 'You may not use the AI service.', $client->unavailableReason() );
        try
        {
            $client->complete( 's', 'u', array( 'command' => 'subjects', 'object_id' => 12 ) );
            $this->fail( 'refused' );
        }
        catch ( CjwNewsletterAiException $e )
        {
            $this->assertSame( 'You may not use the AI service.', $e->getMessage() );
        }
        $this->assertSame( array(), $client->provider->requests );
    }

    public function testModelNotAllowedIsRefused()
    {
        $client = $this->client( array( 'mayUseModel' => false ) );
        $this->assertSame( 'You may not use the model of the AI service.', $client->unavailableReason() );
    }

    public function testDataPolicyRefusesBeforeAnyProviderCall()
    {
        $client = $this->client( array( 'dataPolicy' => 'The data policy keeps "Spring news" (object 12) away from Test: EU only.' ) );
        $this->assertTrue( $client->available() );
        try
        {
            $client->complete( 's', 'u', array( 'command' => 'subjects', 'object_id' => 12 ) );
            $this->fail( 'refused by the data policy' );
        }
        catch ( CjwNewsletterAiException $e )
        {
            $this->assertStringStartsWith( 'The AI service may not be used for this edition:', $e->getMessage() );
            $this->assertStringContainsString( 'EU only', $e->getMessage() );
        }
        $this->assertSame( array(), $client->provider->requests, 'the provider got nothing' );
        $this->assertNull( $client->recorderContext, 'nothing was recorded' );
    }

    public function testBudgetRefusalComesBackAsTheEditorsMessage()
    {
        $client = $this->client( array( 'budget' => 'The model slow is too slow for field actions here.' ) );
        try
        {
            $client->complete( 's', 'u', array( 'command' => 'review', 'object_id' => 12 ) );
            $this->fail( 'refused by the budget' );
        }
        catch ( CjwNewsletterAiException $e )
        {
            $this->assertSame( 'The model slow is too slow for field actions here.', $e->getMessage() );
        }
        $this->assertSame( array(), $client->provider->requests );
    }

    public function testActionNameIsNewsletterCommandAndTheRequestGoesThroughTheRecorder()
    {
        $client = $this->client();
        $answer = $client->complete( 'SYSTEM', 'USER', array( 'command' => 'subjects', 'object_id' => 12, 'version' => 3, 'language' => 'eng-GB' ) );
        $this->assertSame( '{"subjects":["Spring news"]}', $answer );
        $this->assertSame( 'newsletter:subjects', $client->recorderContext['action'] );
        $this->assertSame( 77, $client->recorderContext['node_id'], 'the edition main node' );
        $this->assertCount( 1, $client->provider->requests );
        $request = $client->provider->requests[0];
        $this->assertSame( 'SYSTEM', $request['system'] );
        $this->assertSame( array( array( 'role' => 'user', 'content' => 'USER' ) ), $request['messages'] );
        $this->assertSame( 'newsletter:review', CjwNewsletterAiExpaiClient::action( 'Review' ) );
    }

    public function testUnknownEditionIsRefused()
    {
        $client = $this->client( array( 'object' => false ) );
        $this->expectException( CjwNewsletterAiException::class );
        $client->complete( 's', 'u', array( 'command' => 'subjects', 'object_id' => 99 ) );
    }

    public function testAnswerWithoutTextIsAnError()
    {
        $this->expectException( CjwNewsletterAiException::class );
        CjwNewsletterAiExpaiClient::answerText( array( 'content' => array( array( 'type' => 'text', 'text' => '  ' ) ) ) );
    }

    public function testToneGuideIsThePresetInstruction()
    {
        $file = dirname( __DIR__ ) . '/settings/expai.ini.append.php';
        $this->assertFileExists( $file );
        preg_match( '/^\[FieldAction_preset_newsletter_tone\]$(.*?)(?:^\[|\*\/)/ms', file_get_contents( $file ), $m );
        $this->assertNotEmpty( $m, 'the preset group' );
        $this->assertMatchesRegularExpression( '/^Instruction=(.+)$/m', $m[1] );
        preg_match( '/^Instruction=(.+)$/m', $m[1], $i );
        $shipped = trim( $i[1] );
        $this->assertStringContainsString( '[[first_name]]', $shipped, 'the guide keeps placeholders' );
        $client = $this->client( array( 'tone' => $shipped ) );
        $this->assertSame( $shipped, $client->toneGuide() );
    }

    public function testOverrideWins()
    {
        $client = $this->client( array( 'tone' => 'informal, addressing the reader directly' ) );
        $this->assertSame( 'informal, addressing the reader directly', $client->toneGuide() );
    }

    public function testNoToneGuideGivesTheNeutralDefault()
    {
        $client = $this->client( array( 'tone' => '' ) );
        $this->assertSame( CjwNewsletterAi::DEFAULT_TONE, $client->toneGuide() );
    }

    public function testThePresetIsOfferedOnlyForEditionsAndArticles()
    {
        $ini = file_get_contents( dirname( __DIR__ ) . '/settings/expai.ini.append.php' );
        preg_match_all( '/^Class_(\w+)\[newsletter_tone\]=(.+)$/m', $ini, $m, PREG_SET_ORDER );
        $map = array();
        foreach ( $m as $row )
            $map[$row[1]] = $row[2];
        $this->assertSame( array( 'cjw_newsletter_edition' => 'short_description,description', 'cjw_newsletter_article' => 'short_description' ), $map );
        $this->assertMatchesRegularExpression( '/^Presets\[\]=newsletter_tone$/m', $ini );
        $this->assertDoesNotMatchRegularExpression( '/^Presets\[\]$/m', $ini, 'expai\'s own presets are not emptied' );
    }
}
