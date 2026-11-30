<?php
/**
 * The guard of the newsletter mutations against the kernel's rules of every mutation (expGraphQLMutations::refusal()):
 * for a signed-in caller both answer the same for every combination of the request fields they read, so the guard
 * goes red when the kernel's rules change; an anonymous caller passes the guard while AnonymousMutations is off; a
 * caller without the newsletter policy is refused. No database (a fixture context, the policy check replaced):
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterGraphQLGuardTest.php
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/graphql/cjwnewslettergraphqlguard.php';

class cjwNewsletterGraphQLGuardTest extends TestCase
{
    /** @var array setting => value before the test */
    protected $changed = array();

    /** @var array[] the audit records */
    protected $audit = array();

    public static function setUpBeforeClass(): void
    {
        if ( !class_exists( 'expGraphQL' ) || !interface_exists( 'expGraphQLMutationExtension' ) )
            self::markTestSkipped( 'the kernel has no GraphQL API with mutation extensions (Exponential 6.0.15 or later)' );
        if ( !expGraphQL::loadLibrary() )
        {
            if ( getenv( 'CI' ) )
                self::fail( 'webonyx/graphql-php is not installed (composer.json requires it)' );
            self::markTestSkipped( 'webonyx/graphql-php is not installed; set GRAPHQL_LIBRARY_PATH' );
        }
    }

    protected function setUp(): void
    {
        CjwNewsletterGraphQLGuard::$policyChecker = function () { return true; };
        $this->audit = array();
    }

    protected function tearDown(): void
    {
        foreach ( $this->changed as $name => $value )
        {
            if ( $value === null )
                expGraphQL::ini()->removeSetting( 'GraphQLSettings', $name );
            else
                expGraphQL::ini()->setVariable( 'GraphQLSettings', $name, $value );
        }
        $this->changed = array();
        CjwNewsletterGraphQLGuard::$policyChecker = null;
    }

    protected function setting( $name, $value )
    {
        if ( !array_key_exists( $name, $this->changed ) )
            $this->changed[$name] = expGraphQL::setting( $name );
        expGraphQL::ini()->setVariable( 'GraphQLSettings', $name, $value );
    }

    protected function context( $mode, $method = 'POST', $scopes = null, $token = false )
    {
        $repository = new expGraphQLRepository( expGraphQLClassCatalogue::filtered( array(), array() ), array( 'ClassList' => array(), 'ExcludedClassList' => array() ) );
        $ctx = new expGraphQLContext( null, $mode, $repository );
        $ctx->httpMethod = $method;
        $ctx->apiKeyScopes = $scopes;
        $ctx->apiKeyId = $mode === expGraphQLContext::AUTH_API_KEY ? 3 : null;
        $ctx->formTokenChecked = $token;
        $test = $this;
        $ctx->auditor = function ( $action, $name, array $data, $id ) use ( $test ) { $test->record( $action, $name, $data ); return null; };
        return $ctx;
    }

    public function record( $action, $name, array $data )
    {
        $this->audit[] = array( $action, $name, $data );
    }

    public function testParityWithKernelForSignedInUsers()
    {
        $this->setting( 'AnonymousMutations', 'disabled' );
        $cases = 0;
        foreach ( array( 'enabled', 'disabled' ) as $enabled )
        {
            $this->setting( 'MutationsEnabled', $enabled );
            foreach ( array( 'GET', 'POST' ) as $method )
                foreach ( array( expGraphQLContext::AUTH_TOKEN, expGraphQLContext::AUTH_API_KEY, expGraphQLContext::AUTH_SESSION ) as $mode )
                    foreach ( array( null, array( 'graphql:read' ), array( 'graphql:read', 'graphql:write' ) ) as $scopes )
                        foreach ( array( false, true ) as $token )
                        {
                            $kernel = expGraphQLMutations::refusal( $this->context( $mode, $method, $scopes, $token ) );
                            $guard = CjwNewsletterGraphQLGuard::refusal( $this->context( $mode, $method, $scopes, $token ), 'subscribe', 'newsletterSubscribe' );
                            $this->assertSame( $kernel, $guard, "$enabled $method $mode " . json_encode( $scopes ) . ' token ' . ( $token ? 'yes' : 'no' ) );
                            $cases++;
                        }
        }
        $this->assertSame( 72, $cases );
    }

    public function testAnonymousPostAllowedWhileAnonymousMutationsAreOff()
    {
        $this->setting( 'MutationsEnabled', 'enabled' );
        $this->setting( 'AnonymousMutations', 'disabled' );
        $this->assertNotNull( expGraphQLMutations::refusal( $this->context( expGraphQLContext::AUTH_ANONYMOUS ) ), 'the kernel refuses an anonymous content mutation' );
        $this->assertNull( CjwNewsletterGraphQLGuard::refusal( $this->context( expGraphQLContext::AUTH_ANONYMOUS ), 'subscribe', 'newsletterSubscribe' ) );
    }

    public function testAnonymousGetAndSwitchedOffRefused()
    {
        $this->setting( 'MutationsEnabled', 'enabled' );
        $this->assertSame( expGraphQLError::BAD_USER_INPUT, CjwNewsletterGraphQLGuard::refusal( $this->context( expGraphQLContext::AUTH_ANONYMOUS, 'GET' ), 'subscribe' )[1] );
        $this->setting( 'MutationsEnabled', 'disabled' );
        $this->assertSame( expGraphQLError::DISABLED, CjwNewsletterGraphQLGuard::refusal( $this->context( expGraphQLContext::AUTH_ANONYMOUS ), 'subscribe' )[1] );
    }

    public function testMissingPolicyForbidden()
    {
        $this->setting( 'MutationsEnabled', 'enabled' );
        $asked = array();
        CjwNewsletterGraphQLGuard::$policyChecker = function ( $user, $function ) use ( &$asked ) { $asked[] = $function; return $function !== 'unsubscribe'; };
        $this->assertNull( CjwNewsletterGraphQLGuard::refusal( $this->context( expGraphQLContext::AUTH_ANONYMOUS ), 'configure', 'newsletterConfirm' ) );
        $refusal = CjwNewsletterGraphQLGuard::refusal( $this->context( expGraphQLContext::AUTH_ANONYMOUS ), 'unsubscribe', 'newsletterUnsubscribe' );
        $this->assertSame( expGraphQLError::FORBIDDEN, $refusal[1] );
        $this->assertStringContainsString( 'unsubscribe', $refusal[0] );
        $this->assertSame( array( 'configure', 'unsubscribe' ), $asked );
        $last = end( $this->audit );
        $this->assertSame( array( 'event', CjwNewsletterGraphQLGuard::AUDIT_FAILED ), array( $last[0], $last[1] ) );
        $this->assertSame( 'policy', $last[2]['reason'] );
        $this->assertSame( 'newsletterUnsubscribe', $last[2]['after']['mutation'] );
    }

    public function testRefusalsAreAuditedExceptSwitchedOff()
    {
        $this->setting( 'MutationsEnabled', 'enabled' );
        CjwNewsletterGraphQLGuard::refusal( $this->context( expGraphQLContext::AUTH_SESSION ), 'subscribe', 'newsletterSubscribe' );
        $this->assertCount( 1, $this->audit );
        $this->assertSame( 'form_token', $this->audit[0][2]['reason'] );
        $this->setting( 'MutationsEnabled', 'disabled' );
        CjwNewsletterGraphQLGuard::refusal( $this->context( expGraphQLContext::AUTH_SESSION ), 'subscribe', 'newsletterSubscribe' );
        $this->assertCount( 1, $this->audit, 'switched off is not audited, as in the kernel' );
    }
}
