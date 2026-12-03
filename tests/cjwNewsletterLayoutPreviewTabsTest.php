<?php
/**
 * The preview of a layout edition (newsletter/preview) has the tabs mail, text and check. The tabs and the page of
 * the check are built by two functions of the view; they need the kernel's i18n and skip without it:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutPreviewTabsTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

class cjwNewsletterLayoutPreviewTabsTest extends TestCase
{
    protected function setUp(): void
    {
        if ( !class_exists( 'ezpI18n' ) || !class_exists( '\Exponential\Runnable\ModuleView' ) || !class_exists( 'CjwNewsletterLayoutEditions' ) )
            $this->markTestSkipped( 'Kernel not available' );
        require_once dirname( __DIR__ ) . '/classes/runnable/views/newsletter/preview.php';
    }

    private static function view()
    {
        return '\Exponential\View\Extension\CjwNewsletter\Newsletter\Preview';
    }

    public function testThreeTabsTheCurrentOneIsNoLink()
    {
        $view = self::view();
        $tabs = $view::layoutTabs( 'text' );
        $this->assertStringContainsString( '<a href="?Show=mail">', $tabs );
        $this->assertStringContainsString( '<a href="?Show=check">', $tabs );
        $this->assertStringNotContainsString( '?Show=text', $tabs, 'the current tab is no link' );
        $this->assertStringContainsString( 'aria-current="page"', $tabs );
    }

    public function testTheCheckPageListsTheWarningsEscaped()
    {
        $view = self::view();
        $page = $view::layoutCheckPage( array( 'size' => 1234, 'published' => true,
            'warnings' => array( array( 'block_id' => 7, 'message' => 'An image <img> has no alt text' ) ) ), $view::layoutTabs( 'check' ) );
        $this->assertStringContainsString( '1234', $page );
        $this->assertStringContainsString( 'An image &lt;img&gt; has no alt text', $page );
        $this->assertStringContainsString( '7', $page );
        $this->assertStringNotContainsString( '<script', $page );
    }

    public function testNoWarningsAndNoCheck()
    {
        $view = self::view();
        $this->assertStringContainsString( 'No warnings.', $view::layoutCheckPage( array( 'size' => 10, 'published' => true, 'warnings' => array() ), '' ) );
        $this->assertStringContainsString( 'could not be made', $view::layoutCheckPage( false, '' ) );
    }
}
