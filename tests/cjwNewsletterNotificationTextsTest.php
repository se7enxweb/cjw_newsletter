<?php
/**
 * The notification texts of the five newsletter events: internal (bell, browser, e-mail) and outward (one short
 * line without names). No kernel, no database:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterNotificationTextsTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotificationtexts.php';
require_once dirname( __DIR__, 3 ) . '/kernel/classes/usernotification/expusernotificationfeed.php';

class cjwNewsletterNotificationTextsTest extends TestCase
{
    private $tr;

    protected function setUp(): void
    {
        $this->tr = function ( $source, $params = array() ) { return strtr( $source, $params ); };
    }

    private static function samples()
    {
        return array(
            'newsletter.send_finished' => array( 'send_id' => 42, 'edition_id' => 7, 'list_id' => 3, 'sent' => 4980,
                'failed' => 20, 'report_link' => true ),
            'newsletter.send_report' => array( 'send_id' => 42, 'edition_id' => 7, 'list_id' => 3, 'sent' => 5000,
                'delivered' => 4900, 'bounced' => 80, 'unique_opens' => 1200, 'unique_clicks' => 300,
                'unsubscribes' => 5, 'tracking_mode' => 2 ),
            'newsletter.send_paused' => array( 'send_id' => 42, 'edition_id' => 7, 'list_id' => 3, 'kind' => 'hard',
                'rate' => 6.5, 'threshold' => 5, 'sent' => 800, 'events' => 52 ),
            'newsletter.send_resumed' => array( 'send_id' => 42, 'edition_id' => 7, 'list_id' => 3, 'by_console' => false ),
            'newsletter.approval_needed' => array( 'approval_id' => 11, 'edition_id' => 7, 'version' => 2, 'list_id' => 3,
                'requester_id' => 987654 ),
        );
    }

    private static function names()
    {
        return array( 'edition' => 'Autumn issue', 'list' => 'Customers', 'requester' => 'Pat Example' );
    }

    private static function links()
    {
        return array(
            'newsletter.send_finished' => '/newsletter/report/42',
            'newsletter.send_report' => '/newsletter/report/42',
            'newsletter.send_paused' => '/newsletter/throttle',
            'newsletter.send_resumed' => '/newsletter/throttle',
            'newsletter.approval_needed' => '/newsletter/approval/7/2',
        );
    }

    public function testInternalNamesEditionAndListAndLinks()
    {
        $links = self::links();
        foreach ( self::samples() as $type => $data )
        {
            $r = CjwNewsletterNotificationTexts::internal( $type, $data, self::names(), $this->tr );
            $this->assertFalse( $r['deleted'], $type );
            $this->assertSame( $links[$type], $r['link'], $type );
            $this->assertNotSame( '', $r['title'], $type );
            $this->assertStringContainsString( 'Autumn issue', $r['title'] . ' ' . $r['text'], $type );
            $this->assertStringContainsString( 'Customers', $r['text'], $type );
            $this->assertSame( 0, preg_match( '/%[a-z]/', $r['title'] . $r['text'] ), $type );
        }
    }

    public function testInternalCountsAreFixedFormat()
    {
        $samples = self::samples();
        $r = CjwNewsletterNotificationTexts::internal( 'newsletter.send_finished', $samples['newsletter.send_finished'],
            self::names(), $this->tr );
        $this->assertStringContainsString( '4980 sent', $r['text'] );
        $this->assertStringContainsString( '20 failed', $r['text'] );
        $this->assertSame( 0, preg_match( '/[0-9],[0-9]/', $r['text'] ) );
    }

    public function testApprovalNamesRequesterOnlyInternally()
    {
        $samples = self::samples();
        $r = CjwNewsletterNotificationTexts::internal( 'newsletter.approval_needed', $samples['newsletter.approval_needed'],
            self::names(), $this->tr );
        $this->assertStringContainsString( 'Pat Example', $r['text'] );
        $r = CjwNewsletterNotificationTexts::internal( 'newsletter.approval_needed', $samples['newsletter.approval_needed'],
            array( 'edition' => 'Autumn issue', 'list' => 'Customers' ), $this->tr );
        $this->assertStringNotContainsString( '987654', $r['text'] );
    }

    public function testFinishedWithoutReportLinkHasNoLink()
    {
        $data = self::samples();
        $data = $data['newsletter.send_finished'];
        $data['report_link'] = false;
        $r = CjwNewsletterNotificationTexts::internal( 'newsletter.send_finished', $data, self::names(), $this->tr );
        $this->assertSame( '', $r['link'] );
        $this->assertFalse( $r['deleted'] );
        $this->assertStringContainsString( '4980 sent', $r['text'] );
    }

    public function testDeletedContent()
    {
        foreach ( array( array( 'edition' => null, 'list' => 'Customers' ), array( 'deleted' => true ) ) as $names )
        {
            foreach ( self::samples() as $type => $data )
            {
                $r = CjwNewsletterNotificationTexts::internal( $type, $data, $names, $this->tr );
                $this->assertTrue( $r['deleted'], $type );
                $this->assertSame( '', $r['link'], $type );
                $this->assertSame( 'The newsletter content of this notification was deleted.', $r['text'], $type );
                $this->assertNotSame( '', $r['title'], $type );
            }
        }
    }

    public function testMissingKeysAreTolerated()
    {
        foreach ( array_keys( self::samples() ) as $type )
        {
            $r = CjwNewsletterNotificationTexts::internal( $type, array(), array(), $this->tr );
            $this->assertIsString( $r['text'], $type );
            $this->assertFalse( $r['deleted'], $type );
            $this->assertIsString( CjwNewsletterNotificationTexts::outward( $type, array(), '', $this->tr ), $type );
        }
    }

    public function testUnknownType()
    {
        $r = CjwNewsletterNotificationTexts::internal( 'newsletter.nope', array( 'send_id' => 1 ), self::names(), $this->tr );
        $this->assertFalse( $r['deleted'] );
        $this->assertSame( '', $r['link'] );
        $this->assertNotSame( '', $r['title'] );
        $this->assertSame( '', CjwNewsletterNotificationTexts::outward( 'newsletter.nope', array(), 'https://admin.example.org', $this->tr ) );
    }

    public function testOutwardLeaksNothingAdversarial()
    {
        $extra = array( 'title' => 'Secret title', 'comment' => 'Secret comment', 'email' => 'a@example.org',
            'name' => 'Secret name', 'edition' => 'Secret edition' );
        foreach ( self::samples() as $type => $data )
        {
            $line = CjwNewsletterNotificationTexts::outward( $type, $data + $extra, 'https://admin.example.org', $this->tr );
            $this->assertNotSame( '', $line, $type );
            $this->assertStringNotContainsString( '@', $line, $type );
            foreach ( $extra as $v )
                $this->assertStringNotContainsString( $v, $line, $type );
            $this->assertStringNotContainsString( '987654', $line, $type );
            $this->assertStringNotContainsString( "\n", $line, $type );
        }
    }

    public function testOutwardHostileKindAndNumbersAreNeutralised()
    {
        $data = self::samples();
        $data = $data['newsletter.send_paused'];
        $data['kind'] = "x@example.org\nSecret";
        $data['sent'] = 'a@example.org';
        $line = CjwNewsletterNotificationTexts::outward( 'newsletter.send_paused', $data, '', $this->tr );
        $this->assertStringNotContainsString( '@', $line );
        $this->assertStringNotContainsString( 'Secret', $line );
    }

    public function testOutwardLinks()
    {
        $links = self::links();
        foreach ( self::samples() as $type => $data )
        {
            $with = CjwNewsletterNotificationTexts::outward( $type, $data, 'https://admin.example.org', $this->tr );
            $this->assertStringEndsWith( ' https://admin.example.org' . $links[$type], $with, $type );
            $without = CjwNewsletterNotificationTexts::outward( $type, $data, '', $this->tr );
            $this->assertStringNotContainsString( 'http', $without, $type );
            $this->assertStringNotContainsString( $links[$type], $without, $type );
            $this->assertStringEndsWith( '.', $without, $type );
        }
    }

    public function testOutwardFinishedExampleAndReportLinkSwitch()
    {
        $samples = self::samples();
        $data = $samples['newsletter.send_finished'];
        $this->assertSame( 'Newsletter send 42 finished: 4980 sent, 20 failed. https://admin.example.org/newsletter/report/42',
            CjwNewsletterNotificationTexts::outward( 'newsletter.send_finished', $data, 'https://admin.example.org', $this->tr ) );
        $data['report_link'] = false;
        $this->assertSame( 'Newsletter send 42 finished: 4980 sent, 20 failed.',
            CjwNewsletterNotificationTexts::outward( 'newsletter.send_finished', $data, 'https://admin.example.org/', $this->tr ) );
    }

    public function testPausedKindLabelsInternalAndWhitelistOutward()
    {
        $samples = self::samples();
        $data = $samples['newsletter.send_paused'];
        $r = CjwNewsletterNotificationTexts::internal( 'newsletter.send_paused', $data, self::names(), $this->tr );
        $this->assertStringContainsString( 'hard bounce rate 6.5%', $r['text'] );
        $data['kind'] = 'complaint';
        $r = CjwNewsletterNotificationTexts::internal( 'newsletter.send_paused', $data, self::names(), $this->tr );
        $this->assertStringContainsString( 'complaint rate 6.5%', $r['text'] );
        $this->assertStringContainsString( 'complaint rate 6.5%', CjwNewsletterNotificationTexts::outward( 'newsletter.send_paused', $data, '', $this->tr ) );
        foreach ( array( "hard\n", 'anna', 'Hard', 'bounce', '' ) as $kind )
        {
            $data['kind'] = $kind;
            $line = CjwNewsletterNotificationTexts::outward( 'newsletter.send_paused', $data, '', $this->tr );
            $this->assertStringNotContainsString( 'hard', $line, var_export( $kind, true ) );
            $this->assertStringNotContainsString( 'anna', $line );
            $this->assertStringNotContainsString( 'Hard', $line );
            $this->assertStringNotContainsString( "\n", $line );
            $text = CjwNewsletterNotificationTexts::internal( 'newsletter.send_paused', $data, self::names(), $this->tr );
            $this->assertStringNotContainsString( 'anna', $text['text'] );
            $this->assertStringNotContainsString( "\n", $text['text'] );
        }
        $data['kind'] = 'hard';
        $this->assertStringContainsString( 'hard rate', CjwNewsletterNotificationTexts::outward( 'newsletter.send_paused', $data, '', $this->tr ) );
    }

    public function testTrackingModeOnlyTwoShowsOpensAndClicks()
    {
        $samples = self::samples();
        $data = $samples['newsletter.send_report'];
        foreach ( array( 0, 1, 2 ) as $mode )
        {
            $data['tracking_mode'] = $mode;
            $r = CjwNewsletterNotificationTexts::internal( 'newsletter.send_report', $data, self::names(), $this->tr );
            if ( $mode === 2 )
                $this->assertStringContainsString( '1200 unique opens, 300 unique clicks', $r['text'] );
            else
                $this->assertStringNotContainsString( 'unique opens', $r['text'], "mode $mode" );
        }
    }

    public function testResumedByConsoleVariant()
    {
        $samples = self::samples();
        $data = $samples['newsletter.send_resumed'];
        $r = CjwNewsletterNotificationTexts::internal( 'newsletter.send_resumed', $data, self::names(), $this->tr );
        $this->assertStringNotContainsString( 'console', $r['text'] );
        $data['by_console'] = true;
        $r = CjwNewsletterNotificationTexts::internal( 'newsletter.send_resumed', $data, self::names(), $this->tr );
        $this->assertStringContainsString( 'resumed from the console', $r['text'] );
    }

    public function testApprovalWithoutRequesterNameHasNoRequestedBy()
    {
        $samples = self::samples();
        foreach ( array( array(), array( 'requester' => '' ), array( 'requester' => '  ' ) ) as $extra )
        {
            $r = CjwNewsletterNotificationTexts::internal( 'newsletter.approval_needed', $samples['newsletter.approval_needed'],
                array( 'edition' => 'Autumn issue', 'list' => 'Customers' ) + $extra, $this->tr );
            $this->assertStringNotContainsString( 'requested by', $r['text'] );
        }
    }

    public function testReportLinkMustBeExactlyTrue()
    {
        $samples = self::samples();
        $data = $samples['newsletter.send_finished'];
        foreach ( array( 1, '1', 'yes', null ) as $value )
        {
            $data['report_link'] = $value;
            $this->assertSame( '', CjwNewsletterNotificationTexts::internal( 'newsletter.send_finished', $data, self::names(), $this->tr )['link'] );
        }
    }

    public function testOutwardHostileValuesInReadKeys()
    {
        $hostile = "42\nanna@x";
        foreach ( self::samples() as $type => $data )
        {
            foreach ( array_keys( $data ) as $key )
            {
                $d = $data;
                $d[$key] = $hostile;
                $line = CjwNewsletterNotificationTexts::outward( $type, $d, 'https://admin.example.org', $this->tr );
                $this->assertStringNotContainsString( '@', $line, "$type $key" );
                $this->assertStringNotContainsString( "\n", $line, "$type $key" );
                $this->assertStringNotContainsString( 'anna', $line, "$type $key" );
                $d[$key] = '1e3 x';
                $line = CjwNewsletterNotificationTexts::outward( $type, $d, '', $this->tr );
                $this->assertStringNotContainsString( '1e3', $line, "$type $key" );
                $this->assertStringNotContainsString( '@', $line, "$type $key" );
            }
        }
    }

    public function testTranslationFilesCarryEveryString()
    {
        $source = file_get_contents( dirname( __DIR__ ) . '/classes/notifications/cjwnewsletternotificationtexts.php' );
        preg_match_all( "/call_user_func\( *\\\$tr, *'((?:[^'\\\\]|\\\\.)*)'/", $source, $m );
        preg_match_all( "/self::tr\( *\\\$tr, *'((?:[^'\\\\]|\\\\.)*)'/", $source, $m2 );
        preg_match_all( "/return '((?:[^'\\\\]|\\\\.)*%edition)'/", $source, $m3 );
        $strings = array_unique( array_map( 'stripslashes', array_merge( $m[1], $m2[1], $m3[1] ) ) );
        $this->assertGreaterThan( 10, count( $strings ) );
        foreach ( array( 'ger-DE', 'untranslated' ) as $dir )
        {
            $file = dirname( __DIR__ ) . '/translations/' . $dir . '/translation.ts';
            $xml = simplexml_load_file( $file );
            $this->assertNotFalse( $xml, $dir );
            $found = array();
            foreach ( $xml->context as $context )
            {
                if ( (string)$context->name !== 'cjw_newsletter/notifications' )
                    continue;
                foreach ( $context->message as $message )
                    $found[(string)$message->source] = (string)$message->translation;
            }
            foreach ( $strings as $s )
            {
                $this->assertArrayHasKey( $s, $found, "$dir: $s" );
                if ( $dir === 'ger-DE' )
                    $this->assertNotSame( '', $found[$s], "$dir: $s" );
            }
        }
    }

    /**
     * The bell, the list and the mail keep a link only when expUserNotificationFeed::localURL() accepts it: a path that
     * starts with one "/". Without it every newsletter notification lost its link.
     */
    public function testEveryLinkIsALocalUrlOfTheFeed()
    {
        foreach ( self::samples() as $type => $data )
        {
            $r = CjwNewsletterNotificationTexts::internal( $type, $data, array(), $this->tr );
            $this->assertNotSame( '', $r['link'], $type );
            $this->assertSame( $r['link'], expUserNotificationFeed::localURL( $r['link'] ), $type );
        }
    }
}
