<?php
/**
 * The AI review: the request carries the chosen language's text with its placeholders and the tone guide; the
 * findings are read from the answer (unknown kinds become unclear, passages cut at 200 characters, at most 50), a
 * review of a cut text says so, and nothing is stored. Kernel-free, with a fake client:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterAiReviewTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiclient.php';
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletterai.php';
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiinput.php';
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiproposals.php';
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraireview.php';
require_once __DIR__ . '/fixtures/aiassist/cjwnewsletteraitestdoubles.php';

class cjwNewsletterAiReviewTest extends TestCase
{
    private static function input( $text, $language = 'English (eng-GB)', $max = 20000 )
    {
        return CjwNewsletterAiInput::fromOutputs( array( 1 => array( 'subject' => 'Spring news', 'html' => '', 'text' => $text ) ), 'Customers', $language, $max );
    }

    public function testTypoFinding()
    {
        $client = new cjwNewsletterAiFakeClient( array( '{"findings":[{"kind":"spelling","passage":"you will recieve","suggestion":"receive"}]}' ) );
        $input = self::input( 'Dear [[first_name]], you will recieve our spring offer.' );
        $prompt = CjwNewsletterAiReview::prompt( $input, $client->toneGuide() );
        $findings = CjwNewsletterAiReview::parse( $client->complete( $prompt['system'], $prompt['user'], array( 'command' => 'review' ) ) );
        $this->assertSame( array( array( 'kind' => 'spelling', 'passage' => 'you will recieve', 'suggestion' => 'receive' ) ), $findings );
        $this->assertStringContainsString( 'recieve', $client->requests[0]['user'] );
        $this->assertStringContainsString( '[[first_name]]', $client->requests[0]['user'] );
        $this->assertStringContainsString( 'friendly and clear', $client->requests[0]['system'] );
        $this->assertStringContainsString( '"findings"', $client->requests[0]['system'] );
    }

    public function testUnknownKindBecomesUnclear()
    {
        $findings = CjwNewsletterAiReview::parse( '{"findings":[{"kind":"style","passage":"x","suggestion":"y"},{"passage":"p","suggestion":"s"},{"kind":"SPAM","passage":"FREE!!!","suggestion":"Free"}]}' );
        $this->assertSame( array( 'unclear', 'unclear', 'spam' ), array_column( $findings, 'kind' ) );
    }

    public function testPassageCutAt200()
    {
        $findings = CjwNewsletterAiReview::parse( json_encode( array( 'findings' => array( array( 'kind' => 'grammar', 'passage' => str_repeat( 'a', 300 ), 'suggestion' => 'b' ) ) ) ) );
        $this->assertLessThanOrEqual( 201, mb_strlen( $findings[0]['passage'] ) );
        $this->assertStringStartsWith( str_repeat( 'a', 200 ), $findings[0]['passage'] );
    }

    public function testAtMostFifty()
    {
        $list = array();
        for ( $i = 0; $i < 70; $i++ )
            $list[] = array( 'kind' => 'tone', 'passage' => "p$i", 'suggestion' => "s$i" );
        $this->assertCount( 50, CjwNewsletterAiReview::parse( json_encode( array( 'findings' => $list ) ) ) );
    }

    public function testBrokenAnswerIsNotAnEmptyReview()
    {
        $this->assertNull( CjwNewsletterAiReview::parse( 'I could not do it.' ) );
        $this->assertSame( array(), CjwNewsletterAiReview::parse( '{"findings":[]}' ) );
        $this->assertSame( array(), CjwNewsletterAiReview::parse( '{"findings":[1,"x",{"kind":"tone"}]}' ), 'entries without text are dropped' );
    }

    public function testLanguageChosenIsReviewed()
    {
        $input = self::input( 'Liebe [[first_name]], Sie erhalten unser Frühlingsangebot.', 'Deutsch (ger-DE)' );
        $prompt = CjwNewsletterAiReview::prompt( $input, 'freundlich' );
        $this->assertStringContainsString( 'Language: Deutsch (ger-DE)', $prompt['user'] );
        $this->assertStringContainsString( 'Frühlingsangebot', $prompt['user'] );
    }

    public function testTruncatedInputGivesNote()
    {
        $input = self::input( str_repeat( 'Spring is here. ', 100 ), 'English', 500 );
        $this->assertTrue( $input['truncated'] );
        $this->assertStringContainsString( '500', CjwNewsletterAiReview::note( $input ) );
        $this->assertSame( '', CjwNewsletterAiReview::note( self::input( 'short' ) ) );
    }

    public function testNothingIsStored()
    {
        // the review has no persistent part: no class of it writes, it keeps no static state
        $source = file_get_contents( dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraireview.php' );
        foreach ( array( '->store(', 'eZDB', 'setSessionVariable', 'eZPersistentObject' ) as $write )
            $this->assertStringNotContainsString( $write, $source );
    }
}
