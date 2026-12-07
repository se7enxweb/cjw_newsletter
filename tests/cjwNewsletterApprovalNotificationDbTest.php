<?php
/**
 * The approval request and the notification service on a throwaway database: who is told, and when the
 * collaboration notification event is still created.
 *
 *   EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... vendor/bin/phpunit --no-coverage --group database \
 *       extension/cjw_newsletter/tests/cjwNewsletterApprovalNotificationDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

$newsletterRoot = dirname( __DIR__ );
foreach ( array( 'editorial/cjwnewsletterapproval', 'editorial/cjwnewsletterapprovalmode',
                 'editorial/cjwnewsletterworkflowapproval', 'editorial/cjwnewsletterapprovalflow',
                 'notifications/cjwnewsletternotifications', 'notifications/cjwnewsletternotificationtexts',
                 'notifications/cjwnewsletternotificationhooks', 'deliverability/cjwnewslettereditorrecipients' ) as $file )
{
    require_once $newsletterRoot . '/classes/' . $file . '.php';
}

/**
 * An edition without a database row: only what the approval flow reads.
 */
class cjwNewsletterApprovalNotificationDbEdition extends eZContentObject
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
class cjwNewsletterApprovalNotificationDbTest extends ezpDatabaseTestCase
{
    const REQUESTER = 10;
    const APPROVER = 14;

    private static $installedIn = '';
    private $calls = array();
    private $events = array();
    private $logged = array();
    private $iniBackup = array();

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

        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        foreach ( array( 'ApproverUserIds', 'ApproverGroupIds', 'Notification', 'AllowSelfApproval' ) as $key )
            $this->iniBackup[$key] = $ini->hasVariable( 'ApprovalSettings', $key ) ? $ini->variable( 'ApprovalSettings', $key ) : null;
        $ini->setVariable( 'ApprovalSettings', 'ApproverUserIds', array( self::REQUESTER, self::APPROVER ) );
        $ini->setVariable( 'ApprovalSettings', 'ApproverGroupIds', array() );
        $ini->setVariable( 'ApprovalSettings', 'Notification', 'enabled' );
        $ini->setVariable( 'ApprovalSettings', 'AllowSelfApproval', 'disabled' );

