<?php
/**
 * The registration of the five notification types: the INI file of the package, the renderer classes it names, the
 * extension-point block and the outward guard. No kernel, no database:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterNotificationRegistrationTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotificationoutwardguard.php';

class cjwNewsletterNotificationRegistrationTest extends TestCase
{
    private static $types = array(
        'newsletter.send_finished' => 'CjwNewsletterSendFinishedNotification',
        'newsletter.send_report' => 'CjwNewsletterSendReportNotification',
        'newsletter.send_paused' => 'CjwNewsletterSendPausedNotification',
        'newsletter.send_resumed' => 'CjwNewsletterSendResumedNotification',
        'newsletter.approval_needed' => 'CjwNewsletterApprovalNeededNotification',
    );

    protected function tearDown(): void
    {
        CjwNewsletterNotificationOutwardGuard::$settings = null;
    }

    private static function ini( $file )
    {
        $text = file_get_contents( dirname( __DIR__ ) . '/settings/' . $file );
        $text = preg_replace( '/^<\?php \/\*[^\n]*\n/', '', $text );
        $text = preg_replace( '/\*\/\s*\?>\s*$/', '', $text );
        // A small reader of its own: parse_ini_string() takes the semicolon of "system;email" as a comment.
        $ini = array();
        $group = '';
        foreach ( preg_split( '/\R/', $text ) as $line )
        {
            $line = trim( $line );
            if ( $line === '' || $line[0] === '#' )
                continue;
            if ( preg_match( '/^\[(.+)\]$/', $line, $m ) )
                $group = $m[1];
            else if ( preg_match( '/^([^=\[]+)\[([^\]]*)\]=(.*)$/', $line, $m ) )
            {
                if ( $m[2] === '' )
                    $ini[$group][$m[1]][] = $m[3];
                else
                    $ini[$group][$m[1]][$m[2]] = $m[3];
            }
            else if ( strpos( $line, '=' ) !== false )
            {
                list( $key, $value ) = explode( '=', $line, 2 );
                $ini[$group][$key] = $value;
            }
        }
        self::assertNotEmpty( $ini, "$file parses" );
        return $ini;
    }

    public function testTheIniNamesTheFiveTypes()
    {
        $ini = self::ini( 'usernotification.ini.append.php' );
        $this->assertEqualsCanonicalizing( array_keys( self::$types ), $ini['Types']['List'] );
    }

    public function testEveryTypeHasARendererFile()
    {
        $ini = self::ini( 'usernotification.ini.append.php' );
        foreach ( self::$types as $type => $class )
        {
            $this->assertSame( $class, $ini["Type_$type"]['Class'], $type );
            $file = dirname( __DIR__ ) . '/classes/notifications/' . strtolower( $class ) . '.php';
            $this->assertFileExists( $file );
            $this->assertStringContainsString( "class $class ", file_get_contents( $file ) );
        }
    }

    public function testDefaultsAreSystemAndEmailWithoutAnOutwardChannel()
    {
        $ini = self::ini( 'usernotification.ini.append.php' );
        foreach ( array_keys( self::$types ) as $type )
        {
            $this->assertSame( 'system;email', $ini['Subscriptions']['Channels'][$type], $type );
            foreach ( explode( ';', $ini['Subscriptions']['Channels'][$type] ) as $channel )
                $this->assertNotContains( $channel, array( 'chat', 'sms', 'push' ) );
        }
    }

    public function testTheGuardIsRegisteredForTheNewsletterSource()
    {
        $ini = self::ini( 'usernotification.ini.append.php' );
        $this->assertSame( 'CjwNewsletterNotificationOutwardGuard::allows', $ini['Outward']['Guards']['newsletter'] );
    }

    public function testTheExtensionPointBlockExists()
    {
        $text = file_get_contents( dirname( __DIR__ ) . '/settings/cjw_newsletter.ini' );
        $this->assertMatchesRegularExpression( '/^Handlers\[\]=CjwNewsletterNotificationHooks$/m', $text );
        $this->assertMatchesRegularExpression( '/^\[NotificationSettings\]\s*$/m', $text );
        $this->assertMatchesRegularExpression( '/^Notifications=enabled$/m', $text );
        $this->assertMatchesRegularExpression( '/^Outward=disabled$/m', $text );
        $this->assertFileExists( dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotificationhooks.php' );
    }

    public function testTheGuardRefusesWithOutwardDisabled()
    {
        foreach ( array( 'disabled', '', 'yes', 'ENABLED ' ) as $value )
        {
            CjwNewsletterNotificationOutwardGuard::$settings = array( 'Outward' => $value );
            $this->assertFalse( CjwNewsletterNotificationOutwardGuard::allows(), "'$value'" );
        }
        CjwNewsletterNotificationOutwardGuard::$settings = array();
        $this->assertFalse( CjwNewsletterNotificationOutwardGuard::allows(), 'no key' );
    }

    public function testTheGuardAllowsWithOutwardEnabled()
    {
        CjwNewsletterNotificationOutwardGuard::$settings = array( 'Outward' => 'enabled' );
        $this->assertTrue( CjwNewsletterNotificationOutwardGuard::allows() );
    }

    public function testTheGuardNeverThrows()
    {
        CjwNewsletterNotificationOutwardGuard::$settings = function () { throw new RuntimeException( 'x' ); };
        $this->assertFalse( CjwNewsletterNotificationOutwardGuard::allows() );
    }

    public function testEveryTypeHasItsMailCategory()
    {
        $ini = self::ini( 'usernotification.ini.append.php' );
        $expected = array(
            'newsletter.send_paused' => 'newsletter_alerts',
            'newsletter.send_resumed' => 'newsletter_alerts',
            'newsletter.approval_needed' => 'newsletter_alerts',
            'newsletter.send_finished' => 'newsletter_reports',
            'newsletter.send_report' => 'newsletter_reports',
        );
        foreach ( $expected as $type => $category )
            $this->assertSame( $category, $ini["Type_$type"]['MailCategory'], $type );
    }

    public function testTheMailCategoriesExistWithTheirFlags()
    {
        $ini = self::ini( 'mailpreferences.ini.append.php' );
        $this->assertContains( 'newsletter_alerts', $ini['CategorySettings']['Categories'] );
        $this->assertContains( 'newsletter_reports', $ini['CategorySettings']['Categories'] );
        $this->assertSame( 'true', $ini['Category_newsletter_alerts']['Essential'] );
        $this->assertSame( 'false', $ini['Category_newsletter_reports']['Essential'] );
        $this->assertSame( 'true', $ini['Category_newsletter_reports']['DefaultOn'] );
        foreach ( array( 'newsletter_alerts', 'newsletter_reports' ) as $category )
        {
            $this->assertNotSame( '', $ini["Category_$category"]['Name'] );
            $this->assertNotSame( '', $ini["Category_$category"]['Description'] );
        }
    }
}
