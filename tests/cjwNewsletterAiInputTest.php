<?php
/**
 * The request input of the AI assist is built from the edition's raw outputs only: placeholders stay placeholders,
 * nothing of a subscriber gets in, HTML becomes text when there is no text body, and a long text is cut at the limit.
 * Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterAiInputTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiinput.php';

class cjwNewsletterAiInputTest extends TestCase
{
    private static function outputs()
    {
        return array(
            0 => array( 'subject' => 'Spring news for [[first_name]]',
                        'html' => '<html><head><style>p { color: red; }</style></head><body><p>Hello [[first_name]],</p><p>our &amp; your spring.</p>'
                                . '<p><a href="https://example.org/newsletter/unsubscribe/#_hash_unsubscribe_#">Unsubscribe</a></p></body></html>',
                        'text' => '' ),
            1 => array( 'subject' => 'Spring news for [[first_name]]',
                        'text' => "Hello [[first_name]],\n\nour & your spring.\n\nUnsubscribe: https://example.org/newsletter/unsubscribe/#_hash_unsubscribe_#",
                        'html' => '' ) );
    }

    public function testPlaceholdersStayPlaceholders()
    {
        $input = CjwNewsletterAiInput::fromOutputs( self::outputs(), 'Customers', 'English (eng-GB)', 20000 );
        $this->assertSame( 'Spring news for [[first_name]]', $input['subject'] );
        $this->assertStringContainsString( 'Hello [[first_name]],', $input['text'] );
        $this->assertStringContainsString( '#_hash_unsubscribe_#', $input['text'] );
        $this->assertFalse( $input['truncated'] );
        $this->assertSame( 'Customers', $input['list'] );
        $this->assertSame( 'English (eng-GB)', $input['language'] );
        $prompt = CjwNewsletterAiInput::asPromptText( $input );
        $this->assertStringContainsString( '[[first_name]]', $prompt );
        $this->assertStringContainsString( '[[', CjwNewsletterAiInput::placeholderRule() );
        $this->assertStringContainsString( '#_hash_unsubscribe_#', CjwNewsletterAiInput::placeholderRule() );
    }

    public function testNoSubscriberDataInTheInput()
    {
        // a subscriber exists while the input is built; nothing of the subscriber is read
        $subscriber = array( 'email' => 'nltest-ai@example.invalid', 'first_name' => 'Erika', 'last_name' => 'Mustermann' );
        $input = CjwNewsletterAiInput::fromOutputs( self::outputs(), 'Customers', 'English', 20000 );
        $serialized = serialize( $input ) . CjwNewsletterAiInput::asPromptText( $input );
        foreach ( $subscriber as $value )
            $this->assertStringNotContainsString( $value, $serialized );
        // the class has no way to a subscriber: it never names the classes that resolve values for one
        $source = file_get_contents( dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiinput.php' );
        foreach ( array( 'mailFor', 'valuesForSubscriber', 'CjwNewsletterPlaceholders', 'CjwNewsletterUser', 'CjwNewsletterSubscription',
                         'CjwNewsletterSegment', 'CjwNewsletterStatistics', 'subscriberContext', 'resolveBodies' ) as $forbidden )
            $this->assertStringNotContainsString( $forbidden, $source, "the input never uses $forbidden" );
    }

    public function testHtmlBecomesTextWhenNoTextBody()
    {
        $input = CjwNewsletterAiInput::fromOutputs( array( 0 => self::outputs()[0] ), 'L', 'E', 20000 );
        $this->assertStringContainsString( "Hello [[first_name]],\nour & your spring.", $input['text'] );
        $this->assertStringNotContainsString( '<p>', $input['text'] );
        $this->assertStringNotContainsString( 'color: red', $input['text'], 'no style sheet text' );
    }

    public function testCutAtTheLimit()
    {
        $outputs = array( 1 => array( 'subject' => 'S', 'html' => '', 'text' => str_repeat( 'Spring is here. ', 20 ) ) );
        $input = CjwNewsletterAiInput::fromOutputs( $outputs, 'L', 'E', 50 );
        $this->assertLessThanOrEqual( 50, mb_strlen( $input['text'] ) );
        $this->assertTrue( $input['truncated'] );
        $this->assertSame( 50, $input['max'] );
        $this->assertStringContainsString( 'the start only', CjwNewsletterAiInput::asPromptText( $input ) );
    }
}
