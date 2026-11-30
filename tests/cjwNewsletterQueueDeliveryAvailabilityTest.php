<?php
/**
 * When the queue delivery is in effect: switched on, expqueue active in the siteaccess and its tables installed.
 * Kernel-free (the settings, the active extensions and the installed state are set through the test seams):
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterQueueDeliveryAvailabilityTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/queue/cjwnewsletterqueuedelivery.php';

class cjwNewsletterQueueDeliveryAvailabilityTest extends TestCase
{
    protected function tearDown(): void
    {
        CjwNewsletterQueueDelivery::reset();
    }

    private function given( $switch, array $active, $installed )
    {
        CjwNewsletterQueueDelivery::reset();
        CjwNewsletterQueueDelivery::$settings = array( 'QueueDelivery' => $switch );
        CjwNewsletterQueueDelivery::$activeExtensions = $active;
        CjwNewsletterQueueDelivery::$installed = $installed;
    }

    public function testOffByDefault()
    {
        $this->given( 'disabled', array( 'cjw_newsletter', 'expqueue' ), true );
        $this->assertSame( 'disabled', CjwNewsletterQueueDelivery::reason() );
        $this->assertFalse( CjwNewsletterQueueDelivery::inEffect() );
        $this->assertFalse( CjwNewsletterQueueDelivery::switchedOn() );
    }

    public function testDefaultsOfTheSettings()
    {
        CjwNewsletterQueueDelivery::reset();
        CjwNewsletterQueueDelivery::$settings = array();
        $this->assertSame( 'disabled', CjwNewsletterQueueDelivery::setting( 'QueueDelivery' ) );
        $this->assertSame( 'bulk', CjwNewsletterQueueDelivery::setting( 'EditionClass' ) );
        $this->assertSame( 'interactive', CjwNewsletterQueueDelivery::setting( 'SeriesClass' ) );
        $this->assertSame( 'editorial', CjwNewsletterQueueDelivery::setting( 'CreateClass' ) );
        $this->assertSame( 900, CjwNewsletterQueueDelivery::claimTimeout() );
    }

    public function testOnWithoutExpqueueActive()
    {
        $this->given( 'enabled', array( 'cjw_newsletter' ), true );
        $this->assertSame( 'not_active', CjwNewsletterQueueDelivery::reason() );
        $this->assertFalse( CjwNewsletterQueueDelivery::inEffect() );
        $this->assertTrue( CjwNewsletterQueueDelivery::switchedOn() );
    }

    public function testOnWithoutTables()
    {
        $this->given( 'enabled', array( 'cjw_newsletter', 'expqueue' ), false );
        $this->assertSame( 'not_installed', CjwNewsletterQueueDelivery::reason() );
        $this->assertFalse( CjwNewsletterQueueDelivery::inEffect() );
    }

    public function testOn()
    {
        $this->given( 'enabled', array( 'cjw_newsletter', 'expqueue' ), true );
        $this->assertSame( '', CjwNewsletterQueueDelivery::reason() );
        $this->assertTrue( CjwNewsletterQueueDelivery::inEffect() );
    }

    public function testTheIniFileShipsTheBlockSwitchedOff()
    {
        $ini = (string)file_get_contents( dirname( __DIR__ ) . '/settings/cjw_newsletter.ini' );
        $this->assertMatchesRegularExpression( '/^\[QueueDeliverySettings\]\s*$/m', $ini );
        $block = substr( $ini, strpos( $ini, '[QueueDeliverySettings]' ) );
        $block = substr( $block, 0, (int)strpos( $block, "\n[", 5 ) ?: strlen( $block ) );
        foreach ( array( 'QueueDelivery=disabled', 'EditionClass=bulk', 'SeriesClass=interactive', 'CreateClass=editorial', 'ClaimTimeout=900' ) as $line )
            $this->assertMatchesRegularExpression( '/^' . preg_quote( $line, '/' ) . '$/m', $block, $line );
        $this->assertMatchesRegularExpression( '/^Handlers\[\]=CjwNewsletterQueueDeliveryHooks$/m', $ini );
        $this->assertGreaterThan( strpos( $ini, 'Handlers[]=CjwNewsletterSeriesHooks' ), strpos( $ini, 'Handlers[]=CjwNewsletterQueueDeliveryHooks' ),
            'the queue delivery handler comes after the welcome series' );
    }
}
