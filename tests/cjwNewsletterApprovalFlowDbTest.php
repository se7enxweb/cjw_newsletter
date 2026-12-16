<?php
/**
 * The approval of editions on a throwaway database. The extension is not active in the test siteaccess, so the
 * seed has no newsletter tables: the class installs them from share/db_schema.dba.
 *
 *   EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... vendor/bin/phpunit --no-coverage --group database \
 *       extension/cjw_newsletter/tests/cjwNewsletterApprovalFlowDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

$newsletterRoot = dirname( __DIR__ );
foreach ( array( 'editorial/cjwnewsletterapproval', 'editorial/cjwnewsletterapprovalmode',
                 'editorial/cjwnewsletterworkflowapproval', 'editorial/cjwnewsletterapprovalflow' ) as $file )
{
    require_once $newsletterRoot . '/classes/' . $file . '.php';
}

/**
 * An edition without a database row: only what the approval flow reads.
 */
class cjwNewsletterApprovalFlowDbEdition extends eZContentObject
{
    public function __construct( $id, $version )
    {
        parent::__construct( array( 'id' => $id, 'current_version' => $version ) );
    }

    public function attribute( $attr, $noFunction = false )
    {
        if ( $attr === 'class_identifier' )
            return 'cjw_newsletter_edition';
        return parent::attribute( $attr, $noFunction );
    }
}

/**
 * @group database
 */
