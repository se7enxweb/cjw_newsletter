<?php
/**
 * What the send form refuses for a layout edition: a skin without a layout frame, and a layout that was never
 * published. A classic edition is never refused here. Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutSendValidationTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/layout/cjwnewsletterlayoutsendrules.php';

class cjwNewsletterLayoutSendValidationTest extends TestCase
{
    private static function tr()
    {
        return function ( $text, array $values = array() ) { return strtr( $text, $values ); };
    }

    public function testSkinWithoutFrameRefused()
    {
        $errors = CjwNewsletterLayoutSendRules::errors( true, false, true, 'plain', self::tr() );
        $this->assertSame( array( 'The skin plain cannot frame a layout edition. Choose another skin.' ), $errors );
    }

    public function testNeverPublishedRefused()
    {
        $errors = CjwNewsletterLayoutSendRules::errors( true, true, false, 'news', self::tr() );
        $this->assertSame( array( 'The layout of this edition was never published. Publish it in the layout editor first.' ), $errors );
    }

    public function testBothReasons()
    {
        $this->assertCount( 2, CjwNewsletterLayoutSendRules::errors( true, false, false, 'plain', self::tr() ) );
    }

    public function testClassicEditionUntouched()
    {
        $this->assertSame( array(), CjwNewsletterLayoutSendRules::errors( false, false, false, 'plain', self::tr() ) );
    }

    public function testLayoutEditionThatCanBeSent()
    {
        $this->assertSame( array(), CjwNewsletterLayoutSendRules::errors( true, true, true, 'news', self::tr() ) );
    }
}
