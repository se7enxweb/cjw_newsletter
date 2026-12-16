<?php
/**
 * The approval mode of the list form (radio 0, 1, 2) without the kernel or a database:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterWorkflowApprovalFormTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/editorial/cjwnewsletterapprovalmode.php';
require_once dirname( __DIR__ ) . '/classes/editorial/cjwnewsletterworkflowapproval.php';
require_once dirname( __DIR__ ) . '/classes/editorial/cjwnewslettereditorialhooks.php';
require_once dirname( __DIR__ ) . '/classes/editorial/cjwnewslettereditorialfetch.php';

class cjwNewsletterWorkflowApprovalFormTestList
{
    public $data = array();

    public function attribute( $name )
    {
        return isset( $this->data[$name] ) ? $this->data[$name] : null;
    }

    public function setAttribute( $name, $value )
    {
        $this->data[$name] = $value;
    }
}

class cjwNewsletterWorkflowApprovalFormTestHttp
{
    public $post = array();

    public function hasPostVariable( $name )
    {
        return array_key_exists( $name, $this->post );
    }

    public function postVariable( $name )
    {
        return $this->post[$name];
    }
}

class cjwNewsletterWorkflowApprovalFormTestAttribute
{
    public function attribute( $name )
    {
        return 5;
    }
}

class cjwNewsletterWorkflowApprovalFormTest extends TestCase
{
    const BASE = 'ContentObjectAttribute_CjwNewsletterList_';

    protected function tearDown(): void
    {
        CjwNewsletterWorkflowApproval::$available = null;
    }

    private function submit( $stored, $posted, $engine )
    {
        CjwNewsletterWorkflowApproval::$available = $engine;
        $list = new cjwNewsletterWorkflowApprovalFormTestList();
        $list->data['approval_required'] = $stored;
        $http = new cjwNewsletterWorkflowApprovalFormTestHttp();
        $http->post = array( self::BASE . 'EditorialPart_5' => '1', self::BASE . 'ApprovalRequired_5' => $posted );
        // the datatype passes the full prefix and postfix (cjwnewsletterlisttype.php: $prefix, $postfix)
        $errors = CjwNewsletterEditorialHooks::listAttributeInput( $list, $http, self::BASE,
            '_5', new cjwNewsletterWorkflowApprovalFormTestAttribute() );
        return array( $errors, $list->attribute( 'approval_required' ) );
    }

    public function testWorkflowWithoutTheEngineIsRefusedAndTheStoredModeKept()
    {
        list( $errors, $mode ) = $this->submit( 1, '2', false );
        $this->assertCount( 1, $errors );
        $this->assertStringContainsString( 'Workflow approval needs the workflow extension in this siteaccess.', $errors[0] );
        $this->assertSame( 1, $mode );

        list( $errors, $mode ) = $this->submit( 0, '2', false );
        $this->assertCount( 1, $errors );
        $this->assertSame( 0, $mode );
    }

    public function testWorkflowWithTheEngineIsStored()
    {
        list( $errors, $mode ) = $this->submit( 1, '2', true );
        $this->assertSame( array(), $errors );
        $this->assertSame( 2, $mode );
    }

    public function testNoneAndSingleStepAreStoredWithoutTheEngine()
    {
        list( $errors, $mode ) = $this->submit( 2, '0', false );
        $this->assertSame( array(), $errors );
        $this->assertSame( 0, $mode );

        list( $errors, $mode ) = $this->submit( 0, '1', false );
        $this->assertSame( array(), $errors );
        $this->assertSame( 1, $mode );
    }

    public function testGarbageIsReadAsSingleStep()
    {
        foreach ( array( '7', 'abc', '-1', '', '1.5' ) as $posted )
        {
            list( $errors, $mode ) = $this->submit( 0, $posted, false );
            $this->assertSame( array(), $errors, 'posted ' . $posted );
            $this->assertSame( 1, $mode, 'posted ' . $posted );
        }
    }

    public function testBothDesignsOfferThreeRadios()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $source = file_get_contents( dirname( __DIR__ ) . "/design/$design/templates/newsletter/editorial/list_edit_part.tpl" );
            foreach ( array( '0', '1', '2' ) as $value )
            {
                $this->assertMatchesRegularExpression( '/name="\{\$prefix\}ApprovalRequired\{\$postfix\}" value="' . $value . '"/', $source, "$design radio $value" );
            }
            $this->assertStringContainsString( 'workflow_approval_available', $source, $design );
        }
    }

    public function testBothDesignsViewTheWorkflowMode()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $source = file_get_contents( dirname( __DIR__ ) . "/design/$design/templates/newsletter/editorial/list_view_part.tpl" );
            $this->assertStringContainsString( 'workflow', $source, $design );
            $this->assertStringContainsString( 'approval_required', $source, $design );
        }
    }
    private function template( $design, $name )
    {
        return file_get_contents( dirname( __DIR__ ) . "/design/$design/templates/newsletter/editorial/$name.tpl" );
    }

    public function testApprovalStateResultCarriesModeReasonAndMessage()
    {
        $workflow = array( 'state' => 'running', 'workflow' => 'Newsletter release', 'stage' => 'Legal check', 'instance' => 'i1' );
        $decision = CjwNewsletterApprovalMode::decide( 2, 'none', $workflow ) + array( 'workflow' => $workflow );
        $result = CjwNewsletterEditorialFetch::approvalStateResult( 2, $decision, null, 4 );
        $this->assertSame( 2, $result['mode'] );
        $this->assertTrue( $result['required'] );
        $this->assertFalse( $result['may_send'] );
        $this->assertSame( 'workflow_running', $result['state'] );
        $this->assertSame( 'workflow_running', $result['reason'] );
        $this->assertStringContainsString( 'Legal check', $result['message'] );
        $this->assertSame( 4, $result['version'] );
    }

    public function testApprovalStateResultInModeNoneAndSingleStep()
    {
        $none = array( 'state' => 'none', 'workflow' => '', 'stage' => '', 'instance' => '' );
        $decision = CjwNewsletterApprovalMode::decide( 0, 'none', $none ) + array( 'workflow' => $none );
        $result = CjwNewsletterEditorialFetch::approvalStateResult( 0, $decision, null, 1 );
        $this->assertFalse( $result['required'] );
        $this->assertTrue( $result['may_send'] );
        $this->assertSame( '', $result['message'] );

        $decision = CjwNewsletterApprovalMode::decide( 1, 'pending', $none ) + array( 'workflow' => $none );
        $result = CjwNewsletterEditorialFetch::approvalStateResult( 1, $decision, null, 1 );
        $this->assertTrue( $result['required'] );
        $this->assertFalse( $result['may_send'] );
        $this->assertSame( 'pending', $result['state'] );
        $this->assertSame( 'pending', $result['reason'] );
    }

    public function testApprovalStateResultOfAnApprovedWorkflowVersion()
    {
        $workflow = array( 'state' => 'approved', 'workflow' => 'W', 'stage' => 'Published', 'instance' => 'i1' );
        $decision = CjwNewsletterApprovalMode::decide( 2, 'none', $workflow ) + array( 'workflow' => $workflow );
        $result = CjwNewsletterEditorialFetch::approvalStateResult( 2, $decision, null, 4 );
        $this->assertTrue( $result['may_send'] );
        $this->assertSame( '', $result['message'] );
    }

    public function testDashboardProblemWhenListsNeedTheMissingEngine()
    {
        $problem = CjwNewsletterEditorialHooks::workflowUnavailableProblem( 3, false );
        $this->assertSame( 'error', $problem['level'] );
        $this->assertSame( 'workflow_approval_unavailable', $problem['code'] );
        $this->assertSame( 'newsletter/index', $problem['url'] );
        $this->assertSame( '3 lists need workflow approval, but the workflow extension is not active in this siteaccess.', $problem['text'] );
    }

    public function testNoDashboardProblemWithTheEngineOrWithoutWorkflowLists()
    {
        $this->assertNull( CjwNewsletterEditorialHooks::workflowUnavailableProblem( 3, true ) );
        $this->assertNull( CjwNewsletterEditorialHooks::workflowUnavailableProblem( 0, false ) );
    }

    public function testDashboardSummaryAddsTheProblem()
    {
        $source = file_get_contents( dirname( __DIR__ ) . '/classes/editorial/cjwnewslettereditorialhooks.php' );
        $this->assertStringContainsString( 'workflowUnavailableProblem(', substr( $source, strpos( $source, 'function dashboardSummary' ) ) );
        $this->assertStringContainsString( 'approval_required = 2', $source );
    }

    public function testFetchGoesThroughTheDecision()
    {
        $source = file_get_contents( dirname( __DIR__ ) . '/classes/editorial/cjwnewslettereditorialfetch.php' );
        $this->assertStringContainsString( 'CjwNewsletterApprovalFlow::decision(', $source );
    }

    public function testApprovalViewPassesTheWorkflowData()
    {
        $source = file_get_contents( dirname( __DIR__ ) . '/classes/runnable/views/newsletter/approval.php' );
        foreach ( array( "'mode'", "'workflow_state'", "'message'", 'CjwNewsletterApprovalFlow::decision(' ) as $needle )
        {
            $this->assertStringContainsString( $needle, $source );
        }
    }

    public function testApprovalPageOfAWaitingVersionShowsTheWorkflowAndNoRequestForm()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $source = $this->template( $design, 'approval' );
            $branch = strpos( $source, 'eq( $mode, 2 )' );
            $this->assertNotFalse( $branch, $design );
            $this->assertStringContainsString( '$workflow_state.workflow', $source, $design );
            $this->assertStringContainsString( '$workflow_state.stage', $source, $design );
            $this->assertStringContainsString( '$message', $source, $design );
            // The workflow branch comes first, so no form of the other modes is reached in mode 2.
            $this->assertLessThan( strpos( $source, 'RequestButton' ), $branch, $design );
            $this->assertLessThan( strpos( $source, 'ApproveButton' ), $branch, $design );
            $this->assertMatchesRegularExpression( '/\{if eq\( \$mode, 2 \)\}.*?\{elseif and\( \$approval, eq\( \$state, \'pending\' \), \$can_decide \)\}/s', $source, $design );
        }
    }

    public function testPillKnowsTheWorkflowStates()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $source = $this->template( $design, 'approval_pill' );
            foreach ( array( 'approved_workflow', 'workflow_running', 'workflow_closed', 'workflow_unavailable' ) as $state )
            {
                $this->assertStringContainsString( $state, $source, "$design $state" );
            }
            $this->assertStringContainsString( 'approved by workflow', $source, $design );
        }
    }

    public function testSendFormShowsTheWorkflowMessageAndNoAskLink()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $source = $this->template( $design, 'send_form_part' );
            $this->assertStringContainsString( '$ap.message', $source, $design );
            $this->assertStringContainsString( 'eq( $ap.mode, 2 )', $source, $design );
        }
    }

    /**
     * The hook reads the POST names exactly as the datatype passes prefix and postfix; building them a second time
     * ("…_CjwNewsletterList__CjwNewsletterList_…") never found the form part, so approval mode and pool were never stored.
     */
    public function testTheHookUsesThePrefixAndPostfixOfTheDatatype()
    {
        $type = (string)file_get_contents( dirname( __DIR__ ) . '/datatypes/cjwnewsletterlist/cjwnewsletterlisttype.php' );
        $this->assertStringContainsString( "\$prefix = \$base . '_CjwNewsletterList_';", $type );
        $this->assertStringContainsString( 'listAttributeInput( $listObject, $http, $prefix, $postfix, $contentObjectAttribute )', $type );
        list( $errors, $mode ) = $this->submit( 0, '1', false );
        $this->assertSame( array(), $errors );
        $this->assertSame( 1, $mode, 'a posted mode is stored' );
    }
}
