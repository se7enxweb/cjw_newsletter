<?php
/**
 * The job types and resources the newsletter registers with expqueue, the optional dependency in composer.json and
 * the test queue. Reads files only, without a kernel:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterQueueBridgeTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures/queue/cjwNewsletterFakeQueue.php';

class cjwNewsletterQueueBridgeTest extends TestCase
{
    /** @return array group => key => value of an INI file in the Exponential format */
    private static function ini( $file )
    {
        $out = array();
        $group = null;
        foreach ( preg_split( '/\r?\n/', (string)file_get_contents( $file ) ) as $line )
        {
            $line = trim( $line );
            if ( $line === '' || $line[0] === '#' )
                continue;
            if ( preg_match( '/^\[([^\]]+)\]$/', $line, $m ) )
                $out[$group = $m[1]] = isset( $out[$m[1]] ) ? $out[$m[1]] : array();
            elseif ( $group !== null && preg_match( '/^([A-Za-z]+)=(.*)$/', $line, $m ) )
                $out[$group][$m[1]] = $m[2];
        }
        return $out;
    }

    public function testJobTypes()
    {
        $file = dirname( __DIR__ ) . '/settings/expqueue.ini.append.php';
        $this->assertFileExists( $file );
        $this->assertStringStartsWith( '<?php /*', (string)file_get_contents( $file ) );
        $ini = self::ini( $file );
        $types = array( 'cjw_newsletter.queue_create' => array( 'CjwNewsletterQueueCreateHandler', 'editorial', '600' ),
                        'cjw_newsletter.deliver_send' => array( 'CjwNewsletterDeliverSendHandler', 'bulk', '600' ),
                        'cjw_newsletter.system_mail' => array( 'CjwNewsletterSystemMailHandler', 'interactive', '60' ) );
        foreach ( $types as $type => $expect )
        {
            $this->assertArrayHasKey( 'JobType_' . $type, $ini, $type );
            $group = $ini['JobType_' . $type];
            $this->assertSame( $expect[0], $group['Handler'], $type );
            $this->assertSame( $expect[1], $group['Class'], $type );
            $this->assertSame( $expect[2], $group['Timeout'], $type );
            $this->assertSame( '5', $group['MaxAttempts'], $type );
            $this->assertFileExists( dirname( __DIR__ ) . '/classes/queue/' . strtolower( $expect[0] ) . '.php' );
        }
        foreach ( array( 'smtp', 'sendmail', 'file' ) as $transport )
        {
            $group = $ini['QueueResource_cjw_newsletter.' . $transport];
            $this->assertSame( '1', $group['MaxConcurrent'], $transport );
            $this->assertSame( '1', $group['MinConcurrent'], $transport );
            $this->assertSame( 'disabled', $group['Adaptive'], $transport );
        }
    }

    public function testExpqueueIsOnlySuggested()
    {
        $composer = json_decode( (string)file_get_contents( dirname( __DIR__ ) . '/composer.json' ), true );
        $this->assertArrayNotHasKey( 'se7enxweb/expqueue', $composer['require'] );
        $this->assertArrayHasKey( 'se7enxweb/expqueue', $composer['suggest'] );
    }

    public function testTheFakeRecordsWhatIsQueued()
    {
        $queue = new cjwNewsletterFakeQueue();
        $uuid = $queue->enqueue( 'cjw_newsletter.deliver_send', array( 'send_id' => 7 ), array( 'external_ref' => 'cjw_newsletter:send:7' ) );
        $this->assertCount( 1, $queue->enqueued );
        $this->assertSame( $uuid, $queue->activeJobFor( 'cjw_newsletter:send:7' )['uuid'] );
        $this->assertNull( $queue->activeJobFor( 'cjw_newsletter:send:8' ) );
        $queue->jobs[0]['state'] = 'done';
        $this->assertNull( $queue->activeJobFor( 'cjw_newsletter:send:7' ) );
        $this->assertSame( 'done', $queue->lastJobFor( 'cjw_newsletter:send:7' )['state'] );
    }

    public function testTheExpqueueBridgeImplementsTheInterface()
    {
        $source = (string)file_get_contents( dirname( __DIR__ ) . '/classes/queue/cjwnewsletterexpqueue.php' );
        $this->assertMatchesRegularExpression( '/class CjwNewsletterExpQueue implements CjwNewsletterQueue/', $source );
        foreach ( array( 'available', 'enqueue', 'activeJobFor', 'lastJobFor', 'withLock', 'countsByState' ) as $method )
            $this->assertMatchesRegularExpression( '/function ' . $method . '\s*\(/', $source, $method );
    }
}
