<?php
/**
 * The job that creates the newsletter queue runs the same code as the cronjob part: done with its totals, a minute
 * fraction later when another run holds the lock, a retryable error when the run failed. Kernel-free (the runner is
 * replaced); needs the expqueue classes on the autoload path:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterQueueCreateHandlerTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

class cjwNewsletterQueueCreateHandlerTest extends TestCase
{
    /** @var array[] the calls of the runner */
    private $calls = array();

    protected function setUp(): void
    {
        if ( !class_exists( 'expQueueHandlerBase' ) )
            $this->markTestSkipped( 'expqueue is not on the autoload path' );
        require_once dirname( __DIR__ ) . '/classes/queue/cjwnewsletterqueuecreatehandler.php';
        $this->calls = array();
    }

    protected function tearDown(): void
    {
        if ( class_exists( 'CjwNewsletterQueueCreateHandler', false ) )
            CjwNewsletterQueueCreateHandler::$runner = null;
    }

    private function runner( array $totals )
    {
        CjwNewsletterQueueCreateHandler::$runner = function ( $out, $by ) use ( $totals ) {
            $this->calls[] = $by;
            return $totals;
        };
    }

    public function testRunsTheQueueCreateOnce()
    {
        $this->runner( array( 'ok' => true, 'locked' => false, 'users_confirmed' => 0, 'scheduled' => 1, 'sends' => 2, 'items' => 40 ) );
        $result = CjwNewsletterQueueCreateHandler::create( 'send_form' );
        $this->assertSame( array( 'queue' ), $this->calls );
        $this->assertSame( 'done', $result['outcome'] );
        $this->assertSame( 40, $result['data']['items'] );
        $this->assertSame( 2, $result['data']['sends'] );
    }

    public function testAHeldLockDefers()
    {
        $this->runner( array( 'ok' => false, 'locked' => true ) );
        $result = CjwNewsletterQueueCreateHandler::create( 'series' );
        $this->assertSame( 'defer', $result['outcome'] );
        $this->assertSame( 30, $result['seconds'] );
    }

    public function testAFailedRunIsRetryable()
    {
        $this->runner( array( 'ok' => false, 'locked' => false, 'errors' => array( 'database gone', 'second' ) ) );
        try
        {
            CjwNewsletterQueueCreateHandler::create( 'schedule' );
            $this->fail( 'no exception' );
        }
        catch ( RuntimeException $e )
        {
            $this->assertNotInstanceOf( 'expQueuePermanentException', $e );
            $this->assertSame( 'database gone', $e->getMessage() );
        }
    }

    public function testPayloadIsValidated()
    {
        $handler = new CjwNewsletterQueueCreateHandler();
        $this->assertNull( $handler->validate( array( 'reason' => 'send_form' ) ) );
        $this->assertNotNull( $handler->validate( array( 'reason' => 'send_form', 'email' => 'x@example.invalid' ) ) );
    }
}
