<?php
/**
 * The AI assist against a live installation (admin siteaccess, the kernel's newsletter test base, throwaway
 * nltest-*@example.invalid data; skipped without a site):
 *
 *  - newsletter/ai_assist refuses GET, a user without newsletter/send and a node that is no edition, and answers
 *    "not available" where expai is not active
 *  - a request carries the edition's own content with its placeholders, and no address, name or other field of a
 *    subscriber, even with a subscriber of the list present (a fake client stands in for the AI service)
 *  - a proposal used unchanged is recorded as origin ai, an edited one as person, and the A/B report shows it
 *  - the send page shows the copy check; a blocking check stops the send, never the test send
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterAiAssistLiveTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

$cjwnlBase = dirname( __DIR__, 3 ) . '/tests/tests/extension/cjw_newsletter/cjwNewsletterTestCase.php';
if ( is_file( $cjwnlBase ) && !class_exists( 'cjwNewsletterTestCase', false ) )
    require_once $cjwnlBase;
unset( $cjwnlBase );

if ( !class_exists( 'cjwNewsletterTestCase', false ) )
{
    class cjwNewsletterAiAssistLiveTest extends PHPUnit\Framework\TestCase
    {
        public function testNeedsTheKernelsNewsletterTests()
        {
            $this->markTestSkipped( 'Kernel not available: tests/tests/extension/cjw_newsletter/cjwNewsletterTestCase.php is missing' );
        }
    }
    return;
}

require_once __DIR__ . '/fixtures/aiassist/cjwnewsletteraitestdoubles.php';

class cjwNewsletterAiAssistLiveTest extends cjwNewsletterTestCase
{
    private $abTestIds = array();

    public function setUp(): void
    {
        parent::setUp();
        CjwNewsletterAiAssistEndpoint::$client = null;
        CjwNewsletterAiAssistEndpoint::$inputBuilder = null;
        CjwNewsletterAiAssistHooks::$sessionOverride = array();
        CjwNewsletterAiAssistHooks::resetCache();
    }

    public function tearDown(): void
    {
        CjwNewsletterAiAssistEndpoint::$client = null;
        CjwNewsletterAiAssistEndpoint::$inputBuilder = null;
        CjwNewsletterAiAssistHooks::$sessionOverride = null;
        CjwNewsletterAiAssistHooks::resetCache();
        if ( class_exists( 'eZDB' ) )
            foreach ( $this->abTestIds as $id )
            {
                eZDB::instance()->query( 'DELETE FROM cjwnl_ab_variant WHERE ab_test_id = ' . (int)$id );
                eZDB::instance()->query( 'DELETE FROM cjwnl_ab_test WHERE id = ' . (int)$id );
            }
        $this->abTestIds = array();
        parent::tearDown();
    }

    private function post( $nodeId, $command = 'subjects', array $extra = array() )
    {
        return CjwNewsletterAiAssistEndpoint::handle( 'POST', array( 'Command' => $command, 'NodeID' => (string)$nodeId ) + $extra );
    }

    public function testGetIsRefused()
    {
        $answer = CjwNewsletterAiAssistEndpoint::handle( 'GET', array() );
        $this->assertSame( 405, $answer['status'] );
        $this->assertFalse( $answer['body']['ok'] );
    }

    public function testUnknownCommandIsRefused()
    {
        $this->assertSame( 400, CjwNewsletterAiAssistEndpoint::handle( 'POST', array( 'Command' => 'write', 'NodeID' => '2' ) )['status'] );
    }

    public function testUserWithoutSendIsRefused()
    {
        $edition = $this->newEdition();
        $client = new cjwNewsletterAiFakeClient( array( '{"subjects":["X"]}' ) );
        CjwNewsletterAiAssistEndpoint::$client = $client;
        $this->loginAnonymous();
        $answer = $this->post( $edition->attribute( 'main_node_id' ) );
        $this->loginAdmin();
        $this->assertSame( 403, $answer['status'] );
        $this->assertFalse( $answer['body']['ok'] );
        $this->assertSame( array(), $client->requests );
    }

    public function testNodeThatIsNoEditionIsRefused()
    {
        $client = new cjwNewsletterAiFakeClient( array( '{"subjects":["X"]}' ) );
        CjwNewsletterAiAssistEndpoint::$client = $client;
        $answer = $this->post( self::listNodeId() );
        $this->assertSame( 400, $answer['status'] );
        $this->assertFalse( $answer['body']['ok'] );
        $this->assertSame( array(), $client->requests, 'no AI call' );
        $this->assertSame( 404, $this->post( 999999999 )['status'] );
    }

    public function testWithoutExpaiAnswersNotAvailable()
    {
        // expai's presence as the client sees it: the active extension list without expai
        $client = CjwNewsletterAi::client( array( 'cjw_newsletter' ) );
        $this->assertInstanceOf( 'CjwNewsletterAiNullClient', $client );
        CjwNewsletterAiAssistEndpoint::$client = $client;
        $edition = $this->newEdition();
        $answer = $this->post( $edition->attribute( 'main_node_id' ) );
        $this->assertSame( 200, $answer['status'] );
        $this->assertFalse( $answer['body']['ok'] );
        $this->assertSame( 'The AI service is not available.', $answer['body']['error'] );
        $this->setIni( 'cjw_newsletter.ini', 'AiAssistSettings', 'Enabled', 'disabled' );
        $this->assertFalse( CjwNewsletterAiAssistHooks::fetchAiAvailable()['result'], 'switched off in the newsletter' );
    }

    public function testMasterSwitchOffHidesTheAiParts()
    {
        if ( !CjwNewsletterAi::expaiActive() )
            $this->markTestSkipped( 'expai is not active on this installation' );
        $this->setIni( 'expai.ini', 'AISettings', 'Enabled', 'false' );
        $client = CjwNewsletterAi::client();
        $this->assertInstanceOf( 'CjwNewsletterAiExpaiClient', $client );
        $this->assertFalse( $client->available() );
        $this->assertSame( 'Exponential Intelligence is switched off.', $client->unavailableReason() );
        $edition = $this->newEdition();
        $answer = $this->post( $edition->attribute( 'main_node_id' ) );
        $this->assertFalse( $answer['body']['ok'] );
        $this->assertSame( 'Exponential Intelligence is switched off.', $answer['body']['error'] );
        $r = $this->runView( 'send', array( $edition->attribute( 'main_node_id' ) ) );
        $this->assertStringNotContainsString( 'cjwnl-ai-assist', $r['content'], 'no AI control while expai is switched off' );
        $this->assertStringContainsString( 'cjwnl-ai-part', $r['content'], 'the copy check is still there' );
    }

    /** Switches expai on in memory with one model of the recording provider; nothing leaves the process. */
    private function useRecordingExpaiProvider( array $answers )
    {
        require_once __DIR__ . '/fixtures/aiassist/cjwnewsletterairecordingexpaiprovider.php';
        cjwNewsletterAiRecordingExpaiProvider::$requests = array();
        cjwNewsletterAiRecordingExpaiProvider::$answers = $answers;
        $this->setIni( 'expai.ini', 'AISettings', 'Enabled', 'true' );
        $this->setIni( 'expai.ini', 'AISettings', 'DisabledSiteAccesses', array() );
        $this->setIni( 'expai.ini', 'AISettings', 'AllowUserModelChoice', 'disabled' );
        $this->setIni( 'expai.ini', 'ProviderSettings', 'Providers', array( 'nltestfake' ) );
        $this->setIni( 'expai.ini', 'ProviderSettings', 'DefaultModel', 'nltestfake.m' );
        foreach ( array( 'Type' => 'custom', 'Class' => 'cjwNewsletterAiRecordingExpaiProvider', 'Label' => 'Newsletter test provider',
                         'Region' => 'eu', 'Retention' => 'none' ) as $name => $value )
            $this->setIni( 'expai.ini', 'Provider_nltestfake', $name, $value );
        foreach ( array( 'Provider' => 'nltestfake', 'Id' => 'nltest-fake', 'Label' => 'Newsletter test model', 'ToolUse' => 'none',
                         'WriteTools' => 'disabled', 'MaxOutput' => 800 ) as $name => $value )
            $this->setIni( 'expai.ini', 'Model_nltestfake.m', $name, $value );
    }

    public function testThroughExpaiNoSubscriberDataReachesTheProviderAndTheRequestIsLogged()
    {
        if ( !CjwNewsletterAi::expaiActive() )
            $this->markTestSkipped( 'expai is not active on this installation' );
        $db = eZDB::instance();
        $tables = $db->databaseName() === 'sqlite' ? array_flip( array_column( (array)$db->arrayQuery( "SELECT name FROM sqlite_master WHERE type = 'table'" ), 'name' ) ) : $db->eZTableList();
        if ( !isset( $tables['expai_usage_log'] ) )
            $this->markTestSkipped( 'the tables of expai are not installed' );
        $this->useRecordingExpaiProvider( array( '{"subjects":["NLTEST spring news"]}' ) );

        $email = $this->newEmail( 'expai' );
        $user = CjwNewsletterUser::create( $email, 1, 'Erikafirst', 'Musterlast', 0, CjwNewsletterUser::STATUS_PENDING, 'default', 'Customdataone', '', '', '' );
        $user->setAttribute( 'status', CjwNewsletterUser::STATUS_CONFIRMED );
        $user->store();
        CjwNewsletterSubscription::create( self::listObjectId(), $user->attribute( 'id' ), array( 0, 1 ), CjwNewsletterSubscription::STATUS_APPROVED )->store();
        $edition = $this->newEdition( null, false );
        $this->newArticle( $edition, 'Hello [[first_name]], NLTEST spring body.' );
        $nodeId = (int)$edition->attribute( 'main_node_id' );
        $max = $db->arrayQuery( 'SELECT MAX(id) AS m FROM expai_usage_log' );
        $before = (int)$max[0]['m'];

        $client = CjwNewsletterAi::client();
        $this->assertInstanceOf( 'CjwNewsletterAiExpaiClient', $client );
        $this->assertTrue( $client->available(), $client->unavailableReason() );
        $this->assertTrue( CjwNewsletterAiAssistHooks::fetchAiAvailable()['result'] );
        $answer = $this->post( $nodeId );
        $this->assertTrue( $answer['body']['ok'], $answer['body']['error'] );
        $this->assertSame( array( 'NLTEST spring news' ), $answer['body']['items'] );

        $this->assertCount( 1, cjwNewsletterAiRecordingExpaiProvider::$requests, 'one request reached the provider' );
        $sent = json_encode( cjwNewsletterAiRecordingExpaiProvider::$requests[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        $this->assertStringContainsString( 'NLTEST spring body', $sent );
        $this->assertStringContainsString( '[[first_name]]', $sent );
        foreach ( array( $email, 'Erikafirst', 'Musterlast', 'Customdataone', (string)$user->attribute( 'hash' ) ) as $value )
            $this->assertStringNotContainsString( $value, $sent, 'no subscriber data reaches the provider' );
        $this->assertStringContainsString( 'friendly, clear and direct', $sent, 'the shipped tone guide is in the request' );

        $rows = $db->arrayQuery( 'SELECT action, node_id FROM expai_usage_log WHERE id > ' . $before . " AND action LIKE 'newsletter:%'" );
        $db->query( 'DELETE FROM expai_usage_log WHERE id > ' . $before . " AND action LIKE 'newsletter:%'" );
        $this->assertCount( 1, $rows, "one entry in expai's usage log" );
        $this->assertSame( 'newsletter:subjects', $rows[0]['action'] );
        $this->assertSame( $nodeId, (int)$rows[0]['node_id'] );

        $r = $this->runView( 'send', array( $nodeId ) );
        $this->assertStringContainsString( 'cjwnl-ai-assist', $r['content'], 'the AI controls are drawn (hidden until the script shows them)' );
        $this->assertStringContainsString( 'newsletter/ai_assist', $r['content'], 'the controls name the view' );
        $this->assertDoesNotMatchRegularExpression( '#<script>#', $r['content'], 'no inline script from the part' );
    }

    public function testNoSubscriberDataReachesTheAiService()
    {
        // a subscriber of the list with distinct values in every field the placeholders could fill
        $email = $this->newEmail( 'ai' );
        $user = CjwNewsletterUser::create( $email, 1, 'Erikafirst', 'Musterlast', 0, CjwNewsletterUser::STATUS_PENDING, 'default', 'Customdataone', '', '', '' );
        $user->setAttribute( 'status', CjwNewsletterUser::STATUS_CONFIRMED );
        $user->store();
        $subscription = CjwNewsletterSubscription::create( self::listObjectId(), $user->attribute( 'id' ), array( 0, 1 ), CjwNewsletterSubscription::STATUS_APPROVED );
        $subscription->store();
        $hashes = array_filter( array( (string)$user->attribute( 'hash' ), (string)$subscription->attribute( 'hash' ) ), 'strlen' );

        $edition = $this->newEdition( null, false );
        $this->newArticle( $edition, 'Hello [[first_name]], NLTEST spring body. Write to us.' );
        $client = new cjwNewsletterAiFakeClient( array( '{"subjects":["NLTEST spring news"]}',
            '{"findings":[{"kind":"spelling","passage":"NLTEST","suggestion":"Newsletter"}]}' ) );
        CjwNewsletterAiAssistEndpoint::$client = $client;

        $subjects = $this->post( $edition->attribute( 'main_node_id' ), 'subjects' );
        $review = $this->post( $edition->attribute( 'main_node_id' ), 'review' );
        $this->assertTrue( $subjects['body']['ok'], $subjects['body']['error'] );
        $this->assertSame( array( 'NLTEST spring news' ), $subjects['body']['items'] );
        $this->assertTrue( $review['body']['ok'], $review['body']['error'] );
        $this->assertSame( 'spelling', $review['body']['items'][0]['kind'] );
        $this->assertCount( 2, $client->requests );

        foreach ( $client->requests as $request )
        {
            $sent = $request['system'] . "\n" . $request['user'] . "\n" . serialize( $request['context'] );
            $this->assertStringContainsString( 'NLTEST spring body', $sent, 'the edition content is sent' );
            $this->assertStringContainsString( '[[first_name]]', $sent, 'the placeholder stays a placeholder' );
            foreach ( array_merge( array( $email, 'Erikafirst', 'Musterlast', 'Customdataone' ), $hashes ) as $value )
                $this->assertStringNotContainsString( $value, $sent, 'no subscriber data in the request' );
            $this->assertSame( (int)$edition->attribute( 'id' ), $request['context']['object_id'] );
        }
        $this->assertSame( 'subjects', $client->requests[0]['context']['command'] );
        $this->assertSame( 'review', $client->requests[1]['context']['command'] );
        $session = CjwNewsletterAiAssistHooks::session();
        $this->assertSame( array( 'NLTEST spring news' ), $session[(int)$edition->attribute( 'id' )], 'the proposals are remembered for the edition' );
    }

    public function testOriginRecordedForAnUnchangedProposalOnly()
    {
        $edition = $this->newEdition();
        CjwNewsletterAiAssistEndpoint::$client = new cjwNewsletterAiFakeClient( array( '{"subjects":["NLTEST spring news","NLTEST new in spring"]}' ) );
        $this->assertTrue( $this->post( $edition->attribute( 'main_node_id' ) )['body']['ok'] );

        $send = $this->editionContent( $edition )->createNewsletterSendObject( time() + 86400 );
        $test = CjwNewsletterAbTester::create( $send, array( 'NLTEST spring news', 'NLTEST new in spring!', 'Typed by hand' ), 10, 'open', 1 );
        $this->abTestIds[] = (int)$test->attribute( 'id' );
        CjwNewsletterAiAssistHooks::sendFormStored( $send, eZHTTPTool::instance(), $edition->currentVersion() );

        $origins = array();
        foreach ( CjwNewsletterAbTester::variants( $test ) as $variant )
            $origins[$variant->attribute( 'variant_key' )] = $variant->attribute( 'origin' );
        $this->assertSame( array( 'A' => 'person', 'B' => 'ai', 'C' => 'person', 'D' => 'person' ), $origins );
        $this->assertArrayNotHasKey( (int)$edition->attribute( 'id' ), CjwNewsletterAiAssistHooks::session(), 'the proposals are forgotten after the send' );
        $summary = CjwNewsletterAbTester::summary( $test, $send );
        $this->assertSame( array( 'person', 'ai', 'person', 'person' ), array_column( $summary['variants'], 'origin' ) );

        $tpl = eZTemplate::factory();
        $tpl->setVariable( 'test', $summary );
        $html = $tpl->fetch( 'design:newsletter/statistics/ab_table.tpl' );
        $this->assertSame( 1, substr_count( $html, 'AI proposal' ), 'the report marks the one AI variant' );
    }

    public function testSendPageShowsTheCopyCheck()
    {
        $edition = $this->newEdition();
        $r = $this->runView( 'send', array( $edition->attribute( 'main_node_id' ) ) );
        $this->assertSame( eZModule::STATUS_OK, $r['exit'] );
        $this->assertStringContainsString( 'cjwnl-ai-part', $r['content'] );
        $this->assertMatchesRegularExpression( '/cjwnl-copy-check|The copy check found nothing/', $r['content'] );
        if ( !CjwNewsletterAi::client()->available() )
            $this->assertStringNotContainsString( 'cjwnl-ai-assist', $r['content'], 'no AI control without the AI service' );
        $this->assertSame( array(), $this->phpIssues );
    }

    public function testABlockingCheckStopsTheSendButNotTheTestSend()
    {
        $edition = $this->newEdition();
        $this->setIni( 'cjw_newsletter.ini', 'CopyCheckSettings', 'SubjectRecommendedLength', '1' );
        $this->setIni( 'cjw_newsletter.ini', 'CopyCheckSettings', 'BlockingChecks', array( 'subject_length' ) );
        $r = $this->runView( 'send', array( $edition->attribute( 'main_node_id' ) ), array( 'SendNewsletterButton' => '1', 'SendOutConfirmationInput' => '1',
            'CJWNL_datetime_year_noid' => date( 'Y' ), 'CJWNL_datetime_month_noid' => date( 'n' ), 'CJWNL_datetime_day_noid' => date( 'j' ),
            'CJWNL_datetime_hour_noid' => '1', 'CJWNL_datetime_minute_noid' => '1' ) );
        $this->assertSame( eZModule::STATUS_OK, $r['exit'], 'no redirect: the send was not made' );
        $this->assertCount( 0, CjwNewsletterEditionSend::fetchByEditionContentObjectId( $edition->attribute( 'id' ) ) );
        $this->assertStringContainsString( 'Copy check:', $r['content'], 'the form names the blocking finding' );

        CjwNewsletterAiAssistHooks::resetCache();
        $to = $this->newEmail( 'test' );
        $r = $this->runView( 'send', array( $edition->attribute( 'main_node_id' ) ), array( 'SendNewsletterTestButton' => '1', 'EmailReseiverTestInput' => $to ) );
        $this->assertSame( eZModule::STATUS_OK, $r['exit'] );
        $this->assertNotEmpty( $this->outbox(), 'the test send is made' );
    }

    public function testNothingBlocksByDefault()
    {
        $edition = $this->newEdition();
        $this->setIni( 'cjw_newsletter.ini', 'CopyCheckSettings', 'SubjectRecommendedLength', '1' );
        $r = $this->runView( 'send', array( $edition->attribute( 'main_node_id' ) ), array( 'SendNewsletterButton' => '1', 'SendOutConfirmationInput' => '1',
            'CJWNL_datetime_year_noid' => date( 'Y' ), 'CJWNL_datetime_month_noid' => date( 'n' ), 'CJWNL_datetime_day_noid' => date( 'j' ),
            'CJWNL_datetime_hour_noid' => '1', 'CJWNL_datetime_minute_noid' => '1' ) );
        $this->assertSame( eZModule::STATUS_REDIRECT, $r['exit'], 'the send is made despite the finding' );
        $this->assertCount( 1, CjwNewsletterEditionSend::fetchByEditionContentObjectId( $edition->attribute( 'id' ) ) );
    }
}
