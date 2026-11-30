<?php
/**
 * The options of ext:cjw_newsletter:queue for items of unknown outcome: --unknown lists them, --resolve-unknown=<send>
 * --action=resend|close resolves them; a missing or wrong action is refused. Kernel-free (the resolution is
 * replaced):
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterQueueCommandTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/queue/cjwnewsletterqueuedelivery.php';

class cjwNewsletterQueueCommandTest extends TestCase
{
    protected function tearDown(): void
    {
        CjwNewsletterQueueDelivery::reset();
    }

    public function testNoUnknownOptions()
    {
        $this->assertSame( 'none', CjwNewsletterQueueDelivery::unknownRequest( array() )['mode'] );
        $this->assertSame( 'none', CjwNewsletterQueueDelivery::unknownRequest( array( 'unknown' => false, 'resolve-unknown' => null, 'action' => null ) )['mode'] );
    }

    public function testList()
    {
        $this->assertSame( 'list', CjwNewsletterQueueDelivery::unknownRequest( array( 'unknown' => true ) )['mode'] );
    }

    public function testResolve()
    {
        $request = CjwNewsletterQueueDelivery::unknownRequest( array( 'resolve-unknown' => '7', 'action' => 'close' ) );
        $this->assertSame( array( 'mode' => 'resolve', 'send_id' => 7, 'action' => 'close', 'error' => '' ), $request );
        $calls = array();
        CjwNewsletterQueueDelivery::$resolver = function ( $sendId, $action ) use ( &$calls ) { $calls[] = array( $sendId, $action ); return 3; };
        $this->assertSame( 3, CjwNewsletterQueueDelivery::resolveUnknown( 7, 'close' ) );
        $this->assertSame( array( array( 7, 'close' ) ), $calls );
    }

    public function testMissingOrWrongAction()
    {
        $this->assertSame( 'error', CjwNewsletterQueueDelivery::unknownRequest( array( 'resolve-unknown' => '7' ) )['mode'] );
        $wrong = CjwNewsletterQueueDelivery::unknownRequest( array( 'resolve-unknown' => '7', 'action' => 'delete' ) );
        $this->assertSame( 'error', $wrong['mode'] );
        $this->assertStringContainsString( 'resend', $wrong['error'] );
        $this->assertSame( 'error', CjwNewsletterQueueDelivery::unknownRequest( array( 'resolve-unknown' => 'x', 'action' => 'close' ) )['mode'] );
        $this->assertSame( 'error', CjwNewsletterQueueDelivery::unknownRequest( array( 'action' => 'close' ) )['mode'], 'an action without a send' );
    }

    public function testTheCommandOffersTheOptions()
    {
        $source = (string)file_get_contents( dirname( __DIR__ ) . '/classes/runnable/commands/php_queue.php' );
        $this->assertStringContainsString( '[unknown][resolve-unknown:][action:]', $source );
        $this->assertStringContainsString( 'unknownRequest(', $source );
        $this->assertStringContainsString( '--resolve-unknown=', $source, 'the help text shows the = form' );
    }
}