#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class cjwNewsletterApprovalFlowDbTest extends ezpDatabaseTestCase
{
    private static $installedIn = '';

    protected function setUp(): void
    {
        parent::setUp();
        $name = ezpThrowawayDatabase::currentName();
        if ( self::$installedIn !== $name )
        {
            $db = eZDB::instance();
            $definition = eZDbSchema::read( dirname( __DIR__ ) . '/share/db_schema.dba', true );
            $schema = ( is_array( $definition ) && isset( $definition['schema'] ) ) ? $definition['schema'] : $definition;
            $dbSchema = eZDbSchema::instance( array( 'instance' => $db, 'type' => 'mysql', 'schema' => $schema ) );
            $this->assertNotFalse( $dbSchema, 'the newsletter schema could not be read' );
            $this->assertNotFalse( $dbSchema->insertSchema( array( 'schema' => true, 'data' => false, 'table_type' => 'innodb' ) ), 'the newsletter tables could not be made' );
            self::$installedIn = $name;
        }
        eZDB::instance()->query( 'DELETE FROM cjwnl_approval' );
        CjwNewsletterWorkflowApproval::$available = true;
        CjwNewsletterWorkflowApproval::$provider = static function () {
            return array( 'state' => 'none' );
        };
        CjwNewsletterApprovalFlow::$modeProvider = null;
    }

    protected function tearDown(): void
    {
        CjwNewsletterWorkflowApproval::$available = null;
        CjwNewsletterWorkflowApproval::$provider = null;
        CjwNewsletterApprovalFlow::$modeProvider = null;
        parent::tearDown();
    }

    private function mode( $mode )
    {
        CjwNewsletterApprovalFlow::$modeProvider = static function () use ( $mode ) {
            return $mode;
        };
    }

    private function row( $id, $version, $status )
    {
        $row = CjwNewsletterApproval::create( array( 'edition_contentobject_id' => $id, 'edition_contentobject_version' => $version,
                                                     'status' => $status, 'requested_by' => 1, 'requested' => time() ) );
        $row->store();
        return $row;
    }

    public function testApproveByWorkflowStoresARowWithoutAnInboxItem()
    {
        $before = time();
        $row = CjwNewsletterApprovalFlow::approveByWorkflow( new cjwNewsletterApprovalFlowDbEdition( 11, 5 ), 5, 42, 'Workflow W, stage S' );
        $this->assertInstanceOf( CjwNewsletterApproval::class, $row );
        $this->assertSame( CjwNewsletterApproval::STATUS_APPROVED_BY_WORKFLOW, (int)$row->attribute( 'status' ) );
        $this->assertSame( 'approved_workflow', $row->statusIdentifier() );
        $this->assertSame( 42, (int)$row->attribute( 'requested_by' ) );
        $this->assertSame( 42, (int)$row->attribute( 'decided_by' ) );
        $this->assertGreaterThanOrEqual( $before, (int)$row->attribute( 'requested' ) );
        $this->assertSame( (int)$row->attribute( 'requested' ), (int)$row->attribute( 'decided' ) );
        $this->assertSame( 0, (int)$row->attribute( 'collaboration_item_id' ) );
        $this->assertSame( 'Workflow W, stage S', $row->attribute( 'comment' ) );
        $this->assertSame( 'approved_workflow', CjwNewsletterApprovalFlow::current( 11, 5 )->statusIdentifier() );
    }

    public function testApproveByWorkflowRefusesANonEdition()
    {
        $this->assertFalse( CjwNewsletterApprovalFlow::approveByWorkflow( null, 5, 42, '' ) );
    }

    public function testApproveByWorkflowWithdrawsOtherOpenRows()
    {
        $old = $this->row( 11, 4, CjwNewsletterApproval::STATUS_APPROVED );
        $pending = $this->row( 11, 5, CjwNewsletterApproval::STATUS_PENDING );
        $other = $this->row( 12, 1, CjwNewsletterApproval::STATUS_PENDING );
        CjwNewsletterApprovalFlow::approveByWorkflow( new cjwNewsletterApprovalFlowDbEdition( 11, 6 ), 6, 42, '' );
        $this->assertSame( CjwNewsletterApproval::STATUS_WITHDRAWN, (int)CjwNewsletterApproval::fetch( $old->attribute( 'id' ) )->attribute( 'status' ) );
        $this->assertSame( CjwNewsletterApproval::STATUS_WITHDRAWN, (int)CjwNewsletterApproval::fetch( $pending->attribute( 'id' ) )->attribute( 'status' ) );
        $this->assertSame( CjwNewsletterApproval::STATUS_PENDING, (int)CjwNewsletterApproval::fetch( $other->attribute( 'id' ) )->attribute( 'status' ) );
    }

    public function testCurrentSkipsWithdrawnRowsOnly()
    {
        $this->row( 11, 5, CjwNewsletterApproval::STATUS_WITHDRAWN );
        $this->assertNull( CjwNewsletterApprovalFlow::current( 11, 5 ) );
        $this->row( 11, 5, CjwNewsletterApproval::STATUS_APPROVED_BY_WORKFLOW );
        $this->assertSame( 'approved_workflow', CjwNewsletterApprovalFlow::current( 11, 5 )->statusIdentifier() );
    }

    public function testWithdrawReplacesAWorkflowApproval()
    {
        $row = $this->row( 11, 5, CjwNewsletterApproval::STATUS_APPROVED_BY_WORKFLOW );
        $this->assertSame( 1, CjwNewsletterApprovalFlow::withdraw( 11, 0 ) );
        $this->assertSame( CjwNewsletterApproval::STATUS_WITHDRAWN, (int)CjwNewsletterApproval::fetch( $row->attribute( 'id' ) )->attribute( 'status' ) );
    }

    // Scenario: Recorded approval in single-step mode
    public function testRecordedApprovalCountsInSingleStepMode()
    {
        $this->mode( 1 );
        $this->assertFalse( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ) );
        CjwNewsletterApprovalFlow::approveByWorkflow( new cjwNewsletterApprovalFlowDbEdition( 11, 5 ), 5, 42, '' );
        $this->assertTrue( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ) );
        $this->assertSame( 'approved_workflow', CjwNewsletterApprovalFlow::state( 11, 5, 7 ) );
        $this->assertTrue( CjwNewsletterApprovalFlow::isApprovedForMode( 11, 5, 7 ) );
    }

    // Scenario: New version after a recorded approval
    public function testNewVersionIsNotApprovedByTheRecordOfTheOldOne()
    {
        $this->mode( 1 );
        CjwNewsletterApprovalFlow::approveByWorkflow( new cjwNewsletterApprovalFlowDbEdition( 11, 5 ), 5, 42, '' );
        $this->assertTrue( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ) );
        $this->assertFalse( CjwNewsletterApprovalFlow::maySend( 11, 6, 7 ) );
        $this->assertSame( 'none', CjwNewsletterApprovalFlow::state( 11, 6, 7 ) );
    }

    // Scenario: Send queued before the approval
    public function testWorkflowModeHoldsTheQueueUntilTheWorkflowApproves()
    {
        $this->mode( 2 );
        $this->assertFalse( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ) );
        $this->assertSame( 'workflow_none', CjwNewsletterApprovalFlow::state( 11, 5, 7 ) );

        CjwNewsletterWorkflowApproval::$provider = static function () {
            return array( 'state' => 'running', 'workflow' => 'W', 'stage' => 'S' );
        };
        $this->assertFalse( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ) );
        $this->assertSame( 'workflow_running', CjwNewsletterApprovalFlow::state( 11, 5, 7 ) );

        CjwNewsletterWorkflowApproval::$provider = static function () {
            return array( 'state' => 'approved' );
        };
        $this->assertTrue( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ) );
    }

    public function testWorkflowModeIgnoresAnInboxApprovalAndFailsClosedWithoutTheEngine()
    {
        $this->mode( 2 );
        $this->row( 11, 5, CjwNewsletterApproval::STATUS_APPROVED );
        $this->assertFalse( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ) );
        CjwNewsletterWorkflowApproval::$available = false;
        $this->assertSame( 'workflow_unavailable', CjwNewsletterApprovalFlow::state( 11, 5, 7 ) );
        $this->assertFalse( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ) );
    }

    // Scenario: Existing list with approval
    public function testStoredValueOneKeepsSingleStepBehaviour()
    {
        $this->mode( 1 );
        CjwNewsletterWorkflowApproval::$provider = static function () {
            return array( 'state' => 'approved' );
        };
        $this->assertFalse( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ), 'a workflow approval does not count in mode 1' );
        $this->row( 11, 5, CjwNewsletterApproval::STATUS_PENDING );
        $this->assertSame( 'pending', CjwNewsletterApprovalFlow::state( 11, 5, 7 ) );
        CjwNewsletterApprovalFlow::withdraw( 11, 0 );
        $this->row( 11, 5, CjwNewsletterApproval::STATUS_APPROVED );
        $this->assertTrue( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ) );
    }

    public function testModeZeroAlwaysSendsAndUnknownValueIsSingleStep()
    {
        $this->mode( 0 );
        $this->assertTrue( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ) );
        $this->assertFalse( CjwNewsletterApprovalFlow::isRequired( 7 ) );
        $this->mode( 9 );
        $this->assertSame( 1, CjwNewsletterApprovalFlow::mode( 7 ) );
        $this->assertFalse( CjwNewsletterApprovalFlow::maySend( 11, 5, 7 ) );
    }
}
