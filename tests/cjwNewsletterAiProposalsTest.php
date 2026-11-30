<?php
/**
 * Subject proposals: the request keeps placeholders and asks for JSON, the answer is cleaned (one line, no quotes,
 * at most 255 characters, no empty ones or duplicates, only strings), the session keeps the last 20 per edition,
 * and a tested subject counts as AI only when it is a proposal of the same edition byte for byte. Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterAiProposalsTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiinput.php';
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiproposals.php';

class cjwNewsletterAiProposalsTest extends TestCase
{
    public function testOverlongProposalIsCutTo255()
    {
        $long = str_repeat( 'Spring ', 43 ) . 'news'; // 305 characters
        $this->assertGreaterThan( 255, mb_strlen( $long ) );
        $items = CjwNewsletterAiProposals::parse( json_encode( array( 'subjects' => array( $long ) ) ), 5 );
        $this->assertCount( 1, $items );
        $this->assertLessThanOrEqual( 255, mb_strlen( $items[0] ) );
        $this->assertNotSame( $long, $items[0] );
    }

    public function testDuplicatesAndEmptiesDropped()
    {
        $answer = '{"subjects": ["Spring news", "  ", "\"Spring news\"", "spring news", "New in spring", "Line\nbreak"]}';
        $this->assertSame( array( 'Spring news', 'New in spring', 'Line break' ), CjwNewsletterAiProposals::parse( $answer, 5 ) );
    }

    public function testAtMostTheCount()
    {
        $this->assertSame( array( 'A1', 'B2' ), CjwNewsletterAiProposals::parse( '{"subjects":["A1","B2","C3"]}', 2 ) );
    }

    public function testBrokenAnswerGivesNoProposals()
    {
        $this->assertSame( array(), CjwNewsletterAiProposals::parse( 'no json', 5 ) );
        $this->assertSame( array(), CjwNewsletterAiProposals::parse( '{"other": []}', 5 ) );
        $this->assertSame( array(), CjwNewsletterAiProposals::parse( '{"subjects": "Spring"}', 5 ) );
    }

    public function testJsonInsideTextIsFound()
    {
        $this->assertSame( array( 'Spring news' ), CjwNewsletterAiProposals::parse( "Here you are:\n```json\n{\"subjects\":[\"Spring news\"]}\n```", 5 ) );
    }

    public function testNonStringsIgnored()
    {
        $this->assertSame( array( 'Ok' ), CjwNewsletterAiProposals::parse( '{"subjects":[1,null,"Ok"]}', 5 ) );
    }

    public function testRememberKeepsTwenty()
    {
        $session = array( 9 => array( 'other edition' ) );
        for ( $i = 1; $i <= 25; $i++ )
            $session = CjwNewsletterAiProposals::remember( $session, 7, array( "Subject $i" ) );
        $this->assertCount( 20, $session[7] );
        $this->assertSame( 'Subject 6', $session[7][0] );
        $this->assertSame( 'Subject 25', $session[7][19] );
        $this->assertSame( array( 'other edition' ), $session[9] );
        $session = CjwNewsletterAiProposals::remember( $session, 7, array( 'Subject 6' ) );
        $this->assertSame( 'Subject 6', end( $session[7] ), 'a proposal given again is the newest' );
        $this->assertCount( 20, $session[7] );
    }

    public function testOriginExactMatchOnly()
    {
        $remembered = array( 'Spring news', 'New in spring' );
        $this->assertSame( 'ai', CjwNewsletterAiProposals::originOf( 'Spring news', $remembered ) );
        $this->assertSame( 'person', CjwNewsletterAiProposals::originOf( 'Spring news!', $remembered ) );
        $this->assertSame( 'person', CjwNewsletterAiProposals::originOf( 'spring news', $remembered ) );
        $this->assertSame( 'person', CjwNewsletterAiProposals::originOf( '', array( '' ) ) );
    }

    public function testOriginOfAnotherEdition()
    {
        $session = CjwNewsletterAiProposals::remember( array(), 1, array( 'Spring news' ) );
        $remembered = isset( $session[2] ) ? $session[2] : array();
        $this->assertSame( 'person', CjwNewsletterAiProposals::originOf( 'Spring news', $remembered ) );
    }

    public function testPromptKeepsPlaceholdersInstruction()
    {
        $input = CjwNewsletterAiInput::fromOutputs( array( 0 => array( 'subject' => 'Hello [[first_name]]', 'text' => 'Dear [[first_name]]', 'html' => '' ) ), 'Customers', 'English', 1000 );
        $prompt = CjwNewsletterAiProposals::prompt( $input, 'informal, addressing the reader directly', 5, 60 );
        $this->assertStringContainsString( '[[', $prompt['system'] );
        $this->assertStringContainsString( 'informal, addressing the reader directly', $prompt['system'] );
        $this->assertStringContainsString( '"subjects"', $prompt['system'] );
        $this->assertStringContainsString( '60 characters', $prompt['system'] );
        $this->assertStringContainsString( 'Dear [[first_name]]', $prompt['user'] );
        $this->assertStringContainsString( 'Customers', $prompt['user'] );
    }
}
