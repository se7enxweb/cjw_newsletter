<?php
/**
 * Which templates the output command renders an edition with: the classic skin templates, or the layout frames
 * with the edition's blocks inside. Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutOutputChoiceTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/layout/cjwnewsletterlayoutoutput.php';

class cjwNewsletterLayoutOutputChoiceTest extends TestCase
{
    public function testNoRowIsClassic()
    {
        $this->assertSame( 'classic', CjwNewsletterLayoutOutput::templateSet( false, true ) );
        $this->assertSame( 'classic', CjwNewsletterLayoutOutput::templateSet( false, false ) );
    }

    public function testRowWithoutLayoutsIsClassic()
    {
        $this->assertSame( 'classic', CjwNewsletterLayoutOutput::templateSet( true, false ) );
    }

    public function testRowWithLayoutsIsLayout()
    {
        $this->assertSame( 'layout', CjwNewsletterLayoutOutput::templateSet( true, true ) );
    }

    public function testTemplatesOfTheSets()
    {
        $this->assertSame( array( 'html' => 'design:newsletter/skin/news/outputformat/html.tpl', 'text' => 'design:newsletter/skin/news/outputformat/text.tpl' ),
                           CjwNewsletterLayoutOutput::templates( 'news', 'classic' ) );
        $this->assertSame( array( 'html' => 'design:newsletter/skin/news/outputformat/layout_html.tpl', 'text' => 'design:newsletter/skin/news/outputformat/layout_text.tpl' ),
                           CjwNewsletterLayoutOutput::templates( 'news', 'layout' ) );
    }

    public function testFreeHtmlBlocks()
    {
        $this->assertTrue( CjwNewsletterLayoutOutput::isFreeHtml( 'html' ) );
        $this->assertTrue( CjwNewsletterLayoutOutput::isFreeHtml( 'rich_text' ) );
        $this->assertFalse( CjwNewsletterLayoutOutput::isFreeHtml( 'text' ) );
    }
}
