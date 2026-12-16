<?php
/**
 * The five renderer adapters against the kernel's notification type interface. They need the kernel service; a
 * kernel without it fails here, it does not skip:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterNotificationRendererTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

if ( !class_exists( 'cjwNewsletterRendererTestNotification', false ) )
{
    class cjwNewsletterRendererTestNotification
    {
        public $data;
        function __construct( array $data ) { $this->data = $data; }
        function dataArray() { return $this->data; }
    }
}

class cjwNewsletterNotificationRendererTest extends TestCase
{
    private static $classes = array(
        'newsletter.send_finished' => 'CjwNewsletterSendFinishedNotification',
        'newsletter.send_report' => 'CjwNewsletterSendReportNotification',
        'newsletter.send_paused' => 'CjwNewsletterSendPausedNotification',
        'newsletter.send_resumed' => 'CjwNewsletterSendResumedNotification',
        'newsletter.approval_needed' => 'CjwNewsletterApprovalNeededNotification',
    );

    protected function setUp(): void
    {
        $this->assertTrue( class_exists( 'expUserNotificationBaseType' ), 'the kernel notification service is required' );
        foreach ( self::$classes as $class )
            $this->assertTrue( class_exists( $class ), "$class autoloads (run ezpgenerateautoloads -e)" );
    }

    private static function data( $type )
    {
        $all = array(
            'newsletter.send_finished' => array( 'send_id' => 42, 'edition_id' => 7, 'list_id' => 3, 'sent' => 4980, 'failed' => 20, 'report_link' => true ),
            'newsletter.send_report' => array( 'send_id' => 42, 'edition_id' => 7, 'list_id' => 3, 'sent' => 5000, 'delivered' => 4900, 'bounced' => 80, 'unsubscribes' => 5 ),
            'newsletter.send_paused' => array( 'send_id' => 42, 'edition_id' => 7, 'list_id' => 3, 'kind' => 'hard', 'rate' => 6.5, 'threshold' => 5, 'sent' => 800, 'events' => 52 ),
            'newsletter.send_resumed' => array( 'send_id' => 42, 'edition_id' => 7, 'list_id' => 3, 'by_console' => false ),
            'newsletter.approval_needed' => array( 'approval_id' => 11, 'edition_id' => 7, 'version' => 2, 'list_id' => 3, 'requester_id' => 55 ),
        );
        return $all[$type];
    }

    private static function view( $state )
    {
        $names = array( 7 => 'Autumn issue', 3 => 'Customers', 55 => 'Pat Example' );
        return new expUserNotificationView( 1,
            function ( $id, $viewer ) use ( $state ) { return $state; },
            function ( $id ) use ( $names ) { return isset( $names[$id] ) ? $names[$id] : null; } );
    }

    public function testEveryRendererImplementsTheKernelInterface()
    {
        foreach ( self::$classes as $class )
        {
            $type = new $class();
            $this->assertInstanceOf( 'expUserNotificationType', $type );
            $this->assertInstanceOf( 'expUserNotificationBaseType', $type );
            $this->assertNotSame( '', $type->label() );
        }
    }

    public function testReadableContentShowsTitlesAndLinks()
    {
        foreach ( self::$classes as $id => $class )
        {
            $type = new $class();
            $n = new cjwNewsletterRendererTestNotification( self::data( $id ) );
            $view = self::view( 'readable' );
            $this->assertStringContainsString( 'Autumn issue', $type->title( $n, $view ), $id );
            $this->assertStringContainsString( 'Customers', $type->text( $n, $view ), $id );
            $this->assertSame( $type->title( $n, $view ), $type->mailSubject( $n, $view ) );
            $this->assertIsString( $type->url( $n, $view ), $id );
        }
        $n = new cjwNewsletterRendererTestNotification( self::data( 'newsletter.approval_needed' ) );
        $this->assertSame( '/newsletter/approval/7/2', ( new CjwNewsletterApprovalNeededNotification() )->url( $n, self::view( 'readable' ) ) );
        $this->assertStringContainsString( 'Pat Example', ( new CjwNewsletterApprovalNeededNotification() )->text( $n, self::view( 'readable' ) ) );
    }

    public function testGoneContentGivesTheDeletedTextAndNoLink()
    {
        foreach ( self::$classes as $id => $class )
        {
            $type = new $class();
            $n = new cjwNewsletterRendererTestNotification( self::data( $id ) );
            $view = self::view( 'gone' );
            $this->assertStringContainsString( 'deleted', $type->text( $n, $view ), $id );
            $this->assertNull( $type->url( $n, $view ), $id );
        }
    }

    public function testHiddenContentShowsNoNameAndNoLink()
    {
        foreach ( self::$classes as $id => $class )
        {
            $type = new $class();
            $n = new cjwNewsletterRendererTestNotification( self::data( $id ) );
            $view = self::view( 'hidden' );
            $this->assertStringNotContainsString( 'Autumn issue', $type->title( $n, $view ), $id );
            $this->assertStringNotContainsString( 'Autumn issue', $type->text( $n, $view ), $id );
            $this->assertNull( $type->url( $n, $view ), $id );
        }
    }

    public function testSendFinishedLinksOnlyWithTheReportFlag()
    {
        $data = self::data( 'newsletter.send_finished' );
        $data['report_link'] = false;
        $type = new CjwNewsletterSendFinishedNotification();
        $this->assertNull( $type->url( new cjwNewsletterRendererTestNotification( $data ), self::view( 'readable' ) ) );
        $data['report_link'] = true;
        $this->assertSame( '/newsletter/report/42', $type->url( new cjwNewsletterRendererTestNotification( $data ), self::view( 'readable' ) ) );
    }

    public function testOutwardTextHasNoNamesAndTheAdminLink()
    {
        foreach ( self::$classes as $id => $class )
        {
            $line = ( new $class() )->outwardText( array( 'type' => $id, 'source' => 'newsletter', 'data' => self::data( $id ),
                'adminUrl' => 'https://admin.example.org', 'recipientCount' => 2 ) );
            $this->assertNotSame( '', $line, $id );
            $this->assertStringNotContainsString( 'Autumn issue', $line );
            $this->assertStringNotContainsString( '@', $line );
            $this->assertStringContainsString( 'https://admin.example.org/', $line, $id );
        }
    }

    public function testBrokenDataDoesNotThrow()
    {
        foreach ( self::$classes as $class )
        {
            $type = new $class();
            $n = new cjwNewsletterRendererTestNotification( array() );
            $view = self::view( 'readable' );
            $this->assertIsString( $type->title( $n, $view ) );
            $this->assertIsString( $type->text( $n, $view ) );
            $this->assertTrue( $type->url( $n, $view ) === null || is_string( $type->url( $n, $view ) ) );
        }
    }
}
