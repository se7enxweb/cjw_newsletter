<?php
/**
 * The filter the mail rendering of free HTML (the html and rich_text blocks) goes through: it removes what a mail
 * must not carry and says what it removed. Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutHtmlFilterTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/layout/cjwnewsletterlayouthtmlfilter.php';

class cjwNewsletterLayoutHtmlFilterTest extends TestCase
{
    public function testScriptAndEventAttributesRemoved()
    {
        $result = CjwNewsletterLayoutHtmlFilter::clean( '<p onclick="x">a</p><script>y</script>' );
        $this->assertSame( '<p>a</p>', $result['html'] );
        $this->assertSame( array( 'script', 'onclick' ), $result['removed'] );
    }

    public function testEmbeddedMediaAndFormsRemoved()
    {
        $result = CjwNewsletterLayoutHtmlFilter::clean( '<p>a</p><iframe src="https://example.org/v"></iframe><form><input name="q"></form>'
            . '<object data="x"></object><embed src="x"><video src="v.mp4"></video><audio src="a.mp3"></audio>' );
        $this->assertSame( '<p>a</p>', $result['html'] );
        $this->assertSame( array( 'iframe', 'form', 'object', 'embed', 'video', 'audio' ), $result['removed'] );
    }

    public function testJavascriptLinkRemoved()
    {
        $result = CjwNewsletterLayoutHtmlFilter::clean( '<a href="javascript:alert(1)">x</a> <a href=" JavaScript:void(0)">y</a> <a href="https://example.org/">z</a>' );
        $this->assertSame( '<a>x</a> <a>y</a> <a href="https://example.org/">z</a>', $result['html'] );
        $this->assertSame( array( 'javascript:' ), $result['removed'] );
    }

    public function testHarmlessSnippetUnchanged()
    {
        $html = '<table width="100%" cellpadding="0"><tr><td style="color:#333333"><strong>Hello</strong> <a href="https://example.org/a?b=1&amp;c=2">link</a><br><img src="https://example.org/i.png" width="200" alt="An image"></td></tr></table>';
        $result = CjwNewsletterLayoutHtmlFilter::clean( $html );
        $this->assertSame( $html, $result['html'] );
        $this->assertSame( array(), $result['removed'] );
    }

    public function testUtf8Survives()
    {
        $result = CjwNewsletterLayoutHtmlFilter::clean( '<p>Grüße – ✓</p>' );
        $this->assertSame( '<p>Grüße – ✓</p>', $result['html'] );
    }

    public function testPlainTextAndEmptyInput()
    {
        $this->assertSame( array( 'html' => '', 'removed' => array() ), CjwNewsletterLayoutHtmlFilter::clean( '' ) );
        $this->assertSame( 'Just text &amp; more', CjwNewsletterLayoutHtmlFilter::clean( 'Just text &amp; more' )['html'] );
    }

    public function testStyleAndClassAreReportedNotRemoved()
    {
        $html = '<style>p{color:red}</style><p class="lead">a</p>';
        $result = CjwNewsletterLayoutHtmlFilter::clean( $html );
        $this->assertSame( $html, $result['html'] );
        $this->assertSame( array(), $result['removed'] );
        $this->assertSame( array( 'style', 'class' ), CjwNewsletterLayoutHtmlFilter::findings( $result['html'] ) );
        $this->assertSame( array(), CjwNewsletterLayoutHtmlFilter::findings( '<p>plain</p><p style="color:#000000">styled inline</p>' ) );
    }

    public function testExternalStyleSheetRemoved()
    {
        $result = CjwNewsletterLayoutHtmlFilter::clean( '<link rel="stylesheet" href="https://example.org/a.css"><p>a</p>' );
        $this->assertSame( '<p>a</p>', $result['html'] );
        $this->assertSame( array( 'link' ), $result['removed'] );
    }

    public function testPlaceholderInALinkSurvivesAChange()
    {
        $result = CjwNewsletterLayoutHtmlFilter::clean( '<a href="[[manage_url]]" onclick="x">Grüße [[first_name]]</a>' );
        $this->assertSame( '<a href="[[manage_url]]">Grüße [[first_name]]</a>', $result['html'] );
    }

    public function testHtmlAsText()
    {
        $html = "<h2>News</h2><p>First <strong>line</strong><br>second &amp; more</p><ul><li>One</li><li>Two</li></ul>"
              . '<p><a href="https://example.org/a">Read</a> and <a href="[[manage_url]]">[[manage_url]]</a></p><script>x</script><img src="i.png" alt="A cat">';
        $this->assertSame( "News\n\nFirst line\nsecond & more\n\n- One\n- Two\n\nRead (https://example.org/a) and [[manage_url]]\n\n[A cat]",
                           CjwNewsletterLayoutHtmlFilter::toText( $html ) );
        $this->assertSame( '', CjwNewsletterLayoutHtmlFilter::toText( '<p> </p>' ) );
    }

    public function testPlaceholdersAndConditionMarkersSurvive()
    {
        $html = '<p>Hello [[first_name]]</p>[[cjwnl:if:abcdef12:eyJ4IjoxfQ]]<p>b</p>[[cjwnl:endif:abcdef12]]<a href="[[unsubscribe_url]]">u</a>';
        $this->assertSame( $html, CjwNewsletterLayoutHtmlFilter::clean( $html )['html'] );
    }
}
