<?php
/**
 * The send decision per approval mode is computed without the kernel:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterApprovalModeTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/editorial/cjwnewsletterapprovalmode.php';

class cjwNewsletterApprovalModeTest extends TestCase
{
    private static function wf( $state, $workflow = '', $stage = '' )
    {
        return array( 'state' => $state, 'workflow' => $workflow, 'stage' => $stage );
    }

    public function testModeNoneAlwaysSends()
    {
        foreach ( array( 'none', 'pending', 'rejected' ) as $single )
        {
            $r = CjwNewsletterApprovalMode::decide( 0, $single, self::wf( 'none' ) );
            $this->assertSame( array( 'may_send' => true, 'state' => 'none', 'reason' => '' ), $r );
        }
    }

    public static function singleProvider()
    {
        return array(
            array( 'approved', true, 'approved', '' ),
            array( 'approved_workflow', true, 'approved_workflow', '' ),
            array( 'none', false, 'none', 'not_asked' ),
            array( 'pending', false, 'pending', 'pending' ),
            array( 'rejected', false, 'rejected', 'rejected' ),
        );
    }

    #[DataProvider( 'singleProvider' )]
    public function testSingleStepMode( $single, $may, $state, $reason )
    {
        $r = CjwNewsletterApprovalMode::decide( 1, $single, self::wf( 'approved' ) );
        $this->assertSame( array( 'may_send' => $may, 'state' => $state, 'reason' => $reason ), $r );
    }

    public function testWorkflowApprovedInItsPublishedStage()
    {
        $r = CjwNewsletterApprovalMode::decide( 2, 'none', self::wf( 'approved', 'Review', 'Published' ) );
        $this->assertSame( array( 'may_send' => true, 'state' => 'approved', 'reason' => '' ), $r );
    }

    public function testWorkflowApprovalMarkedInTheHistoryCounts()
    {
        $r = CjwNewsletterApprovalMode::decide( 2, 'approved_workflow', self::wf( 'none' ) );
        $this->assertTrue( $r['may_send'] );
        $this->assertSame( 'approved_workflow', $r['state'] );
    }

    public function testWorkflowModeIgnoresSingleStepApproval()
    {
        $r = CjwNewsletterApprovalMode::decide( 2, 'approved', self::wf( 'none' ) );
        $this->assertFalse( $r['may_send'] );
        $this->assertSame( 'workflow_none', $r['reason'] );
    }

    public static function workflowProvider()
    {
        return array(
            array( 'running', 'workflow_running' ),
            array( 'closed', 'workflow_closed' ),
            array( 'cancelled', 'workflow_cancelled' ),
            array( 'none', 'workflow_none' ),
            array( 'unavailable', 'workflow_unavailable' ),
            array( 'error', 'workflow_error' ),
            array( 'something_new', 'workflow_error' ),
        );
    }

    #[DataProvider( 'workflowProvider' )]
    public function testWorkflowModeNotSendable( $flow, $reason )
    {
        $r = CjwNewsletterApprovalMode::decide( 2, 'none', self::wf( $flow ) );
        $this->assertFalse( $r['may_send'] );
        $this->assertSame( $reason, $r['reason'] );
        $this->assertSame( $reason, $r['state'] );
    }

    public function testMissingWorkflowStateFailsClosed()
    {
        $r = CjwNewsletterApprovalMode::decide( 2, 'none', array() );
        $this->assertFalse( $r['may_send'] );
        $this->assertSame( 'workflow_error', $r['reason'] );
    }

    public function testUnknownModeIsSingleStep()
    {
        $this->assertSame( 1, CjwNewsletterApprovalMode::normalize( 7 ) );
        $this->assertSame( 1, CjwNewsletterApprovalMode::normalize( 'x' ) );
        $this->assertSame( 1, CjwNewsletterApprovalMode::normalize( null ) );
        $this->assertSame( 0, CjwNewsletterApprovalMode::normalize( '0' ) );
        $this->assertSame( 2, CjwNewsletterApprovalMode::normalize( 2 ) );
        $r = CjwNewsletterApprovalMode::decide( 9, 'none', self::wf( 'approved' ) );
        $this->assertFalse( $r['may_send'] );
        $this->assertSame( 'not_asked', $r['reason'] );
    }

    public function testMessageNamesWorkflowAndStage()
    {
        $m = CjwNewsletterApprovalMode::message( 'workflow_running', self::wf( 'running', 'Review', 'Legal check' ) );
        $this->assertStringContainsString( '"Review"', $m );
        $this->assertStringContainsString( '"Legal check"', $m );
        $this->assertStringNotContainsString( '%', $m );
    }

    public function testMessages()
    {
        $this->assertSame( '', CjwNewsletterApprovalMode::message( '', array() ) );
        $this->assertSame( '', CjwNewsletterApprovalMode::message( 'bogus', array() ) );
        $this->assertSame( 'The workflow closed this version without approving it.', CjwNewsletterApprovalMode::message( 'workflow_closed' ) );
        foreach ( array( 'pending', 'rejected', 'not_asked', 'workflow_cancelled', 'workflow_none', 'workflow_unavailable', 'workflow_error' ) as $reason )
        {
            $this->assertNotSame( '', CjwNewsletterApprovalMode::message( $reason ) );
        }
    }

    public static function malformedModeProvider()
    {
        return array( array( '0.5' ), array( '1.0' ), array( ' 1' ), array( '1e0' ), array( '-1' ), array( '3' ), array( '' ), array( null ), array( 1.0 ), array( true ), array( array() ) );
    }

    #[DataProvider( 'malformedModeProvider' )]
    public function testMalformedStoredValueIsSingleStep( $value )
    {
        $this->assertSame( 1, CjwNewsletterApprovalMode::normalize( $value ) );
    }

    public function testExactStoredValuesAreKept()
    {
        $this->assertSame( 0, CjwNewsletterApprovalMode::normalize( '0' ) );
        $this->assertSame( 2, CjwNewsletterApprovalMode::normalize( '2' ) );
        $this->assertSame( 2, CjwNewsletterApprovalMode::normalize( 2 ) );
    }
}
