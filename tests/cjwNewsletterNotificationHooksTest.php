<?php
/**
 * The send-finished notification: who gets it, the filters, the counts, the report link. No kernel, no database:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterNotificationHooksTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotifications.php';
require_once dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotificationtexts.php';
require_once dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotificationhooks.php';
require_once dirname( __DIR__ ) . '/classes/deliverability/cjwnewslettereditorrecipients.php';

class cjwNewsletterNotificationFakeSend
{
    public $values;

    public function __construct( array $values )
    {
        $this->values = $values + array( 'id' => 40, 'channel' => 'email', 'series_step_id' => 0, 'creator_id' => 1,
            'edition_contentobject_id' => 300, 'list_contentobject_id' => 200,
            'send_items_statistic' => array( 'items_count' => 12, 'items_send' => 9, 'items_not_send' => 0, 'items_abort' => 3 ) );
    }

    public function attribute( $name )
    {
        return $this->values[$name];
    }
}

class cjwNewsletterNotificationHooksTest extends TestCase
{
    private $calls = array();
    private $logged = array();

    protected function setUp(): void
    {
        CjwNewsletterNotifications::reset();
        $this->calls = array();
        $this->logged = array();
        CjwNewsletterNotifications::$available = true;
        CjwNewsletterNotifications::$anonymousId = 10;
        CjwNewsletterNotifications::$channels = function ( $type ) { return array( 'system' ); };
        CjwNewsletterNotifications::$log = function ( $line ) { $this->logged[] = $line; };
        CjwNewsletterNotifications::$sender = function ( $type, $recipients, $data, $options ) {
            $this->calls[] = array( $type, $recipients, $data, $options );
            return array( 'empty' => false, 'skipped' => array() );
        };
        $this->setUsers( array( 1 => true, 2 => true, 4 => false, 10 => true ), array( 'send' => array( 1, 2, 4, 10 ), 'statistics' => array( 1 ) ) );
    }

    protected function tearDown(): void
    {
        CjwNewsletterNotifications::reset();
        CjwNewsletterEditorRecipients::$lookup = null;
    }

    private function setUsers( array $users, array $policies )
    {
        CjwNewsletterEditorRecipients::$lookup = array(
            'user' => function ( $id ) use ( $users ) { return array_key_exists( $id, $users ) ? $users[$id] : null; },
            'policy' => function ( $id, $fn ) use ( $policies ) { return isset( $policies[$fn] ) && in_array( $id, $policies[$fn], true ); },
            'members' => function ( $groupId ) { return array(); },
            'anonymous' => function () { return 10; },
        );
    }

    public function testEditorFinishingASendGetsOneNotificationWithCounts()
    {
        CjwNewsletterNotificationHooks::sendFinished( new cjwNewsletterNotificationFakeSend( array() ), null );
        $this->assertCount( 1, $this->calls );
        list( $type, $recipients, $data, $options ) = $this->calls[0];
        $this->assertSame( 'newsletter.send_finished', $type );
        $this->assertSame( array( 1 ), $recipients );
        $this->assertSame( array( 'send_id' => 40, 'edition_id' => 300, 'list_id' => 200, 'sent' => 9, 'failed' => 3, 'report_link' => true ), $data );
        $this->assertSame( 'send:40', $options['reference'] );
        $this->assertSame( 300, $options['contentObjectId'] );
        $this->assertSame( 'send_finished:40', $options['eventKey'] );
        $this->assertSame( 0, $options['actorId'], 'the maker is the recipient and must not be dropped as actor' );
        $this->assertSame( array(), $this->logged );
    }

    public function testReportLinkOnlyWithStatisticsPolicy()
    {
        CjwNewsletterNotificationHooks::sendFinished( new cjwNewsletterNotificationFakeSend( array( 'creator_id' => 2 ) ), null );
        $this->assertCount( 1, $this->calls );
        $this->assertSame( array( 2 ), $this->calls[0][1] );
        $this->assertFalse( $this->calls[0][2]['report_link'] );
        $this->assertSame( 9, $this->calls[0][2]['sent'] );
        $this->assertSame( 3, $this->calls[0][2]['failed'] );
    }

    public function testSeriesStepNotifiesNobody()
    {
        CjwNewsletterNotificationHooks::sendFinished( new cjwNewsletterNotificationFakeSend( array( 'series_step_id' => 7 ) ), null );
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array(), $this->logged );
    }

    public function testOtherChannelNotifiesNobody()
    {
        CjwNewsletterNotificationHooks::sendFinished( new cjwNewsletterNotificationFakeSend( array( 'channel' => 'sms' ) ), null );
        $this->assertSame( array(), $this->calls );
    }

    public function testEmptyChannelCountsAsEmail()
    {
        CjwNewsletterNotificationHooks::sendFinished( new cjwNewsletterNotificationFakeSend( array( 'channel' => '' ) ), null );
        $this->assertCount( 1, $this->calls );
    }

    public function testDisabledOrAnonymousCreatorNotifiesNobodyAndLogs()
    {
        foreach ( array( 4, 10, 0, 99 ) as $creator )
        {
            $this->logged = array();
            CjwNewsletterNotificationHooks::sendFinished( new cjwNewsletterNotificationFakeSend( array( 'creator_id' => $creator ) ), null );
            $this->assertSame( array( 'notifications: no recipient for send_finished of send 40' ), $this->logged );
        }
        $this->assertSame( array(), $this->calls );
    }

    public function testNotificationsSwitchedOffDoesNothing()
    {
        CjwNewsletterNotifications::$available = false;
        CjwNewsletterNotificationHooks::sendFinished( new cjwNewsletterNotificationFakeSend( array() ), null );
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array(), $this->logged );
    }

    public function testSwitchSettingDisabledDoesNothing()
    {
        CjwNewsletterNotifications::$available = null;
        CjwNewsletterNotifications::$settings = array( 'Notifications' => 'disabled' );
        CjwNewsletterNotificationHooks::sendFinished( new cjwNewsletterNotificationFakeSend( array() ), null );
        $this->assertSame( array(), $this->calls );
    }

    public function testFailingServiceDoesNotReachTheRunner()
    {
        CjwNewsletterNotifications::$sender = function () { throw new RuntimeException( 'boom' ); };
        CjwNewsletterNotificationHooks::sendFinished( new cjwNewsletterNotificationFakeSend( array() ), null );
        $this->assertNotEmpty( $this->logged );
        $this->assertStringNotContainsString( 'boom', implode( "\n", $this->logged ) );
    }

    public function testSendObjectThatThrowsDoesNotReachTheRunner()
    {
        $send = new class( array() ) extends cjwNewsletterNotificationFakeSend
        {
            public function attribute( $name )
            {
                throw new RuntimeException( 'broken' );
            }
        };
        CjwNewsletterNotificationHooks::sendFinished( $send, null );
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array( 'notifications: send_finished failed: RuntimeException' ), $this->logged );
    }

    private function approval()
    {
        return new cjwNewsletterNotificationFakeSend( array( 'id' => 70, 'edition_contentobject_id' => 300, 'edition_contentobject_version' => 4, 'list_contentobject_id' => 200 ) );
    }

    public function testApprovalNeededNotifiesApproversWithThePolicyExceptTheRequester()
    {
        $this->setUsers( array( 1 => true, 2 => true, 3 => true ), array( 'approve' => array( 1, 3 ) ) );
        $this->assertTrue( CjwNewsletterNotificationHooks::approvalNeeded( $this->approval(), array( 1, 2, 3 ), 1 ) );
        $this->assertCount( 1, $this->calls );
        list( $type, $recipients, $data, $options ) = $this->calls[0];
        $this->assertSame( 'newsletter.approval_needed', $type );
        $this->assertSame( array( 3 ), $recipients );
        $this->assertSame( array( 'approval_id' => 70, 'edition_id' => 300, 'version' => 4, 'list_id' => 200, 'requester_id' => 1 ), $data );
        $this->assertSame( 'approval_needed:70', $options['eventKey'] );
    }

    public function testApprovalNeededReturnsFalseWithoutRecipientsOrService()
    {
        $this->setUsers( array( 1 => true, 2 => true ), array( 'approve' => array() ) );
        $this->assertFalse( CjwNewsletterNotificationHooks::approvalNeeded( $this->approval(), array( 2 ), 1 ) );
        $this->assertSame( array(), $this->calls );

        $this->setUsers( array( 2 => true ), array( 'approve' => array( 2 ) ) );
        CjwNewsletterNotifications::$available = false;
        $this->assertFalse( CjwNewsletterNotificationHooks::approvalNeeded( $this->approval(), array( 2 ), 1 ) );
        $this->assertSame( array(), $this->calls );
    }
}
