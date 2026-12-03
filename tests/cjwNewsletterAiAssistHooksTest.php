<?php
/**
 * The send form hooks of the AI assist: only exact proposals of the edition make a variant "ai" (variant A never),
 * nothing blocks a send by default, a check named in BlockingChecks[] gives one error per finding, and every check
 * id has a text. Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterAiAssistHooksTest.php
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
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewslettercopycheck.php';
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiassisthooks.php';

class cjwNewsletterAiAssistHooksTest extends TestCase
{
    public function testOnlyExactMatchesBecomeAi()
    {
        $origins = CjwNewsletterAiAssistHooks::markOrigins( array( 'B' => 'Spring news', 'C' => 'Spring news for you', 'D' => 'Typed by hand' ),
                                                           array( 'Spring news', 'Spring news for all' ) );
        $this->assertSame( array( 'B' => 'ai', 'C' => 'person', 'D' => 'person' ), $origins );
    }

    public function testVariantAStaysPerson()
    {
        $origins = CjwNewsletterAiAssistHooks::markOrigins( array( 'A' => 'Spring news', 'B' => '' ), array( 'Spring news', '' ) );
        $this->assertSame( array( 'A' => 'person', 'B' => 'person' ), $origins );
    }

    public function testProposalsOfAnotherEditionDoNotCount()
    {
        $session = CjwNewsletterAiProposals::remember( array(), 1, array( 'Spring news' ) );
        $origins = CjwNewsletterAiAssistHooks::markOrigins( array( 'B' => 'Spring news' ), isset( $session[2] ) ? $session[2] : array() );
        $this->assertSame( array( 'B' => 'person' ), $origins );
    }

    public function testNothingBlocksByDefault()
    {
        $findings = array( array( 'id' => 'unsubscribe_link', 'level' => 'warning', 'format' => 0, 'place' => '', 'args' => array() ),
                           array( 'id' => 'subject_caps', 'level' => 'warning', 'format' => 0, 'place' => 'BIG', 'args' => array() ) );
        $defaults = CjwNewsletterCopyCheck::defaults();
        $this->assertSame( array(), CjwNewsletterAiAssistHooks::blockingErrors( $findings, $defaults['BlockingChecks'], array( 'CjwNewsletterAiAssistHooks', 'describe' ) ) );
    }

    public function testListedCheckBlocks()
    {
        $findings = array( array( 'id' => 'unsubscribe_link', 'level' => 'warning', 'format' => 0, 'place' => '', 'args' => array() ),
                           array( 'id' => 'subject_caps', 'level' => 'warning', 'format' => 0, 'place' => 'BIG', 'args' => array() ),
                           array( 'id' => 'unsubscribe_link', 'level' => 'warning', 'format' => 1, 'place' => '', 'args' => array() ) );
        $errors = CjwNewsletterAiAssistHooks::blockingErrors( $findings, array( 'unsubscribe_link' ), array( 'CjwNewsletterAiAssistHooks', 'describe' ) );
        $this->assertCount( 2, $errors );
        $this->assertSame( 'Copy check: No unsubscribe link.', $errors[0] );
    }

    public function testEveryCheckHasAText()
    {
        $args = array( '%length' => 78, '%limit' => 60, '%class' => 'preheader', '%text' => 'Imprint', '%part' => 'html', '%checked' => 0,
                       '%count' => 3, '%object' => 'Spring news', '%field' => 'Description', '%url' => 'https://example.org/' );
        foreach ( CjwNewsletterCopyCheck::$ids as $id )
        {
            $text = CjwNewsletterAiAssistHooks::describe( array( 'id' => $id, 'args' => $args ) );
            $this->assertNotSame( $id, $text, "$id has a text" );
            $this->assertStringNotContainsString( '%', $text, "$id fills its placeholders" );
        }
    }

    public function testHandlerNeverDecidesTheTestSend()
    {
        // the test send of the send view passes testSendRecipients only; this handler has no hook there
        $this->assertFalse( method_exists( 'CjwNewsletterAiAssistHooks', 'testSendRecipients' ) );
    }
}
