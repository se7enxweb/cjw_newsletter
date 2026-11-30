<?php
/**
 * The rule checks of the copy check, one positive and one negative case per check, the scenarios of the copy-check
 * specification and malformed HTML. Kernel-free (link state and AI marks are given):
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterCopyCheckTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewsletteraiinput.php';
require_once dirname( __DIR__ ) . '/classes/aiassist/cjwnewslettercopycheck.php';

class cjwNewsletterCopyCheckTest extends TestCase
{
    const UNSUB = '<p><a href="https://example.org/newsletter/unsubscribe/#_hash_unsubscribe_#">Unsubscribe</a></p>';

    private static function text( $n = 260 )
    {
        return str_repeat( 'Spring is here and our garden opens again. ', (int)ceil( $n / 43 ) );
    }

    /** a clean edition: HTML and text, an unsubscribe link, enough text */
    private static function clean( array $override = array() )
    {
        return array(
            0 => array_merge( array( 'subject' => 'Spring news', 'html' => '<html><body><p>' . self::text() . '</p>' . self::UNSUB . '</body></html>', 'text' => '' ), $override ),
            1 => array( 'subject' => 'Spring news', 'html' => '', 'text' => self::text() . "\nUnsubscribe: [[unsubscribe_url]]" ) );
    }

    private static function valid()
    {
        return function ( $url ) { return array( 'state' => 'valid', 'last_checked' => 1700000000 ); };
    }

    private static function ids( array $findings )
    {
        return array_column( $findings, 'id' );
    }

    private static function check( array $outputs, array $settings = array(), $urlState = null, $aiMarks = null )
    {
        return CjwNewsletterCopyCheck::check( $outputs, $settings, $urlState ?: self::valid(), $aiMarks );
    }

    public function testNothingFound()
    {
        $this->assertSame( array(), self::check( self::clean() ) );
    }

    public function testDefaults()
    {
        $d = CjwNewsletterCopyCheck::defaults();
        $this->assertSame( array( 60, '', 100, array(), 0.6, 1, 200, array() ),
            array( $d['SubjectRecommendedLength'], $d['PreheaderClass'], $d['PreheaderRecommendedLength'], $d['RequiredText'], $d['CapitalsShare'],
                   $d['MaxExclamationMarks'], $d['MinTextCharacters'], $d['BlockingChecks'] ) );
    }

    public function testMissingUnsubscribeLink()
    {
        $outputs = array( 0 => array( 'subject' => 'Spring news', 'html' => '<p>' . self::text() . '</p>', 'text' => '' ) );
        $findings = self::check( $outputs );
        $this->assertSame( array( 'unsubscribe_link' ), self::ids( $findings ) );
        $this->assertSame( 0, $findings[0]['format'], 'names the output format' );
        $this->assertSame( 'warning', $findings[0]['level'] );
        foreach ( array( '#_hash_unsubscribe_#', '[[unsubscribe_url]]', '[[manage_url]]', 'newsletter/unsubscribe/' ) as $token )
            $this->assertNotContains( 'unsubscribe_link', self::ids( self::check( array( 1 => array( 'subject' => 'S', 'html' => '', 'text' => self::text() . $token ) ) ) ), $token );
    }

    public function testLongSubject()
    {
        $subject = str_repeat( 'x', 78 );
        $findings = self::check( self::clean( array( 'subject' => $subject ) ) );
        $this->assertContains( 'subject_length', self::ids( $findings ) );
        $this->assertNotContains( 'subject_length', self::ids( self::check( self::clean( array( 'subject' => str_repeat( 'x', 60 ) ) ) ) ) );
    }

    public function testPlaceholderCountsInSubjectLength()
    {
        $findings = self::check( array( 1 => array( 'subject' => 'Hello [[first_name]]', 'html' => '', 'text' => '[[unsubscribe_url]]' ) ), array( 'SubjectRecommendedLength' => 10 ) );
        $this->assertContains( 'subject_length', self::ids( $findings ) );
        $this->assertSame( 20, $findings[array_search( 'subject_length', self::ids( $findings ) )]['args']['%length'] );
    }

    public function testSkinWithoutPreheader()
    {
        $this->assertNotContains( 'preheader', self::ids( self::check( self::clean() ) ), 'no class set: no check' );
        $this->assertContains( 'preheader', self::ids( self::check( self::clean(), array( 'PreheaderClass' => 'preheader' ) ) ), 'class set, element missing' );
    }

    public function testPreheaderLength()
    {
        $html = '<div class="x preheader">' . str_repeat( 'p', 120 ) . '</div><p>' . self::text() . '</p>' . self::UNSUB;
        $this->assertContains( 'preheader', self::ids( self::check( self::clean( array( 'html' => $html ) ), array( 'PreheaderClass' => 'preheader' ) ) ) );
        $html = '<div class="preheader">Our spring offer</div><p>' . self::text() . '</p>' . self::UNSUB;
        $this->assertNotContains( 'preheader', self::ids( self::check( self::clean( array( 'html' => $html ) ), array( 'PreheaderClass' => 'preheader' ) ) ) );
    }

    public function testRequiredText()
    {
        $findings = self::check( self::clean(), array( 'RequiredText' => array( 'Imprint' ) ) );
        $this->assertSame( array( 'required_text', 'required_text' ), self::ids( $findings ), 'missing in both bodies' );
        $outputs = self::clean( array( 'html' => '<p>' . self::text() . '</p>' . self::UNSUB . '<p>IMPRINT: Example Ltd</p>' ) );
        $outputs[1]['text'] .= "\nimprint: Example Ltd";
        $this->assertSame( array(), self::check( $outputs, array( 'RequiredText' => array( 'Imprint' ) ) ) );
    }

    public function testImageWithoutAlternativeText()
    {
        $html = '<p>' . self::text() . '</p><img src="https://example.org/spring.jpg">' . self::UNSUB;
        $findings = self::check( self::clean( array( 'html' => $html ) ) );
        $this->assertSame( array( 'image_alt' ), self::ids( $findings ) );
        $this->assertSame( 'https://example.org/spring.jpg', $findings[0]['place'], 'names the image' );
    }

    public function testDecorativeImage()
    {
        $html = '<p>' . self::text() . '</p><img src="https://example.org/line.png" alt="">' . self::UNSUB;
        $this->assertSame( array(), self::check( self::clean( array( 'html' => $html ) ) ) );
    }

    public function testEmptyLink()
    {
        foreach ( array( '<a>x</a>', '<a href="">x</a>', '<a href="#">x</a>', '<a href=" ">x</a>' ) as $link )
            $this->assertSame( array( 'empty_link' ), self::ids( self::check( self::clean( array( 'html' => '<p>' . self::text() . $link . '</p>' . self::UNSUB ) ) ) ), $link );
        $this->assertSame( array(), self::check( self::clean( array( 'html' => '<a name="top"></a><p>' . self::text() . '</p>' . self::UNSUB ) ) ), 'a named anchor' );
    }

    public function testBrokenLinkKnownToTheLinkCheck()
    {
        $html = '<p>' . self::text() . '<a href="https://example.org/gone">offer</a></p>' . self::UNSUB;
        $state = function ( $url ) { return $url === 'https://example.org/gone' ? array( 'state' => 'broken', 'last_checked' => 1700000000 ) : array( 'state' => 'valid', 'last_checked' => 1 ); };
        $findings = self::check( self::clean( array( 'html' => $html ) ), array(), $state );
        $this->assertSame( array( 'broken_link' ), self::ids( $findings ) );
        $this->assertSame( 'https://example.org/gone', $findings[0]['place'] );
        $this->assertSame( 1700000000, $findings[0]['args']['%checked'], 'when it was last checked' );
    }

    public function testLinkNeverChecked()
    {
        $html = '<p>' . self::text() . '<a href="https://example.org/new">offer</a> <a href="mailto:info@example.org">mail</a> <a href="tel:+4900">call</a></p>' . self::UNSUB;
        $asked = array();
        $state = function ( $url ) use ( &$asked ) { $asked[] = $url; return array( 'state' => 'unknown', 'last_checked' => 0 ); };
        $findings = self::check( self::clean( array( 'html' => $html ) ), array(), $state );
        $this->assertSame( array( 'unchecked_link' ), self::ids( $findings ), 'not checked, not broken; the unsubscribe placeholder link is skipped' );
        $this->assertSame( 'info', $findings[0]['level'] );
        $this->assertSame( array( 'https://example.org/new' ), $asked, 'mailto, tel and placeholder links are not looked up' );
    }

    public function testShoutingSubject()
    {
        $this->assertContains( 'subject_caps', self::ids( self::check( self::clean( array( 'subject' => 'BIG SPRING SALE NOW' ) ) ) ) );
        $this->assertNotContains( 'subject_caps', self::ids( self::check( self::clean( array( 'subject' => 'Big spring sale with the EU' ) ) ) ) );
        $this->assertNotContains( 'subject_caps', self::ids( self::check( self::clean( array( 'subject' => 'Hi [[FIRST_NAME]], news' ) ) ) ), 'placeholders do not count' );
    }

    public function testExclamationMarks()
    {
        $this->assertContains( 'subject_exclamation', self::ids( self::check( self::clean( array( 'subject' => 'Spring!! news' ) ) ) ) );
        $this->assertNotContains( 'subject_exclamation', self::ids( self::check( self::clean( array( 'subject' => 'Spring news!' ) ) ) ) );
        $this->assertNotContains( 'subject_exclamation', self::ids( self::check( self::clean( array( 'subject' => 'Spring!! news' ) ), array( 'MaxExclamationMarks' => 2 ) ) ) );
    }

    public function testImageOnlyMail()
    {
        $html = '<img src="https://example.org/big.jpg" alt="Spring sale"><p>Our spring sale.</p>' . self::UNSUB;
        $this->assertSame( array( 'image_only' ), self::ids( self::check( self::clean( array( 'html' => $html ) ) ) ) );
        $this->assertSame( array(), self::check( self::clean( array( 'html' => $html ) ), array( 'MinTextCharacters' => 10 ) ) );
    }

    public function testUncheckedAiText()
    {
        $marks = function () { return array( array( 'object' => 'Spring news', 'field' => 'Description' ) ); };
        $findings = self::check( self::clean(), array(), null, $marks );
        $this->assertSame( array( 'unchecked_ai' ), self::ids( $findings ) );
        $this->assertSame( 'Description', $findings[0]['args']['%field'] );
        $this->assertSame( 'Spring news', $findings[0]['args']['%object'] );
        $this->assertNull( $findings[0]['format'] );
    }

    public function testWithoutTheAiExtension()
    {
        $html = '<img src="https://example.org/a.jpg"><p>x</p>';
        $findings = self::check( array( 0 => array( 'subject' => 'BIG SALE!!!', 'html' => $html, 'text' => '' ) ), array(), null, null );
        $this->assertEqualsCanonicalizing( array( 'unsubscribe_link', 'image_alt', 'subject_caps', 'subject_exclamation', 'image_only' ), self::ids( $findings ) );
    }

    public function testMalformedHtmlStillChecked()
    {
        $findings = self::check( array( 0 => array( 'subject' => 'S', 'html' => '<p>unclosed <img src=x>', 'text' => '' ) ) );
        $this->assertContains( 'image_alt', self::ids( $findings ) );
        $this->assertContains( 'unsubscribe_link', self::ids( $findings ) );
    }

    public function testSameSubjectInTwoFormatsIsReportedOnce()
    {
        $outputs = self::clean( array( 'subject' => 'BIG SPRING SALE NOW' ) );
        $outputs[1]['subject'] = 'BIG SPRING SALE NOW';
        $this->assertSame( array( 'subject_caps' ), self::ids( self::check( $outputs ) ) );
    }
}
