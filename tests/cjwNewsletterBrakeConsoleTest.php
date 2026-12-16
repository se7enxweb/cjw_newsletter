<?php
/**
 * The brake console actions: argument parsing and texts. No kernel, no database server:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterBrakeConsoleTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/deliverability/cjwnewsletterbrakeconsole.php';

class cjwNewsletterBrakeConsoleTest extends TestCase
{
    /** @var array[] the resume calls */
    private $resumed = array();

    protected function setUp(): void
    {
        $this->resumed = array();
        CjwNewsletterBrakeConsole::$openPauses = function () {
            return array( array( 'edition_send_id' => 12, 'kind' => 'hard', 'rate_text' => '7.5', 'threshold_text' => '5.0',
                'sent_count' => 200, 'event_count' => 15, 'tripped' => 1796000000 ) );
        };
        CjwNewsletterBrakeConsole::$resumer = function ( $sendId, $note ) {
            $this->resumed[] = array( $sendId, $note );
            return true;
        };
    }

    protected function tearDown(): void
    {
        CjwNewsletterBrakeConsole::$openPauses = null;
        CjwNewsletterBrakeConsole::$resumer = null;
    }

    public function testParseReadsSendNoteAndSwitches()
    {
        $p = CjwNewsletterBrakeConsole::parse( 'resume-send', array( 'send' => '12', 'note' => ' checked ', 'dry-run' => true ) );
        $this->assertSame( 12, $p['send'] );
        $this->assertSame( 'checked', $p['note'] );
        $this->assertTrue( $p['dry'] );
        $this->assertFalse( $p['json'] );
    }

    public function testResumeSendNeedsAValidSend()
    {
        foreach ( array( array(), array( 'send' => 'abc' ), array( 'send' => '0' ), array( 'send' => '-3' ) ) as $options )
        {
            try
            {
                CjwNewsletterBrakeConsole::parse( 'resume-send', $options );
                $this->fail( 'expected an exception' );
            }
            catch ( InvalidArgumentException $e )
            {
                $this->assertStringContainsString( '--send', $e->getMessage() );
            }
        }
    }

    public function testDryRunSaysWhatItWouldDoAndChangesNothing()
    {
        $text = CjwNewsletterBrakeConsole::resumeSend( 12, 'ok', true );
        $this->assertSame( 'Would resume send 12.', $text );
        $this->assertSame( array(), $this->resumed );
    }

    public function testResumePassesTheConsoleNote()
    {
        $this->assertSame( 'Resumed send 12.', CjwNewsletterBrakeConsole::resumeSend( 12, 'checked', false ) );
        $this->assertSame( array( array( 12, 'console checked' ) ), $this->resumed );
        CjwNewsletterBrakeConsole::resumeSend( 12, '', false );
        $this->assertSame( 'console', $this->resumed[1][1] );
    }

    public function testResumeOfASendThatIsNotPausedFailsEvenInADryRun()
    {
        foreach ( array( true, false ) as $dry )
        {
            try
            {
                CjwNewsletterBrakeConsole::resumeSend( 99, '', $dry );
                $this->fail( 'expected an exception' );
            }
            catch ( RuntimeException $e )
            {
                $this->assertStringContainsString( 'not paused', $e->getMessage() );
            }
        }
        $this->assertSame( array(), $this->resumed );
    }

    public function testBrakesListsCountsAndRatesAsTextAndJson()
    {
        $text = CjwNewsletterBrakeConsole::brakes( false );
        $this->assertStringContainsString( 'Send 12: hard 7.5 %', $text );
        $this->assertStringContainsString( '15 of 200 mails', $text );
        $json = json_decode( CjwNewsletterBrakeConsole::brakes( true ), true );
        $this->assertSame( 12, $json[0]['send'] );
        $this->assertSame( 15, $json[0]['events'] );
        $this->assertStringNotContainsString( '@', $text . json_encode( $json ) );
    }

    public function testBrakesWithoutPauses()
    {
        CjwNewsletterBrakeConsole::$openPauses = function () { return array(); };
        $this->assertSame( 'No send is paused by the brake.', CjwNewsletterBrakeConsole::brakes( false ) );
        $this->assertSame( '[]', CjwNewsletterBrakeConsole::brakes( true ) );
    }
}