        $this->calls = array();
        $this->events = array();
        $this->logged = array();
        CjwNewsletterNotifications::reset();
        CjwNewsletterNotifications::$available = true;
        CjwNewsletterNotifications::$anonymousId = 9999;
        CjwNewsletterNotifications::$channels = function ( $type ) { return array( 'bell' ); };
        CjwNewsletterNotifications::$sender = function ( $type, $recipients, $data, $options ) {
            $this->calls[] = array( $type, $recipients, $data, $options );
            return array( 'empty' => false );
        };
        CjwNewsletterNotifications::$log = function ( $line ) { $this->logged[] = $line; };
        CjwNewsletterEditorRecipients::$lookup = array(
            'user' => function ( $id ) { return true; },
            'policy' => function ( $id, $fn ) { return $fn === 'approve'; },
            'members' => function ( $groupId ) { return array(); },
            'anonymous' => function () { return 9999; },
        );
        CjwNewsletterApprovalFlow::$eventSink = function ( $item ) { $this->events[] = (int)$item->attribute( 'id' ); };
        $this->mode( CjwNewsletterApprovalMode::SINGLE );
    }

    protected function tearDown(): void
    {
        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        foreach ( $this->iniBackup as $key => $value )
            $ini->setVariable( 'ApprovalSettings', $key, $value === null ? '' : $value );
        CjwNewsletterNotifications::reset();
        CjwNewsletterEditorRecipients::$lookup = null;
        CjwNewsletterApprovalFlow::$eventSink = null;
        CjwNewsletterApprovalFlow::$modeProvider = null;
        parent::tearDown();
    }

    private function mode( $mode )
    {
        CjwNewsletterApprovalFlow::$modeProvider = static function () use ( $mode ) {
            return $mode;
        };
    }

    private function setting( $name, $value )
    {
        eZINI::instance( 'cjw_newsletter.ini' )->setVariable( 'ApprovalSettings', $name, $value );
    }

    private function request( $editionId = 11, $version = 5 )
    {
        return CjwNewsletterApprovalFlow::request( new cjwNewsletterApprovalNotificationDbEdition( $editionId, $version ), $version, self::REQUESTER, '' );
    }

    // Scenario: Request in single-step mode
    public function testSingleModeNotifiesTheApproversInsteadOfTheCollaborationEvent()
    {
        $approval = $this->request();
        $this->assertInstanceOf( CjwNewsletterApproval::class, $approval );
        $this->assertGreaterThan( 0, (int)$approval->attribute( 'collaboration_item_id' ), 'the inbox item exists' );
        $this->assertCount( 1, $this->calls );
        list( $type, $recipients, $data, $options ) = $this->calls[0];
        $this->assertSame( 'newsletter.approval_needed', $type );
        $this->assertSame( array( self::APPROVER ), $recipients );
        $this->assertSame( (int)$approval->attribute( 'id' ), $data['approval_id'] );
        $this->assertSame( 11, $data['edition_id'] );
        $this->assertSame( 5, $data['version'] );
        $this->assertSame( self::REQUESTER, $data['requester_id'] );
        $this->assertSame( 'approval_needed:' . (int)$approval->attribute( 'id' ), $options['eventKey'] );
        $this->assertSame( array(), $this->events, 'no collaboration notification event' );
        $this->assertCount( 1, $this->logged );
        $this->assertStringContainsString( 'collaboration event skipped', $this->logged[0] );
    }

    public function testServiceUnavailableFallsBackToTheCollaborationEvent()
    {
        CjwNewsletterNotifications::$available = false;
        $approval = $this->request();
        $this->assertSame( array(), $this->calls );
        $this->assertCount( 1, $this->events );
        $this->assertSame( (int)$approval->attribute( 'collaboration_item_id' ), $this->events[0] );
    }

    public function testServiceUnavailableAndNotificationDisabledDoesNothing()
    {
        CjwNewsletterNotifications::$available = false;
        $this->setting( 'Notification', 'disabled' );
        $approval = $this->request();
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array(), $this->events );
        $this->assertGreaterThan( 0, (int)$approval->attribute( 'collaboration_item_id' ) );
    }

    public function testNotificationDisabledSuppressesBothWithTheService()
    {
        $this->setting( 'Notification', 'disabled' );
        $approval = $this->request();
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array(), $this->events );
        $this->assertGreaterThan( 0, (int)$approval->attribute( 'collaboration_item_id' ) );
    }

    public function testServiceFailureFallsBackToTheCollaborationEvent()
    {
        CjwNewsletterNotifications::$sender = function ( $type, $recipients, $data, $options ) {
            $this->calls[] = array( $type );
            throw new RuntimeException( 'down' );
        };
        $this->request();
        $this->assertCount( 1, $this->calls );
        $this->assertCount( 1, $this->events );
    }

    public function testNobodyWithThePolicyFallsBackToTheCollaborationEvent()
    {
        CjwNewsletterEditorRecipients::$lookup['policy'] = function ( $id, $fn ) { return false; };
        $this->request();
        $this->assertSame( array(), $this->calls );
        $this->assertCount( 1, $this->events );
    }

    // Scenario: List in workflow approval mode
    public function testWorkflowModeSendsNoApprovalNotification()
    {
        $this->mode( CjwNewsletterApprovalMode::WORKFLOW );
        $this->request();
        $this->assertSame( array(), $this->calls );
        $this->assertCount( 1, $this->events, 'the collaboration event stays as it was' );
    }

    // Scenario: Request repeated for the same version
    public function testRepeatedRequestNotifiesOnce()
    {
        $first = $this->request();
        $second = $this->request();
        $this->assertSame( (int)$first->attribute( 'id' ), (int)$second->attribute( 'id' ) );
        $this->assertCount( 1, $this->calls );
        $this->assertSame( array(), $this->events );
    }

    public function testAFailingNotificationDoesNotBreakTheRequest()
    {
        CjwNewsletterApprovalFlow::$eventSink = function ( $item ) { throw new RuntimeException( 'event failed' ); };
        CjwNewsletterNotifications::$available = false;
        $approval = $this->request();
        $this->assertInstanceOf( CjwNewsletterApproval::class, $approval );
        $this->assertNotNull( CjwNewsletterApprovalFlow::current( 11, 5 ) );
        $this->assertNotSame( array(), $this->logged );
    }
}
