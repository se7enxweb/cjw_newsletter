<?php
/**
 * The settings of a skin that the mail templates of layout blocks write inline (content width, font, colours, dark
 * mode), with their defaults and checks. Kernel-free, over an INI stand-in:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSkinSettingsTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/rendering/cjwnewsletterrendering.php';

/** The two methods of eZINI the skin settings read, over an array. */
class cjwNewsletterSkinSettingsTestIni
{
    public $values;

    public function __construct( array $values ) { $this->values = $values; }
    public function hasVariable( $block, $name ) { return isset( $this->values[$block] ) && array_key_exists( $name, $this->values[$block] ); }
    public function variable( $block, $name ) { return $this->hasVariable( $block, $name ) ? $this->values[$block][$name] : false; }
}

class cjwNewsletterSkinSettingsTest extends TestCase
{
    private static function settings( array $skin )
    {
        return CjwNewsletterRendering::skinSettings( 'test', new cjwNewsletterSkinSettingsTestIni( array( 'Skin_test' => $skin ) ) );
    }

    public function testDefaults()
    {
        $s = self::settings( array() );
        $this->assertSame( 600, $s['content_width'] );
        $this->assertSame( 'Arial, Helvetica, sans-serif', $s['font_family'] );
        $this->assertSame( '#222222', $s['text_color'] );
        $this->assertSame( '#1f5f8b', $s['accent'] );
        $this->assertSame( '#1f5f8b', $s['link_color'], 'the link colour follows the accent' );
        $this->assertSame( '#ffffff', $s['background_color'] );
        $this->assertFalse( $s['dark_mode'] );
        // the keys of 4.2 stay
        $this->assertSame( 'test', $s['name'] );
        $this->assertSame( 'html', $s['text_format'] );
    }

    public function testValuesAreTaken()
    {
        $s = self::settings( array( 'ContentWidth' => '640', 'FontFamily' => "Georgia, 'Times New Roman', serif", 'TextColor' => '#101010',
                                    'LinkColor' => '#0000EE', 'BackgroundColor' => '#fafafa', 'AccentColor' => '#b3261e', 'DarkMode' => 'enabled' ) );
        $this->assertSame( 640, $s['content_width'] );
        $this->assertSame( "Georgia, 'Times New Roman', serif", $s['font_family'] );
        $this->assertSame( '#101010', $s['text_color'] );
        $this->assertSame( '#0000EE', $s['link_color'] );
        $this->assertSame( '#fafafa', $s['background_color'] );
        $this->assertSame( '#b3261e', $s['accent'] );
        $this->assertTrue( $s['dark_mode'] );
    }

    public function testInvalidColourFallsBack()
    {
        $s = self::settings( array( 'TextColor' => 'red', 'LinkColor' => 'url(x)', 'BackgroundColor' => '#fff;color:red', 'AccentColor' => '#12' ) );
        $this->assertSame( '#222222', $s['text_color'] );
        $this->assertSame( '#1f5f8b', $s['link_color'] );
        $this->assertSame( '#ffffff', $s['background_color'] );
        $this->assertSame( '#1f5f8b', $s['accent'] );
    }

    public function testWidthClamped()
    {
        $this->assertSame( 600, self::settings( array( 'ContentWidth' => '2000' ) )['content_width'] );
        $this->assertSame( 600, self::settings( array( 'ContentWidth' => '100' ) )['content_width'] );
        $this->assertSame( 600, self::settings( array( 'ContentWidth' => 'wide' ) )['content_width'] );
        $this->assertSame( 320, self::settings( array( 'ContentWidth' => '320' ) )['content_width'] );
        $this->assertSame( 900, self::settings( array( 'ContentWidth' => '900' ) )['content_width'] );
    }

    public function testFontFamilyAcceptsOnlyNamesAndQuotes()
    {
        $this->assertSame( 'Arial, Helvetica, sans-serif', self::settings( array( 'FontFamily' => 'Arial;}body{display:none' ) )['font_family'] );
        $this->assertSame( 'Arial, Helvetica, sans-serif', self::settings( array( 'FontFamily' => '"x" <script>' ) )['font_family'] );
        $this->assertSame( 'Verdana, sans-serif', self::settings( array( 'FontFamily' => 'Verdana, sans-serif' ) )['font_family'] );
        // a double quote would end the style attribute the font is written into
        $this->assertSame( 'Arial, Helvetica, sans-serif', self::settings( array( 'FontFamily' => '"Helvetica Neue", Arial' ) )['font_family'] );
    }
}
