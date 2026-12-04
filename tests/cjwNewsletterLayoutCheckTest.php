<?php
/**
 * The mail check of a layout edition: warnings over the rendered mail, each naming its block, never errors.
 * Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutCheckTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/layout/cjwnewsletterlayouthtmlfilter.php';
require_once dirname( __DIR__ ) . '/classes/layout/cjwnewsletterlayoutcheck.php';

class cjwNewsletterLayoutCheckTest extends TestCase
{
    private static function tr()
    {
        return function ( $text, array $values = array() ) { return strtr( $text, $values ); };
    }

    private static function check( $html, array $blocks, array $languages = array( 'ger-DE' ), array $leftOut = array(), array $removed = array(), $limit = 102400 )
    {
        return CjwNewsletterLayoutCheck::check( $html, '', $blocks, $languages, $leftOut, $removed, $limit, self::tr() );
    }

    private static function codes( array $warnings )
    {
        return array_map( function ( $w ) { return $w['block_id'] . ':' . $w['code']; }, $warnings );
    }

    public function testCleanMailHasNoWarning()
    {
        $blocks = array( 3 => array( 'definition_identifier' => 'spacer', 'html' => '<table><tr><td>&nbsp;</td></tr></table>' ) );
        $this->assertSame( array(), self::check( '<html><body>ok</body></html>', $blocks ) );
    }

    public function testLargeMail()
    {
        $warnings = self::check( str_repeat( 'x', 102401 ), array() );
        $this->assertSame( array( '0:size' ), self::codes( $warnings ) );
        $this->assertStringContainsString( '102401', $warnings[0]['message'] );
        $this->assertSame( array(), self::check( str_repeat( 'x', 102400 ), array() ), 'the limit itself is fine' );
        $this->assertSame( array( '0:size' ), self::codes( self::check( str_repeat( 'x', 501 ), array(), array( 'ger-DE' ), array(), array(), 500 ) ) );
    }

    public function testMissingAlt()
    {
        $blocks = array( 5 => array( 'definition_identifier' => 'single', 'html' => '<img src="a.png" width="200">' ),
                         6 => array( 'definition_identifier' => 'single', 'html' => '<img src="b.png" width="200" alt="">' ),
                         7 => array( 'definition_identifier' => 'single', 'html' => '<img src="c.png" width="200" alt="A cat">' ) );
        $this->assertSame( array( '5:alt_missing', '6:alt_missing' ), self::codes( self::check( '', $blocks ) ) );
    }

    public function testAddressImageWidthUnknown()
    {
        $blocks = array( 8 => array( 'definition_identifier' => 'image', 'html' => '<img src="https://example.org/a.png" width="552" alt="A">' ),
                         9 => array( 'definition_identifier' => 'image', 'html' => '' ) );
        $this->assertSame( array( '8:width_unknown' ), self::codes( self::check( '', $blocks ) ) );
    }

    public function testLeftOutBlock()
    {
        $warnings = self::check( '', array(), array( 'ger-DE' ), array( 11 ) );
        $this->assertSame( array( '11:left_out' ), self::codes( $warnings ) );
        $this->assertStringContainsString( 'not shown in the mail', $warnings[0]['message'] );
    }

    public function testRemovedAndStyledHtml()
    {
        $blocks = array( 12 => array( 'definition_identifier' => 'html', 'html' => '<style>p{}</style><p class="x">a</p>' ) );
        $warnings = self::check( '', $blocks, array( 'ger-DE' ), array(), array( 12 => array( 'script', 'onclick' ) ) );
        $this->assertSame( array( '12:html_removed', '12:html_style' ), self::codes( $warnings ) );
        $this->assertStringContainsString( 'script, onclick', $warnings[0]['message'] );
    }

    public function testSharedTextOnTwoLanguages()
    {
        $blocks = array( 13 => array( 'definition_identifier' => 'text', 'html' => '<p>Hallo</p>' ),
                         14 => array( 'definition_identifier' => 'newsletter_articles', 'html' => '<p>x</p>' ) );
        $this->assertSame( array( '13:shared_text' ), self::codes( self::check( '', $blocks, array( 'ger-DE', 'eng-GB' ) ) ) );
        $this->assertSame( array(), self::check( '', $blocks, array( 'ger-DE' ) ) );
    }

    public function testEveryWarningIsAWarning()
    {
        $warnings = self::check( str_repeat( 'x', 102401 ), array(), array( 'ger-DE' ), array( 1 ) );
        foreach ( $warnings as $w )
            $this->assertSame( 'warning', $w['level'] );
    }
}
