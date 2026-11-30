<?php
/**
 * A subscription mail that fails for a temporary reason is handed to a queue job, carrying ids only; a permanent
 * failure, a sent mail and a site without queue delivery queue nothing. Kernel-free, with the test queue:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSystemMailHandoffTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures/queue/cjwNewsletterFakeQueue.php';
require_once dirname( __DIR__ ) . '/classes/queue/cjwnewsletterqueuedelivery.php';

class cjwNewsletterSystemMailHandoffTest extends TestCase
{
    /** @var cjwNewsletterFakeQueue */
    private $queue;

    protected function setUp(): void
    {
        CjwNewsletterQueueDelivery::reset();
        CjwNewsletterQueueDelivery::$settings = array( 'QueueDelivery' => 'enabled' );
        CjwNewsletterQueueDelivery::$activeExtensions = array( 'expqueue' );
        CjwNewsletterQueueDelivery::$installed = true;
        CjwNewsletterQueueDelivery::$queue = $this->queue = new cjwNewsletterFakeQueue();
        CjwNewsletterQueueDelivery::$logger = function ( $message ) {};
    }

    protected function tearDown(): void
    {
        CjwNewsletterQueueDelivery::reset();
    }

    public function testTemporaryFailureIsQueuedWithoutTheAddress()
    {
        $result = array( 'send_result' => false, 'send_error' => 'Could not connect to the SMTP server', 'email_receiver' => 'person@example.org' );
        $this->assertTrue( CjwNewsletterQueueDelivery::isTemporaryFailure( $result ) );
        $uuid = CjwNewsletterQueueDelivery::retrySubscriptionMail( 41, 'confirmation', $result );
        $this->assertNotNull( $uuid );
        $jobs = $this->queue->ofType( 'cjw_newsletter.system_mail' );
        $this->assertCount( 1, $jobs );
        $this->assertSame( array( 'newsletter_user_id', 'mail', 'request' ), array_keys( $jobs[0]['payload'] ) );
        $this->assertSame( 41, $jobs[0]['payload']['newsletter_user_id'] );
        $this->assertSame( 'confirmation', $jobs[0]['payload']['mail'] );
        $this->assertSame( 'interactive', $jobs[0]['options']['class'] );
        $this->assertSame( 'cjwnl-mail:41:confirmation:' . $jobs[0]['payload']['request'], $jobs[0]['options']['idempotency_key'] );
        $this->assertStringNotContainsString( '@', json_encode( $jobs[0] ), 'no address in the payload or the options' );
    }

    public function testSoftBounceKindIsTemporary()
    {
        $this->assertTrue( CjwNewsletterQueueDelivery::isTemporaryFailure( array( 'send_result' => false, 'send_error' => 'x', 'bounce_kind' => 'soft' ) ) );
        $this->assertTrue( CjwNewsletterQueueDelivery::isTemporaryFailure( array( 'send_result' => false, 'send_error' => '451 4.7.1 Greylisted, try later' ) ) );
    }

    public function testPermanentFailureIsNotQueued()
    {
        $result = array( 'send_result' => false, 'send_error' => '550 5.1.1 User unknown', 'bounce_kind' => 'hard' );
        $this->assertFalse( CjwNewsletterQueueDelivery::isTemporaryFailure( $result ) );
        $this->assertNull( CjwNewsletterQueueDelivery::retrySubscriptionMail( 41, 'confirmation', $result ) );
        $this->assertCount( 0, $this->queue->enqueued );
    }

    public function testSentOrRefusedByThePreferencesIsNotQueued()
    {
        $this->assertFalse( CjwNewsletterQueueDelivery::isTemporaryFailure( array( 'send_result' => true ) ) );
        $this->assertFalse( CjwNewsletterQueueDelivery::isTemporaryFailure( array( 'send_result' => false, 'blocked' => true, 'send_error' => 'timed out' ) ) );
        $this->assertFalse( CjwNewsletterQueueDelivery::isTemporaryFailure( array( 'send_result' => false, 'send_error' => 'Could not write the mail file' ) ) );
    }

    public function testNotInEffectIsAsBefore()
    {
        CjwNewsletterQueueDelivery::$settings = array( 'QueueDelivery' => 'disabled' );
        $result = array( 'send_result' => false, 'send_error' => 'connection refused' );
        $this->assertNull( CjwNewsletterQueueDelivery::retrySubscriptionMail( 41, 'confirmation', $result ) );
        $this->assertCount( 0, $this->queue->enqueued );
    }

    public function testOnlyTheTwoMails()
    {
        $this->assertNull( CjwNewsletterQueueDelivery::retrySubscriptionMail( 41, 'other', array( 'send_result' => false, 'send_error' => 'connection refused' ) ) );
        $this->assertSame( 'confirmation', CjwNewsletterQueueDelivery::mailOfTemplate( 'design:newsletter/mail/subscription_confirmation.tpl' ) );
        $this->assertSame( 'information', CjwNewsletterQueueDelivery::mailOfTemplate( 'design:newsletter/mail/subscription_information.tpl' ) );
        $this->assertNull( CjwNewsletterQueueDelivery::mailOfTemplate( 'design:newsletter/mail/other.tpl' ) );
    }

    public function testOneJobPerRequestAndMail()
    {
        $result = array( 'send_result' => false, 'send_error' => 'connection refused' );
        CjwNewsletterQueueDelivery::retrySubscriptionMail( 41, 'confirmation', $result );
        CjwNewsletterQueueDelivery::retrySubscriptionMail( 41, 'confirmation', $result );
        $keys = array_column( array_column( $this->queue->enqueued, 'options' ), 'idempotency_key' );
        $this->assertSame( $keys[0], $keys[1], 'the same request asks with the same key' );
    }

    public function testARefusingQueueIsLogged()
    {
        $lines = array();
        CjwNewsletterQueueDelivery::$logger = function ( $message ) use ( &$lines ) { $lines[] = $message; };
        $this->queue->refuse = 'the queue is busy';
        $this->assertNull( CjwNewsletterQueueDelivery::retrySubscriptionMail( 41, 'confirmation', array( 'send_result' => false, 'send_error' => 'connection refused' ) ) );
        $this->assertCount( 1, $lines );
    }
}
