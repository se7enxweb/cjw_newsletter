<?php
/**
 * The queue state of a send in the statistic (design/standard and design/admin4): what the templates get from
 * sendState(), and what the templates do with it. Kernel-free (the data with the test queue, the templates read as
 * files):
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterQueueSendStateTemplateTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures/queue/cjwNewsletterFakeQueue.php';
require_once dirname( __DIR__ ) . '/classes/queue/cjwnewsletterqueuedelivery.php';

class cjwNewsletterQueueSendStateTemplateTest extends TestCase
{
    const PART = 'templates/newsletter/queue/send_state.tpl';

    protected function tearDown(): void
    {
        CjwNewsletterQueueDelivery::reset();
    }

    private function send()
    {
        return new cjwNewsletterFakeSend( array( 'id' => 7, 'send_items_statistic' => array(
            'items_count' => 10, 'items_not_send' => 2, 'items_send' => 4, 'items_abort' => 1, 'items_sending' => 2, 'items_unknown' => 1,
            'items_send_in_percent' => 40.0, 'items_bounced' => 0 ) ) );
    }

    private static function template( $design )
    {
        return (string)preg_replace( '/\{\*.*?\*\}/s', '', (string)file_get_contents( dirname( __DIR__ ) . '/design/' . $design . '/' . self::PART ) );
    }

    public function testStateWithTheCron()
    {
        CjwNewsletterQueueDelivery::$settings = array( 'QueueDelivery' => 'disabled' );
        CjwNewsletterQueueDelivery::$retryWaiting = function ( $sendId ) { return 1; };
        $state = CjwNewsletterQueueDelivery::sendState( $this->send() );
        $this->assertSame( 'cron', $state['mode'] );
        $this->assertNull( $state['job'] );
        $this->assertSame( array( 'sending' => 2, 'sent' => 4, 'retry' => 1, 'closed' => 1, 'unknown' => 1, 'new' => 1 ), $state['counts'] );
    }

    public function testStateWithTheQueue()
    {
        CjwNewsletterQueueDelivery::$settings = array( 'QueueDelivery' => 'enabled' );
        CjwNewsletterQueueDelivery::$activeExtensions = array( 'expqueue' );
        CjwNewsletterQueueDelivery::$installed = true;
        CjwNewsletterQueueDelivery::$queue = $queue = new cjwNewsletterFakeQueue();
        CjwNewsletterQueueDelivery::$retryWaiting = function ( $sendId ) { return 0; };
        $queue->jobs[] = array( 'uuid' => '00000000-0000-4000-8000-000000000001', 'type' => 'cjw_newsletter.deliver_send', 'state' => 'retry',
                                'external_ref' => 'cjw_newsletter:send:7', 'not_before' => 1764500000, 'attempts' => 2, 'max_attempts' => 5,
                                'last_error' => "the database went away\n#0 trace" );
        $state = CjwNewsletterQueueDelivery::sendState( $this->send() );
        $this->assertSame( 'queue', $state['mode'] );
        $this->assertSame( 'retry', $state['job']['state'] );
        $this->assertSame( 1764500000, $state['job']['not_before'] );
        $this->assertSame( 'the database went away', $state['job']['last_error'], 'the first line only' );
        $this->assertSame( '00000000-0000-4000-8000-000000000001', $state['job']['uuid'] );
    }

    public function testBothDesignsHaveThePartAndIncludeIt()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $this->assertFileExists( dirname( __DIR__ ) . '/design/' . $design . '/' . self::PART );
            $statistic = (string)file_get_contents( dirname( __DIR__ ) . '/design/' . $design . '/templates/cjw_newsletter_edition_send_statistic.tpl' );
            $this->assertStringContainsString( "design:newsletter/queue/send_state.tpl", $statistic, $design );
        }
    }

    public function testCronModeSaysSo()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $source = self::template( $design );
            $this->assertStringContainsString( "'Delivered by the cron'|i18n(", $source, $design );
            $this->assertMatchesRegularExpression( "/state\.mode\|eq\(\s*'cron'\s*\)/", $source, $design );
        }
    }

    public function testJobLinkOnlyForUsersWhoMayViewTheQueue()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $source = self::template( $design );
            $this->assertSame( 1, preg_match_all( '#expqueue/job/#', $source ), $design );
            $check = strpos( $source, "fetch( 'user', 'has_access_to', hash( 'module', 'expqueue', 'function', 'view' ) )" );
            $this->assertNotFalse( $check, $design );
            $this->assertMatchesRegularExpression( '#\{if \$may_view_queue\}[^{]*<a[^>]+expqueue/job/#', $source, $design );
        }
    }

    public function testUnknownItemsArePostedToTheView()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $source = self::template( $design );
            $this->assertMatchesRegularExpression( '#<form[^>]+method="post"[^>]+newsletter/send_unknown/#', $source, $design );
            $this->assertStringContainsString( 'name="UnknownAction" value="resend"', $source, $design );
            $this->assertStringContainsString( 'name="UnknownAction" value="close"', $source, $design );
            $this->assertStringContainsString( 'state.counts.unknown|gt( 0 )', $source, $design );
        }
    }

    public function testAdmin4UsesOnlySharedComponents()
    {
        $source = self::template( 'admin4' );
        $this->assertDoesNotMatchRegularExpression( '/<style\b/i', $source );
        $this->assertDoesNotMatchRegularExpression( '/(?<![\w.\-])style\s*=/i', $source );
        preg_match_all( '/class="([^"]+)"/', $source, $m );
        $this->assertNotEmpty( $m[1] );
        foreach ( $m[1] as $classes )
            foreach ( preg_split( '/\s+/', trim( preg_replace( '/\{[^}]*\}/', '', $classes ) ) ) as $class )
                if ( $class !== '' )
                    $this->assertMatchesRegularExpression( '/^(a4-[a-z0-9-]+|is-[a-z]+)$/', $class, 'class ' . $class );
    }

    public function testTheViewIsRegisteredWithTheSendPolicy()
    {
        $module = (string)file_get_contents( dirname( __DIR__ ) . '/modules/newsletter/module.php' );
        $this->assertMatchesRegularExpression( "/\\\$ViewList\['send_unknown'\] = array\(\s*'script' => 'send_unknown.php',\s*'functions' => array\( 'send' \)/", $module );
        $this->assertFileExists( dirname( __DIR__ ) . '/modules/newsletter/send_unknown.php' );
        $view = (string)file_get_contents( dirname( __DIR__ ) . '/classes/runnable/views/newsletter/send_unknown.php' );
        $this->assertStringContainsString( "isPostRequest", $view, 'POST only' );
        $this->assertStringContainsString( 'CjwNewsletterDeliverability::resolveUnknown(', $view );
    }
}
