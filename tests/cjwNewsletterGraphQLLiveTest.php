<?php
/**
 * The newsletter on the GraphQL API (CjwNewsletterGraphQLExtension) on the installed site: the public lists, the
 * subscribe, confirm and unsubscribe mutations with their guard, limits, answers and audit, the link of the opt-in
 * mail, and the subscription events for the event journal.
 *
 * Most queries run on the schema itself, so the newsletter's resolvers and guard decide; the kernel's end point code
 * (expGraphQLServer::execute()) is used where its own checks are the subject. The anonymous caller cannot read the
 * test list on the test site (a section of its own), so the anonymous tests replace the read check; the read check
 * itself is tested with the anonymous user and with the administrator.
 *
 * Live: throwaway nltest-*@example.invalid data, mail through the file transport. Run in a kernel tree:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterGraphQLLiveTest.php
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once __DIR__ . '/cjwNewsletterSignupLiveCase.php';

class cjwNewsletterGraphQLLiveTest extends cjwNewsletterSignupLiveCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->needGraphQL();
        $this->consent( '2026-11', 'T1' );
        CjwNewsletterGraphQLExtension::$readChecker = function () { return true; };
    }

    // ------------------------------------------------------------------ lists

    public function testNoPublicListNoSchema()
    {
        $this->assertContains( 'CjwNewsletterGraphQLExtension', expGraphQL::listSetting( 'SchemaExtensionList' ), 'registered by settings/graphql.ini.append.php' );
        $this->setIni( 'cjw_newsletter.ini', 'GraphQLSettings', 'PublicListList', array() );
        $this->assertSame( array(), expGraphQLSchemaExtensions::instances( array( 'CjwNewsletterGraphQLExtension' ) ), 'no public list: not available' );
        $extension = $this->extension( array() );
        $this->assertFalse( $extension->isAvailable() );
        $schema = ( new expGraphQLSchemaBuilder( expGraphQLClassCatalogue::filtered( array(), array() ), new expGraphQLNaming( 'identifier' ),
                                                 expGraphQLSchemaExtensions::instances( array( 'CjwNewsletterGraphQLExtension' ) ) ) )->schema();
        $this->assertFalse( $schema->getQueryType()->hasField( 'newsletterLists' ) );
        $this->assertFalse( $schema->getMutationType()->hasField( 'newsletterSubscribe' ) );
        $this->setIni( 'cjw_newsletter.ini', 'GraphQLSettings', 'PublicListList', array( (string)self::listObjectId() ) );
        $this->assertCount( 1, expGraphQLSchemaExtensions::instances( array( 'CjwNewsletterGraphQLExtension' ) ), 'a public list: available' );
        $with = $this->builder( $this->extension() )->schema();
        $this->assertTrue( $with->getQueryType()->hasField( 'newsletterLists' ) );
        foreach ( array( 'newsletterSubscribe', 'newsletterConfirm', 'newsletterUnsubscribe' ) as $field )
            $this->assertTrue( $with->getMutationType()->hasField( $field ), $field );
        $this->assertSame( 'cjw_newsletter/1', $extension->name() );
    }

    public function testPublicListAnswered()
    {
        $answer = $this->graphql( '{ newsletterLists { id name description outputFormats { id name } interests { id name } consent { version text } } }' );
        $this->assertSame( array(), $answer['errors'] );
        $lists = $answer['data']['newsletterLists'];
        $this->assertCount( 1, $lists );
        $this->assertSame( (int)self::listObjectId(), $lists[0]['id'] );
        $this->assertSame( eZContentObject::fetch( self::listObjectId() )->attribute( 'name' ), $lists[0]['name'] );
        $this->assertSame( array( 'version' => '2026-11', 'text' => 'T1' ), $lists[0]['consent'] );
        $this->assertNotEmpty( $lists[0]['outputFormats'] );
        $this->assertTrue( $lists[0]['description'] === null || is_string( $lists[0]['description'] ) );
        $this->assertStringNotContainsString( '<', (string)$lists[0]['description'], 'plain text' );
    }

    public function testOnlyNamedListsAreAnswered()
    {
        $answer = $this->graphql( '{ newsletterLists { id } }', null, $this->extension( array( 1, 2, 987654 ) ) );
        $this->assertSame( array(), $answer['data']['newsletterLists'], 'ids that are no newsletter list are left out' );
    }

    public function testNoSubscribePolicyEmpty()
    {
        CjwNewsletterGraphQLGuard::$policyChecker = function ( $user, $function ) { return $function !== 'subscribe'; };
        $this->assertSame( array(), $this->graphql( '{ newsletterLists { id } }' )['data']['newsletterLists'] );
    }

    public function testPublicWithoutConsentLeftOut()
    {
        $this->consent( '', '' );
        $this->assertSame( array(), $this->graphql( '{ newsletterLists { id } }' )['data']['newsletterLists'] );
    }

    public function testPublicButUnreadableListIsRefused()
    {
        CjwNewsletterGraphQLExtension::$readChecker = null;
        $anonymous = eZUser::fetch( (int)eZINI::instance()->variable( 'UserSettings', 'AnonymousUserID' ) );
        if ( eZContentObject::fetch( self::listObjectId() )->checkAccess( 'read', false, false, false, false, (int)$anonymous->attribute( 'contentobject_id' ) ) == 1 )
            $this->markTestSkipped( 'the anonymous user may read the test list on this site' );
        $this->assertSame( array(), $this->graphql( '{ newsletterLists { id } }' )['data']['newsletterLists'] );
        $email = $this->newEmail( 'unreadable' );
        $answer = $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ) );
        $this->assertSame( array( 'BAD_USER_INPUT' ), self::codes( $answer ) );
        $this->assertSame( 0, $this->userCount( $email ) );
        // the administrator reads it with the real checks
        $admin = $this->graphql( '{ newsletterLists { id } }', null, null, $this->context( expGraphQLContext::AUTH_TOKEN ) );
        $this->assertSame( array( array( 'id' => (int)self::listObjectId() ) ), $admin['data']['newsletterLists'] );
    }

    // ------------------------------------------------------------------ subscribe

    public function testAnonymousSubscribeWithAnonymousMutationsOff()
    {
        $email = $this->newEmail( 'anon' );
        $answer = $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ) );
        $this->assertSame( array(), $answer['errors'] );
        $this->assertSame( array( 'newsletterSubscribe' => array( 'status' => 'ACCEPTED' ) ), $answer['data'] );
        $row = $this->subscriptionRows( $email )[0];
        $this->assertSame( array( CjwNewsletterSubscription::STATUS_PENDING, '2026-11', 'graphql' ), array( (int)$row['status'], $row['consent_version'], $row['consent_channel'] ) );
        $this->assertCount( 1, $this->outbox() );
        // an anonymous content mutation stays refused (by the kernel's end point, before its resolver)
        $create = $this->graphql( 'mutation { createContent(parentId: 2, classIdentifier: "folder", fields: []) { status } }', null, null, null, true );
        $this->assertSame( array( 'FORBIDDEN' ), self::codes( $create ) );
    }

    public function testKernelEndPointAndAnonymousMutationOperations()
    {
        // The kernel's end point checks every mutation operation with expGraphQLMutations::refusal() before any
        // resolver runs. A kernel that lets an extension name mutations open to anonymous callers
        // (anonymousMutationFields()) lets the newsletter's through and still refuses createContent; an older one
        // lets an anonymous operation pass only with AnonymousMutations=enabled.
        $email = $this->newEmail( 'endpoint' );
        $answer = $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ), null, null, true );
        if ( method_exists( 'expGraphQLTypes', 'anonymousMutationFieldNames' ) )
        {
            $this->assertSame( array( 'newsletterSubscribe' => array( 'status' => 'ACCEPTED' ) ), $answer['data'], json_encode( $answer ) );
            $this->assertSame( 1, $this->userCount( $email ) );
            $create = $this->graphql( 'mutation { createContent(parentId: 2, classIdentifier: "folder", fields: []) { status } }', null, null, null, true );
            $this->assertSame( array( 'FORBIDDEN' ), self::codes( $create ), 'an anonymous content mutation stays refused' );
            return;
        }
        $this->assertSame( array( 'FORBIDDEN' ), self::codes( $answer ) );
        $this->assertSame( 0, $this->userCount( $email ) );
        $this->setIni( 'graphql.ini', 'GraphQLSettings', 'AnonymousMutations', 'enabled' );
        $open = $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ), null, null, true );
        $this->assertSame( array( 'newsletterSubscribe' => array( 'status' => 'ACCEPTED' ) ), $open['data'], json_encode( $open ) );
    }

    public function testSignedInSubscribeThroughTheKernelEndPoint()
    {
        $email = $this->newEmail( 'token' );
        CjwNewsletterGraphQLExtension::$readChecker = null;
        $answer = $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ), null, $this->context( expGraphQLContext::AUTH_TOKEN ), true );
        $this->assertSame( array( 'newsletterSubscribe' => array( 'status' => 'ACCEPTED' ) ), $answer['data'], json_encode( $answer ) );
        $this->assertSame( CjwNewsletterSubscription::STATUS_PENDING, (int)$this->subscriptionRows( $email )[0]['status'], 'another address of a signed-in user is pending' );
        $this->assertCount( 1, $this->outbox() );
    }

    public function testSubscribeGetRefused()
    {
        $email = $this->newEmail( 'get' );
        $answer = $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ), null, $this->context( null, 'GET' ) );
        $this->assertSame( array( 'BAD_USER_INPUT' ), self::codes( $answer ) );
        $this->assertSame( 0, $this->userCount( $email ) );
        $this->assertSame( array(), $this->outbox() );
    }

    public function testMutationsOffDisabled()
    {
        $this->setIni( 'graphql.ini', 'GraphQLSettings', 'MutationsEnabled', 'disabled' );
        $this->assertNull( $this->builder( $this->extension() )->schema()->getMutationType(), 'no mutation in the schema' );
        $refusal = CjwNewsletterGraphQLGuard::refusal( $this->context(), 'subscribe', 'newsletterSubscribe' );
        $this->assertSame( 'DISABLED', $refusal[1] );
        $email = $this->newEmail( 'off' );
        $answer = $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ), null, null, true );
        $this->assertSame( array( 'DISABLED' ), self::codes( $answer ) );
        $this->assertSame( 0, $this->userCount( $email ) );
    }

    public function testKeyWithoutWriteScope()
    {
        $ctx = $this->context( expGraphQLContext::AUTH_API_KEY );
        $ctx->apiKeyId = 5;
        $ctx->apiKeyScopes = array( 'graphql:read' );
        $email = $this->newEmail( 'key' );
        $this->assertSame( array( 'FORBIDDEN' ), self::codes( $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ), null, $ctx ) ) );
        $this->assertSame( 0, $this->userCount( $email ) );
    }

    public function testSessionWithoutToken()
    {
        $ctx = $this->context( expGraphQLContext::AUTH_SESSION );
        $email = $this->newEmail( 'session' );
        $this->assertSame( array( 'FORBIDDEN' ), self::codes( $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ), null, $ctx ) ) );
        $ctx = $this->context( expGraphQLContext::AUTH_SESSION );
        $ctx->formTokenChecked = true;
        $this->assertSame( array(), $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ), null, $ctx )['errors'] );
    }

    public function testListNotPublicBadInput()
    {
        $email = $this->newEmail( 'notpublic' );
        $answer = $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ), $this->extension( array( 987654 ) ) );
        $this->assertSame( array( 'BAD_USER_INPUT' ), self::codes( $answer ) );
        $this->assertStringContainsString( (string)self::listObjectId(), $answer['errors'][0]['message'] );
        $this->assertSame( 0, $this->userCount( $email ) );
        $this->assertSame( array(), $this->outbox() );
    }

    public function testStaleVersionNamesCurrent()
    {
        $this->consent( '2026-12', 'T1' );
        $email = $this->newEmail( 'stale' );
        $answer = $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email, '2026-11' ) );
        $this->assertSame( array( 'BAD_USER_INPUT' ), self::codes( $answer ) );
        $this->assertStringContainsString( '2026-12', $answer['errors'][0]['message'] );
        $this->assertSame( 0, $this->userCount( $email ) );
    }

    public function testInterestAndFormatNotOfferedApi()
    {
        $email = $this->newEmail( 'notoffered' );
        $vars = self::subscribeVariables( $email ) + array( 'interests' => array( 987654 ) );
        $answer = $this->graphql( self::subscribeQuery(), $vars );
        $this->assertSame( array( 'BAD_USER_INPUT' ), self::codes( $answer ) );
        $this->assertStringContainsString( '987654', $answer['errors'][0]['message'] );
        $answer = $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email, '2026-11', array( array( 'listId' => self::listObjectId(), 'outputFormatIds' => array( 77 ) ) ) ) );
        $this->assertSame( array( 'BAD_USER_INPUT' ), self::codes( $answer ) );
        $this->assertStringContainsString( '77', $answer['errors'][0]['message'] );
        $this->assertSame( 0, $this->userCount( $email ) );
    }

    public function testSameAnswerForEveryAddress()
    {
        $known = $this->newSubscriber( 'same-known' )->attribute( 'email' );
        $black = $this->newEmail( 'same-black' );
        $this->blacklist( $black );
        $limited = $this->newEmail( 'same-limit' );
        $extension = $this->extension( null, array( 'SubscribeLimitPerAddress' => 1 ) );
        $this->graphql( self::subscribeQuery(), self::subscribeVariables( $limited ), $extension );
        $answers = array();
        foreach ( array( 'new' => $this->newEmail( 'same-new' ), 'known' => $known, 'blacklisted' => $black, 'over limit' => $limited ) as $label => $email )
            $answers[$label] = json_encode( $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ), $extension ) );
        $this->assertCount( 1, array_unique( $answers ), json_encode( $answers ) );
        $this->assertSame( '{"data":{"newsletterSubscribe":{"status":"ACCEPTED"}},"errors":[]}', $answers['new'] );
        $this->assertCount( 3, $this->outbox(), 'opt-in for the limited one once, opt-in for the new one, information for the known one' );
    }

    public function testClientLimitRateLimited()
    {
        $extension = $this->extension( null, array( 'SubscribeLimitPerClient' => 2 ) );
        $_SERVER['REMOTE_ADDR'] = '192.0.2.77';
        for ( $i = 0; $i < 2; $i++ )
            $this->assertSame( array(), $this->graphql( self::subscribeQuery(), self::subscribeVariables( $this->newEmail( 'client' ) ), $extension )['errors'] );
        $email = $this->newEmail( 'client-over' );
        $answer = $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ), $extension );
        $this->assertSame( array( 'RATE_LIMITED' ), self::codes( $answer ) );
        $this->assertMatchesRegularExpression( '/\d+ seconds/', $answer['errors'][0]['message'] );
        $this->assertSame( 0, $this->userCount( $email ) );
        $this->assertCount( 2, $this->outbox() );
        $_SERVER['REMOTE_ADDR'] = '192.0.2.78';
        $this->assertSame( array(), $this->graphql( self::subscribeQuery(), self::subscribeVariables( $this->newEmail( 'client2' ) ), $extension )['errors'], 'another caller' );
        unset( $_SERVER['REMOTE_ADDR'] );
    }

    public function testRateLimitedMutationLeavesOthers()
    {
        $extension = $this->extension( null, array( 'SubscribeLimitPerClient' => 2 ) );
        $a = $this->newEmail( 'batch-a' );
        $b = $this->newEmail( 'batch-b' );
        $c = $this->newEmail( 'batch-c' );
        $query = 'mutation ($v: String!) { a: newsletterSubscribe(email: "' . $a . '", lists: [{listId: ' . self::listObjectId() . '}], consentVersion: $v) { status }'
               . ' b: newsletterSubscribe(email: "' . $b . '", lists: [{listId: ' . self::listObjectId() . '}], consentVersion: $v) { status }'
               . ' c: newsletterSubscribe(email: "' . $c . '", lists: [{listId: ' . self::listObjectId() . '}], consentVersion: $v) { status } }';
        $answer = $this->graphql( $query, array( 'v' => '2026-11' ), $extension );
        $this->assertSame( array( 'status' => 'ACCEPTED' ), $answer['data']['a'] );
        $this->assertSame( array( 'status' => 'ACCEPTED' ), $answer['data']['b'] );
        $this->assertNull( $answer['data']['c'] );
        $this->assertSame( array( 'RATE_LIMITED' ), self::codes( $answer ) );
        $this->assertSame( array( 1, 1, 0 ), array( $this->userCount( $a ), $this->userCount( $b ), $this->userCount( $c ) ) );
    }

    public function testAuditHasNoAddress()
    {
        $email = $this->newEmail( 'audit' );
        $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ) + array( 'first' => 'Secretname' ) );
        $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email, 'old' ) );
        $names = array();
        foreach ( $this->audit as $record )
            $names[] = $record['name'];
        $this->assertSame( array( 'system.cjw_newsletter.graphql.mutation', 'system.cjw_newsletter.graphql.mutation.failed' ), $names );
        $this->assertSame( array( (int)self::listObjectId() ), $this->audit[0]['data']['after']['lists'] );
        $this->assertSame( 'ACCEPTED', $this->audit[0]['data']['after']['status'] );
        $this->assertSame( 'anonymous', $this->audit[0]['data']['after']['signed_in_by'] );
        $json = json_encode( $this->audit );
        $this->assertStringNotContainsString( 'example.invalid', $json );
        $this->assertStringNotContainsString( 'Secretname', $json );
        $hash = CjwNewsletterUser::fetchByEmail( $email )->attribute( 'hash' );
        $this->assertStringNotContainsString( $hash, $json );
    }

    // ------------------------------------------------------------------ the link of the mails

    public function testConfirmUrlInOptInMail()
    {
        $this->setIni( 'cjw_newsletter.ini', 'GraphQLSettings', 'ConfirmUrl', 'https://front.example.org/newsletter/confirm/{hash}' );
        $email = $this->newEmail( 'front' );
        $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ) );
        $hash = CjwNewsletterUser::fetchByEmail( $email )->attribute( 'hash' );
        $mails = $this->mails();
        $this->assertCount( 1, $mails );
        $this->assertStringContainsString( 'https://front.example.org/newsletter/confirm/' . $hash, $mails[0] );
        $this->assertStringNotContainsString( '/newsletter/configure/', $mails[0] );
        // the information mail of a known address too
        $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ) );
        $this->assertStringContainsString( 'https://front.example.org/newsletter/confirm/' . $hash, $this->mails()[1] );
    }

    public function testNoConfirmUrlLinksToSite()
    {
        $email = $this->newEmail( 'site' );
        $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ) );
        $hash = CjwNewsletterUser::fetchByEmail( $email )->attribute( 'hash' );
        $this->assertStringContainsString( '/newsletter/configure/' . $hash, $this->mails()[0] );
    }

    public function testFormMailIgnoresConfirmUrl()
    {
        $this->setIni( 'cjw_newsletter.ini', 'GraphQLSettings', 'ConfirmUrl', 'https://front.example.org/newsletter/confirm/{hash}' );
        $email = $this->newEmail( 'formsite' );
        ( new CjwNewsletterSignup( 'form', $this->limits() ) )->subscribe( array( 'email' => $email, 'lists' => array( self::listObjectId() => array() ),
                                                                              'consent_versions' => array( '2026-11' ), 'consent_ticked' => array( '2026-11' ) ) );
        $mail = $this->mails()[0];
        $this->assertStringContainsString( '/newsletter/configure/', $mail );
        $this->assertStringNotContainsString( 'front.example.org', $mail );
    }

    public function testInvalidConfirmUrlFallsBackToSite()
    {
        foreach ( array( 'http://front.example.org/confirm/{hash}', 'https://front.example.org/confirm/', 'javascript:alert(1)//{hash}' ) as $i => $url )
        {
            $this->assertSame( '', CjwNewsletterSignup::confirmUrl( $url ), $url );
            $this->setIni( 'cjw_newsletter.ini', 'GraphQLSettings', 'ConfirmUrl', $url );
            $email = $this->newEmail( 'invalid' . $i );
            $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ) );
            $mails = $this->mails();
            $this->assertStringContainsString( '/newsletter/configure/', end( $mails ), $url );
            $this->assertStringNotContainsString( 'front.example.org', end( $mails ), $url );
        }
        $this->assertSame( 'https://front.example.org/c/{hash}', CjwNewsletterSignup::confirmUrl( 'https://front.example.org/c/{hash}' ) );
    }

    // ------------------------------------------------------------------ confirm and unsubscribe

    protected static function confirmQuery()
    {
        return 'mutation ($hash: String!) { newsletterConfirm(hash: $hash) { status listIds } }';
    }

    protected static function unsubscribeQuery()
    {
        return 'mutation ($hash: String!) { newsletterUnsubscribe(hash: $hash) { status } }';
    }

    /** @return CjwNewsletterUser a person with a pending subscription to the test list, made through the API */
    protected function pendingPerson( $label )
    {
        $email = $this->newEmail( $label );
        $this->graphql( self::subscribeQuery(), self::subscribeVariables( $email ) );
        return CjwNewsletterUser::fetchByEmail( $email );
    }

    public function testConfirmPending()
    {
        $person = $this->pendingPerson( 'confirm' );
        $answer = $this->graphql( self::confirmQuery(), array( 'hash' => $person->attribute( 'hash' ) ) );
        $this->assertSame( array(), $answer['errors'] );
        $this->assertSame( array( 'status' => 'CONFIRMED', 'listIds' => array( (int)self::listObjectId() ) ), $answer['data']['newsletterConfirm'] );
        $this->assertContains( (int)$this->subscriptionRows( $person->attribute( 'email' ) )[0]['status'],
                               array( CjwNewsletterSubscription::STATUS_CONFIRMED, CjwNewsletterSubscription::STATUS_APPROVED ) );
        if ( CjwNewsletterMailPreferences::available() )
        {
            $actions = array();
            foreach ( $this->consentRows( $person->attribute( 'email' ) ) as $row )
                $actions[] = $row['action'];
            $this->assertSame( array( 'pending', 'on' ), $actions, 'the confirmation is recorded as the configure page records it' );
        }
        $again = $this->graphql( self::confirmQuery(), array( 'hash' => $person->attribute( 'hash' ) ) );
        $this->assertSame( 'CONFIRMED', $again['data']['newsletterConfirm']['status'], 'a second confirmation answers the same' );
    }

    public function testConfirmListsOnlyPublicIds()
    {
        $person = $this->pendingPerson( 'confirm-public' );
        $answer = $this->graphql( self::confirmQuery(), array( 'hash' => $person->attribute( 'hash' ) ), $this->extension( array( 987654 ) ) );
        $this->assertSame( array( 'status' => 'CONFIRMED', 'listIds' => array() ), $answer['data']['newsletterConfirm'] );
    }

    public function testUnsubscribeTwice()
    {
        $person = $this->newSubscriber( 'unsub' );
        $hash = $this->subscriptionOf( $person )->attribute( 'hash' );
        $before = count( $this->consentRows( $person->attribute( 'email' ) ) );
        foreach ( array( 1, 2 ) as $round )
        {
            $answer = $this->graphql( self::unsubscribeQuery(), array( 'hash' => $hash ) );
            $this->assertSame( array( 'newsletterUnsubscribe' => array( 'status' => 'UNSUBSCRIBED' ) ), $answer['data'], "round $round " . json_encode( $answer ) );
        }
        $this->assertSame( CjwNewsletterSubscription::STATUS_REMOVED_SELF, (int)$this->subscriptionRows( $person->attribute( 'email' ) )[0]['status'] );
        if ( CjwNewsletterMailPreferences::available() )
        {
            $rows = $this->consentRows( $person->attribute( 'email' ) );
            $this->assertCount( $before + 1, $rows, 'removed once' );
            $this->assertSame( 'off', end( $rows )['action'] );
        }
    }

    public function testUnknownHashNotFound()
    {
        foreach ( array( str_repeat( 'a', 32 ), 'not a hash', '' ) as $hash )
        {
            $this->assertSame( array( 'NOT_FOUND' ), self::codes( $this->graphql( self::confirmQuery(), array( 'hash' => $hash ) ) ), $hash );
            $this->assertSame( array( 'NOT_FOUND' ), self::codes( $this->graphql( self::unsubscribeQuery(), array( 'hash' => $hash ) ) ), $hash );
        }
    }

    public function testBlacklistedNotFound()
    {
        $person = $this->newSubscriber( 'hashblack' );
        $hash = $this->subscriptionOf( $person )->attribute( 'hash' );
        $this->blacklist( $person->attribute( 'email' ) );
        $this->assertSame( array( 'NOT_FOUND' ), self::codes( $this->graphql( self::confirmQuery(), array( 'hash' => $person->attribute( 'hash' ) ) ) ) );
        $this->assertSame( array( 'NOT_FOUND' ), self::codes( $this->graphql( self::unsubscribeQuery(), array( 'hash' => $hash ) ) ) );
    }

    public function testRemovedPersonNotFound()
    {
        $person = $this->newSubscriber( 'hashremoved', CjwNewsletterUser::STATUS_REMOVED_ADMIN );
        $hash = $this->subscriptionOf( $person )->attribute( 'hash' );
        $this->assertSame( array( 'NOT_FOUND' ), self::codes( $this->graphql( self::confirmQuery(), array( 'hash' => $person->attribute( 'hash' ) ) ) ) );
        $this->assertSame( array( 'NOT_FOUND' ), self::codes( $this->graphql( self::unsubscribeQuery(), array( 'hash' => $hash ) ) ) );
    }

    public function testHashPoliciesAndLimit()
    {
        $person = $this->newSubscriber( 'hashpolicy' );
        $hash = $this->subscriptionOf( $person )->attribute( 'hash' );
        CjwNewsletterGraphQLGuard::$policyChecker = function ( $user, $function ) { return $function === 'subscribe'; };
        $this->assertSame( array( 'FORBIDDEN' ), self::codes( $this->graphql( self::confirmQuery(), array( 'hash' => $person->attribute( 'hash' ) ) ) ) );
        $this->assertSame( array( 'FORBIDDEN' ), self::codes( $this->graphql( self::unsubscribeQuery(), array( 'hash' => $hash ) ) ) );
        CjwNewsletterGraphQLGuard::$policyChecker = null;
        $extension = $this->extension( null, array( 'HashLimitPerClient' => 3 ) );
        for ( $i = 0; $i < 3; $i++ )
            $this->assertSame( array( 'NOT_FOUND' ), self::codes( $this->graphql( self::confirmQuery(), array( 'hash' => str_repeat( 'b', 32 ) ), $extension ) ) );
        $this->assertSame( array( 'RATE_LIMITED' ), self::codes( $this->graphql( self::unsubscribeQuery(), array( 'hash' => $hash ), $extension ) ) );
        $this->assertSame( CjwNewsletterSubscription::STATUS_APPROVED, (int)$this->subscriptionOf( $person )->attribute( 'status' ), 'nothing changed' );
    }

    // ------------------------------------------------------------------ events

    protected function listen()
    {
        expGraphQLEventListener::reset();
        expGraphQLEventListener::$forceActive = true;
    }

    /** @return array[] the events noted so far, of the newsletter */
    protected function events()
    {
        $out = array();
        foreach ( expGraphQLEventListener::pending() as $event )
            if ( isset( $event['mutation'] ) && strpos( $event['mutation'], 'newsletter' ) === 0 )
                $out[] = $event;
        return $out;
    }

    public function testConfirmedThroughApiWritesEvent()
    {
        $person = $this->pendingPerson( 'event-api' );
        $this->listen();
        $this->graphql( self::confirmQuery(), array( 'hash' => $person->attribute( 'hash' ) ) );
        $events = $this->events();
        $this->assertCount( 1, $events );
        $this->assertSame( array( 'mutation', 'newsletterSubscriptionConfirmed', (int)self::listObjectId() ),
                           array( $events[0]['event'], $events[0]['mutation'], $events[0]['objectId'] ) );
        $this->assertStringNotContainsString( 'example.invalid', json_encode( $events ) );
        $this->assertStringNotContainsString( $person->attribute( 'hash' ), json_encode( $events ) );
    }

    public function testConfirmedThroughPageWritesEvent()
    {
        $person = $this->pendingPerson( 'event-page' );
        $this->listen();
        $this->loginAnonymous();
        $page = $this->runView( 'configure', array( $person->attribute( 'hash' ) ) );
        $this->assertViewOk( $page );
        $events = $this->events();
        $this->assertCount( 1, $events );
        $this->assertSame( 'newsletterSubscriptionConfirmed', $events[0]['mutation'] );
        $this->assertSame( (int)self::listObjectId(), $events[0]['objectId'] );
    }

    public function testRemovedWritesUnsubscribed()
    {
        $person = $this->newSubscriber( 'event-removed' );
        $this->listen();
        $this->graphql( self::unsubscribeQuery(), array( 'hash' => $this->subscriptionOf( $person )->attribute( 'hash' ) ) );
        $events = $this->events();
        $this->assertCount( 1, $events );
        $this->assertSame( 'newsletterUnsubscribed', $events[0]['mutation'] );
        $this->assertSame( (int)self::listObjectId(), $events[0]['objectId'] );
    }

    public function testPendingAndBulkWriteNothing()
    {
        $this->listen();
        $this->pendingPerson( 'event-pending' );
        $this->assertSame( array(), $this->events(), 'a pending sign-up is no event' );
        $person = $this->newSubscriber( 'event-bulk', CjwNewsletterUser::STATUS_PENDING, CjwNewsletterSubscription::STATUS_PENDING );
        $this->listen();
        CjwNewsletterExtensionPoints::beginBulk();
        $person->confirmAll();
        CjwNewsletterExtensionPoints::endBulk();
        $this->assertSame( array(), $this->events(), 'an import notes nothing' );
    }

    /** The kinds as the site registers them: the extension of the settings, with the test list public. */
    protected function registerKindsFromTheSettings()
    {
        if ( !interface_exists( 'expGraphQLEventExtension' ) || !method_exists( 'expGraphQLEventListener', 'packageEvent' ) )
            $this->markTestSkipped( 'the kernel has no event kinds of packages' );
        $this->setIni( 'cjw_newsletter.ini', 'GraphQLSettings', 'PublicListList', array( (string)self::listObjectId() ) );
        expGraphQLEventKinds::setCurrent( null );
        $known = array_keys( expGraphQLEventKinds::forSiteAccess()->known() );
        $this->assertContains( 'newsletter.subscription.confirmed', $known );
        $this->assertContains( 'newsletter.unsubscribed', $known );
    }

    /** @return array[] the package events of the newsletter noted so far */
    protected function packageEvents()
    {
        $out = array();
        foreach ( expGraphQLEventListener::pending() as $event )
            if ( strpos( (string)$event['event'], 'newsletter.' ) === 0 )
                $out[] = $event;
        return $out;
    }

    public function testConfirmThroughApiIsAPackageEvent()
    {
        $person = $this->pendingPerson( 'kind-api' );
        $this->registerKindsFromTheSettings();
        $this->listen();
        $this->graphql( self::confirmQuery(), array( 'hash' => $person->attribute( 'hash' ) ) );
        $events = $this->packageEvents();
        $this->assertCount( 1, $events );
        $this->assertSame( 'newsletter.subscription.confirmed', $events[0]['event'] );
        $this->assertSame( (int)self::listObjectId(), $events[0]['objectId'] );
        $this->assertSame( (int)self::listObjectId(), $events[0]['data']['listId'] );
        $this->assertContains( $events[0]['data']['status'], array( 'confirmed', 'approved' ) );
        $this->assertSame( array(), $this->events(), 'no mutation event besides it' );
        $this->assertStringNotContainsString( 'example.invalid', json_encode( $events ) );
    }

    public function testConfirmThroughThePageIsAPackageEvent()
    {
        $person = $this->pendingPerson( 'kind-page' );
        $this->registerKindsFromTheSettings();
        $this->listen();
        $this->loginAnonymous();
        $this->assertViewOk( $this->runView( 'configure', array( $person->attribute( 'hash' ) ) ) );
        $events = $this->packageEvents();
        $this->assertCount( 1, $events );
        $this->assertSame( 'newsletter.subscription.confirmed', $events[0]['event'] );
    }

    public function testUnsubscribeIsAPackageEvent()
    {
        $person = $this->newSubscriber( 'kind-unsub' );
        $this->registerKindsFromTheSettings();
        $this->listen();
        $this->graphql( self::unsubscribeQuery(), array( 'hash' => $this->subscriptionOf( $person )->attribute( 'hash' ) ) );
        $events = $this->packageEvents();
        $this->assertCount( 1, $events );
        $this->assertSame( 'newsletter.unsubscribed', $events[0]['event'] );
        $this->assertSame( array( 'listId' => (int)self::listObjectId(), 'status' => 'removed_self' ), $events[0]['data'] );
    }

    public function testSubscriptionEnumNamesTheKinds()
    {
        $this->registerKindsFromTheSettings();
        // the schema of the settings: both schema extensions of the package
        $schema = ( new expGraphQLSchemaBuilder( expGraphQLClassCatalogue::filtered( array(), array() ), new expGraphQLNaming( 'identifier' ),
                                                 expGraphQLSchemaExtensions::instances( array( 'CjwNewsletterGraphQLExtension', 'CjwNewsletterGraphQLEventKinds' ) ) ) )->schema();
        $enum = $schema->getType( 'ContentEventKind' );
        $this->assertNotNull( $enum );
        $values = array();
        foreach ( $enum->getValues() as $value )
            $values[] = $value->name;
        $this->assertContains( 'newsletter_subscription_confirmed', $values );
        $this->assertContains( 'newsletter_unsubscribed', $values );
    }
}
