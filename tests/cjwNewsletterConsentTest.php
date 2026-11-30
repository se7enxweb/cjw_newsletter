<?php
/**
 * The consent text and version of a sign-up, from the settings, without the kernel:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterConsentTest.php
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/signup/cjwnewsletterconsent.php';

/** The two methods of eZINI the consent reads, over an array. */
class cjwNewsletterConsentTestIni
{
    public $values;

    public function __construct( array $values ) { $this->values = $values; }
    public function hasVariable( $block, $name ) { return isset( $this->values[$block] ) && array_key_exists( $name, $this->values[$block] ); }
    public function variable( $block, $name ) { return $this->hasVariable( $block, $name ) ? $this->values[$block][$name] : false; }
}

class cjwNewsletterConsentTest extends TestCase
{
    protected static function ini( array $consent )
    {
        return new cjwNewsletterConsentTestIni( array( 'ConsentSettings' => $consent ) );
    }

    protected static function translate()
    {
        return function ( $text ) { return 'translated: ' . $text; };
    }

    public function testSiteaccessTextApplies()
    {
        $ini = self::ini( array( 'Version' => '2026-11', 'Text' => 'T1' ) );
        $this->assertSame( array( 'version' => '2026-11', 'text' => 'T1' ), CjwNewsletterConsent::forList( 5, $ini ) );
    }

    public function testListTextWins()
    {
        $ini = self::ini( array( 'Version' => '2026-11', 'Text' => 'T1', 'ListVersion' => array( 7 => 'b-1' ), 'ListText' => array( 7 => 'T2' ) ) );
        $this->assertSame( array( 'version' => 'b-1', 'text' => 'T2' ), CjwNewsletterConsent::forList( 7, $ini ) );
        $this->assertSame( array( 'version' => '2026-11', 'text' => 'T1' ), CjwNewsletterConsent::forList( 5, $ini ) );
    }

    public function testListNeedsBothValues()
    {
        $ini = self::ini( array( 'Version' => '2026-11', 'Text' => 'T1', 'ListVersion' => array( 7 => 'b-1' ), 'ListText' => array() ) );
        $this->assertSame( array( 'version' => '2026-11', 'text' => 'T1' ), CjwNewsletterConsent::forList( 7, $ini ) );
    }

    public function testListTextWithoutSiteaccessVersion()
    {
        $ini = self::ini( array( 'Version' => '', 'Text' => '', 'ListVersion' => array( 7 => 'b-1' ), 'ListText' => array( 7 => 'T2' ) ) );
        $this->assertSame( array( 'version' => 'b-1', 'text' => 'T2' ), CjwNewsletterConsent::forList( 7, $ini ) );
        $this->assertNull( CjwNewsletterConsent::forList( 5, $ini ) );
    }

    public function testNothingConfiguredIsNull()
    {
        $this->assertNull( CjwNewsletterConsent::forList( 5, self::ini( array( 'Version' => '', 'Text' => 'T1' ) ) ) );
        $this->assertNull( CjwNewsletterConsent::forList( 5, new cjwNewsletterConsentTestIni( array() ) ) );
    }

    public function testVersionWithoutTextTakesTheDefaultText()
    {
        $consent = CjwNewsletterConsent::forList( 5, self::ini( array( 'Version' => '1', 'Text' => '' ) ), self::translate() );
        $this->assertSame( '1', $consent['version'] );
        $this->assertSame( 'translated: ' . CjwNewsletterConsent::DEFAULT_TEXT, $consent['text'] );
    }

    public function testShippedDefaultIsVersionOneWithTheDefaultText()
    {
        $file = file_get_contents( dirname( __DIR__ ) . '/settings/cjw_newsletter.ini' );
        $this->assertMatchesRegularExpression( '/^\[ConsentSettings\]$/m', $file );
        $this->assertMatchesRegularExpression( '/^Version=1$/m', $file );
        $this->assertMatchesRegularExpression( '/^Text=$/m', $file );
    }

    public function testDefaultTextIsTranslatedIntoGerman()
    {
        $ts = file_get_contents( dirname( __DIR__ ) . '/translations/ger-DE/translation.ts' );
        $this->assertStringContainsString( '<name>cjw_newsletter/consent</name>', $ts );
        $this->assertStringContainsString( '<source>' . htmlspecialchars( CjwNewsletterConsent::DEFAULT_TEXT, ENT_NOQUOTES ) . '</source>', $ts );
    }

    public function testWording()
    {
        $this->assertSame( 'T1 [consent version 2026-11, graphql]', CjwNewsletterConsent::wording( array( 'version' => '2026-11', 'text' => 'T1' ), 'graphql' ) );
    }

    public function testConfiguredConsentsOfAForm()
    {
        $ini = self::ini( array( 'Version' => '2026-11', 'Text' => 'T1', 'ListVersion' => array( 7 => 'b-1', 9 => 'b-1', 11 => '2026-11' ),
                                 'ListText' => array( 7 => 'T2', 9 => 'T2', 11 => 'T1' ) ) );
        $this->assertSame( array( array( 'version' => '2026-11', 'text' => 'T1', 'list_ids' => array() ),
                                  array( 'version' => 'b-1', 'text' => 'T2', 'list_ids' => array( 7, 9 ) ) ),
                           CjwNewsletterConsent::configured( $ini ) );
        $this->assertSame( array(), CjwNewsletterConsent::configured( self::ini( array( 'Version' => '' ) ) ) );
    }

    public function testDistinctConsents()
    {
        $ini = self::ini( array( 'Version' => '2026-11', 'Text' => 'T1', 'ListVersion' => array( 7 => 'b-1', 9 => 'b-1' ), 'ListText' => array( 7 => 'T2', 9 => 'T2' ) ) );
        $this->assertSame( array( array( 'version' => '2026-11', 'text' => 'T1', 'list_ids' => array( 5 ) ),
                                  array( 'version' => 'b-1', 'text' => 'T2', 'list_ids' => array( 7, 9 ) ) ),
                           CjwNewsletterConsent::distinct( array( 5, 7, 9 ), $ini ) );
    }
}
