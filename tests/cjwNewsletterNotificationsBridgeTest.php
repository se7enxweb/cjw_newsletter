<?php
/**
 * The bridge to the kernel's user notification service: availability, recipient clean-up, fallback signals. No
 * kernel, no database:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterNotificationsBridgeTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotifications.php';

class cjwNewsletterNotificationsBridgeTest extends TestCase
{
    private $calls = array();
    private $logged = array();

    protected function setUp(): void
    {
        CjwNewsletterNotifications::reset();
        $this->calls = array();
        $this->logged = array();
        CjwNewsletterNotifications::$available = true;
        CjwNewsletterNotifications::$settings = array();
        CjwNewsletterNotifications::$anonymousId = 10;
        CjwNewsletterNotifications::$channels = function ( $type ) { return array( 'system', 'email' ); };
        CjwNewsletterNotifications::$log = function ( $line ) { $this->logged[] = $line; };
        CjwNewsletterNotifications::$sender = function ( $type, $recipients, $data, $options ) {
            $this->calls[] = array( $type, $recipients, $data, $options );
            return array( 'empty' => false, 'skipped' => array() );
        };
    }

    protected function tearDown(): void
    {
        CjwNewsletterNotifications::reset();
    }

    public function testUnavailableReturnsFalseWithoutCallingSender()
    {
        CjwNewsletterNotifications::$available = false;
        $this->assertFalse( CjwNewsletterNotifications::notify( 'newsletter.send_finished', array( 5 ), array() ) );
        $this->assertSame( array(), $this->calls );
    }

    public function testRecipientsAreCleanedAndOptionsSet()
    {
        $ok = CjwNewsletterNotifications::notify( 'newsletter.send_finished', array( 5, '6', 5, 0, -3, 7, 10, 'x' ),
            array( 'k' => 'v' ), 7, array( 'reference' => 'send:1', 'eventKey' => 'e', 'contentObjectId' => 9, 'outward' => true ) );
        $this->assertTrue( $ok );
        $this->assertCount( 1, $this->calls );
        list( $type, $recipients, $data, $options ) = $this->calls[0];
        $this->assertSame( 'newsletter.send_finished', $type );
        $this->assertSame( array( 5, 6 ), array_values( $recipients ) );
        $this->assertSame( array( 'k' => 'v' ), $data );
        $this->assertSame( 'newsletter', $options['source'] );
        $this->assertSame( 7, $options['actorId'] );
        $this->assertSame( 'send:1', $options['reference'] );
        $this->assertSame( 'e', $options['eventKey'] );
        $this->assertSame( 9, $options['contentObjectId'] );
        $this->assertTrue( $options['outward'], 'the kernel switch and the newsletter guard decide, not the bridge' );
    }

    public function testEmptyRecipientListIsHandledWithoutCall()
    {
        $this->assertTrue( CjwNewsletterNotifications::notify( 't.x', array( 7, 0, 10 ), array(), 7 ) );
        $this->assertSame( array(), $this->calls );
    }

    public function testSiteUnsubscribedEverywhereIsHandledWithoutCall()
    {
        CjwNewsletterNotifications::$channels = function ( $type ) { return array(); };
        $this->assertTrue( CjwNewsletterNotifications::notify( 't.x', array( 5 ), array() ) );
        $this->assertSame( array(), $this->calls );
    }

    public function testEmptyResultWithoutReasonIsFailure()
    {
        CjwNewsletterNotifications::$sender = function () { return array( 'empty' => true, 'skipped' => array( 'store_failed' ) ); };
        $this->assertFalse( CjwNewsletterNotifications::notify( 't.x', array( 5 ), array() ) );
        $this->assertSame( array( 'notifications: t.x stored nothing' ), $this->logged );
    }

    public function testEmptyResultWithDuplicateOrActorSkipIsHandled()
    {
        foreach ( array( 'duplicate', 'actor' ) as $reason )
        {
            CjwNewsletterNotifications::$sender = function () use ( $reason ) {
                return array( 'empty' => true, 'skipped' => array( array( 'userId' => 5, 'reason' => $reason ) ) );
            };
            $this->assertTrue( CjwNewsletterNotifications::notify( 't.x', array( 5 ), array() ), $reason );
        }
        $this->assertSame( array(), $this->logged );
    }

    public function testResultObjectIsUnderstood()
    {
        CjwNewsletterNotifications::$sender = function () {
            return new class {
                public function isEmpty() { return true; }
                public function skipped() { return array(); }
            };
        };
        $this->assertFalse( CjwNewsletterNotifications::notify( 't.x', array( 5 ), array() ) );
    }

    public function testThrowableIsLoggedWithoutDetails()
    {
        CjwNewsletterNotifications::$sender = function () { throw new RuntimeException( 'secret@example.invalid 4711' ); };
        $this->assertFalse( CjwNewsletterNotifications::notify( 't.x', array( 4711 ), array() ) );
        $this->assertSame( array( 'notifications: t.x failed: RuntimeException' ), $this->logged );
    }

    public function testSwitchDisabledMakesItUnavailable()
    {
        CjwNewsletterNotifications::$available = null;
        CjwNewsletterNotifications::$settings = array( 'Notifications' => 'disabled' );
        $this->assertFalse( CjwNewsletterNotifications::available( 't.x' ) );
        $this->assertFalse( CjwNewsletterNotifications::notify( 't.x', array( 5 ), array() ) );
        $this->assertSame( array(), $this->calls );
    }

    public function testAvailableSeamAndCache()
    {
        $this->assertTrue( CjwNewsletterNotifications::available( 't.x' ) );
        CjwNewsletterNotifications::$available = false;
        $this->assertFalse( CjwNewsletterNotifications::available( 't.x' ) );

        // Without the seam the kernel classes decide (absent here) and the answer is cached per type.
        CjwNewsletterNotifications::reset();
        CjwNewsletterNotifications::$settings = array();
        $first = CjwNewsletterNotifications::available( 't.y' );
        $this->assertSame( class_exists( 'expUserNotificationService' ) && class_exists( 'expUserNotificationTypeRegistry' )
            && expUserNotificationTypeRegistry::has( 't.y' ), $first );
        CjwNewsletterNotifications::$settings = array( 'Notifications' => 'disabled' );
        $this->assertSame( $first, CjwNewsletterNotifications::available( 't.y' ), 'cached for the request' );
    }
}
