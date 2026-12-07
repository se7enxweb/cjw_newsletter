<?php
/**
 * The base of the package's live tests of the sign-up, the consent and the GraphQL API: the kernel's live newsletter
 * test case (tests/tests/extension/cjw_newsletter/cjwNewsletterTestCase.php: the installed site, throwaway
 * nltest-*@example.invalid data, the file transport), plus the settings, rate counters and GraphQL harness these
 * tests share. Without that test case (a kernel without it) every test is skipped.
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

$cjwNewsletterKernelCase = dirname( __DIR__, 3 ) . '/tests/tests/extension/cjw_newsletter/cjwNewsletterTestCase.php';
if ( !class_exists( 'cjwNewsletterTestCase', false ) && is_file( $cjwNewsletterKernelCase ) )
    require_once $cjwNewsletterKernelCase;
unset( $cjwNewsletterKernelCase );

if ( !class_exists( 'cjwNewsletterTestCase', false ) )
{
    abstract class cjwNewsletterSignupLiveCase extends PHPUnit\Framework\TestCase
    {
        protected function setUp(): void
        {
            $this->markTestSkipped( 'the kernel has no live newsletter test case (tests/tests/extension/cjw_newsletter/cjwNewsletterTestCase.php)' );
        }
    }
    return;
}

abstract class cjwNewsletterSignupLiveCase extends cjwNewsletterTestCase
{
    /** @var string the rate counters of this test */
    protected $rateDir = null;

    /** @var array[] the audit records of the GraphQL contexts of this test */
    protected $audit = array();

    public function setUp(): void
    {
        parent::setUp();
        $this->rateDir = 'var/tmp/nltest-rate-' . getmypid() . '-' . mt_rand();
        $this->audit = array();
        // a known state: the shipped consent off unless a test sets one, no confirmation address, no public list
        $this->consent( '', '' );
        $this->setIni( 'cjw_newsletter.ini', 'GraphQLSettings', 'ConfirmUrl', '' );
        // the hand-written fields, also on a kernel where the operation catalogue serves them: their resolvers are what
        // both answer with (cjwNewsletterApiOperationsTest covers the catalogue's side)
        if ( class_exists( 'CjwNewsletterGraphQLExtension' ) )
            CjwNewsletterGraphQLExtension::$handWritten = true;
        // no package event kinds unless a test registers them (the registry is kept per request, and a test run is one)
        if ( class_exists( 'expGraphQLEventKinds' ) )
            expGraphQLEventKinds::setCurrent( expGraphQLEventKinds::fromExtensions( array() ) );
    }

    public function tearDown(): void
    {
        if ( class_exists( 'CjwNewsletterGraphQLGuard' ) )
            CjwNewsletterGraphQLGuard::$policyChecker = null;
        if ( class_exists( 'CjwNewsletterGraphQLExtension' ) )
        {
            CjwNewsletterGraphQLExtension::$readChecker = null;
            CjwNewsletterGraphQLExtension::$handWritten = null;
        }
        if ( class_exists( 'expGraphQLEventListener' ) )
        {
            expGraphQLEventListener::reset();
            expGraphQLEventListener::$forceActive = null;
            expGraphQLEventListener::$journal = null;
        }
        if ( class_exists( 'expGraphQLEventKinds' ) )
            expGraphQLEventKinds::setCurrent( null );
        while ( class_exists( 'CjwNewsletterExtensionPoints' ) && CjwNewsletterExtensionPoints::inBulk() )
            CjwNewsletterExtensionPoints::endBulk();
        if ( $this->rateDir !== null && is_dir( $this->rateDir ) )
        {
            foreach ( glob( $this->rateDir . '/*/*' ) as $file )
                @unlink( $file );
            foreach ( glob( $this->rateDir . '/*' ) as $dir )
                @rmdir( $dir );
            @rmdir( $this->rateDir );
        }
        parent::tearDown();
    }

    // ------------------------------------------------------------------ settings

    /** The consent of the siteaccess, and of single lists (list object id => version / text). */
    protected function consent( $version, $text, array $listVersions = array(), array $listTexts = array() )
    {
        $this->setIni( 'cjw_newsletter.ini', 'ConsentSettings', 'Version', $version );
        $this->setIni( 'cjw_newsletter.ini', 'ConsentSettings', 'Text', $text );
        $this->setIni( 'cjw_newsletter.ini', 'ConsentSettings', 'ListVersion', $listVersions );
        $this->setIni( 'cjw_newsletter.ini', 'ConsentSettings', 'ListText', $listTexts );
    }

    /** @return CjwNewsletterSignupLimits counted in this test's directory */
    protected function limits( array $settings = array() )
    {
        return new CjwNewsletterSignupLimits( new expGraphQLRateLimiter( $this->rateDir ), $settings );
    }

    // ------------------------------------------------------------------ data

    /** @return array[] action, source, wording of the consent log rows of an address, oldest first */
    protected function consentRows( $email )
    {
        $db = eZDB::instance();
        return (array)$db->arrayQuery( "SELECT action, source, wording FROM expmail_consent_log WHERE email = '" . $db->escapeString( strtolower( $email ) ) . "' OR email = '"
                                       . $db->escapeString( $email ) . "' ORDER BY id" );
    }

    /** @return array[] the subscriptions of an address: list, status, consent_version, consent_channel */
    protected function subscriptionRows( $email )
    {
        $db = eZDB::instance();
        return (array)$db->arrayQuery( 'SELECT s.list_contentobject_id, s.status, s.consent_version, s.consent_channel, s.hash FROM cjwnl_subscription s, cjwnl_user u'
                                       . " WHERE s.newsletter_user_id = u.id AND LOWER( u.email ) = '" . $db->escapeString( strtolower( $email ) ) . "' ORDER BY s.id" );
    }

    /** @return int newsletter users with the address */
    protected function userCount( $email )
    {
        $db = eZDB::instance();
        $rows = $db->arrayQuery( "SELECT COUNT(*) AS c FROM cjwnl_user WHERE LOWER( email ) = '" . $db->escapeString( strtolower( trim( $email ) ) ) . "'" );
        return (int)$rows[0]['c'];
    }

    /** @return string[] the texts of the mails written so far */
    protected function mails()
    {
        $out = array();
        foreach ( $this->outbox() as $file )
            $out[] = quoted_printable_decode( $this->mailText( $file ) );
        return $out;
    }

    /** Puts an address on the newsletter blacklist. */
    protected function blacklist( $email )
    {
        $item = CjwNewsletterBlacklistItem::create( $email, 'nltest' );
        $item->store();
    }

    // ------------------------------------------------------------------ GraphQL

    /** Skips without the kernel's GraphQL API and its library. */
    protected function needGraphQL()
    {
        if ( !class_exists( 'expGraphQL' ) || !interface_exists( 'expGraphQLMutationExtension' ) )
            $this->markTestSkipped( 'the kernel has no GraphQL API with mutation extensions (Exponential 6.0.15 or later)' );
        if ( !expGraphQL::loadLibrary() )
        {
            if ( getenv( 'CI' ) )
                $this->fail( 'webonyx/graphql-php is not installed (composer.json requires it)' );
            $this->markTestSkipped( 'webonyx/graphql-php is not installed; set GRAPHQL_LIBRARY_PATH' );
        }
        $this->setIni( 'graphql.ini', 'GraphQLSettings', 'MutationsEnabled', 'enabled' );
        $this->setIni( 'graphql.ini', 'GraphQLSettings', 'AnonymousMutations', 'disabled' );
    }

    /** @return CjwNewsletterGraphQLExtension with the test list public and this test's counters */
    protected function extension( ?array $public = null, array $limits = array() )
    {
        return new CjwNewsletterGraphQLExtension( $this->limits( $limits ), $public === null ? array( self::listObjectId() ) : $public );
    }

    /** @return expGraphQLSchemaBuilder with no content class and the newsletter's extension */
    protected function builder( CjwNewsletterGraphQLExtension $extension )
    {
        return new expGraphQLSchemaBuilder( expGraphQLClassCatalogue::filtered( array(), array() ), new expGraphQLNaming( 'identifier' ), array( $extension ) );
    }

    /** @return expGraphQLContext an anonymous POST, or another sign-in mode */
    protected function context( $mode = null, $method = 'POST', $user = null )
    {
        $mode = $mode === null ? expGraphQLContext::AUTH_ANONYMOUS : $mode;
        if ( $user === null )
        {
            $anonymousId = (int)eZINI::instance()->variable( 'UserSettings', 'AnonymousUserID' );
            $user = $mode === expGraphQLContext::AUTH_ANONYMOUS ? eZUser::fetch( $anonymousId ) : eZUser::fetchByName( 'admin' );
        }
        $repository = new expGraphQLRepository( expGraphQLClassCatalogue::filtered( array(), array() ), array( 'ClassList' => array(), 'ExcludedClassList' => array() ) );
        $ctx = new expGraphQLContext( $user, $mode, $repository );
        $ctx->httpMethod = $method;
        $test = $this;
        $ctx->auditor = function ( $action, $name, array $data, $id ) use ( $test ) { $test->recordAudit( $action, $name, $data ); return null; };
        $ctx->cacheExpirer = function () {};
        return $ctx;
    }

    public function recordAudit( $action, $name, array $data )
    {
        $this->audit[] = array( 'action' => $action, 'name' => $name, 'data' => $data );
    }

    /**
     * Runs a query on the schema with the newsletter's extension, as the user of the context (the current user too,
     * as at the end point). $server true: through the kernel's end point code (expGraphQLServer::execute()), which
     * checks every mutation operation with expGraphQLMutations::refusal() before any resolver runs; false: the
     * schema itself, so the newsletter's resolvers and guard decide.
     *
     * @return array data, errors (message, code)
     */
    protected function graphql( $query, ?array $variables = null, $extension = null, $ctx = null, $server = false )
    {
        $extension = $extension === null ? $this->extension() : $extension;
        $ctx = $ctx === null ? $this->context() : $ctx;
        if ( $ctx->user instanceof eZUser )
            eZUser::setCurrentlyLoggedInUser( $ctx->user, (int)$ctx->user->attribute( 'contentobject_id' ) );
        try
        {
            if ( $server )
            {
                $raw = ( new expGraphQLServer( $this->builder( $extension ) ) )->execute( $query, $variables, null, $ctx );
                $answer = array( 'data' => isset( $raw['data'] ) ? $raw['data'] : null, 'errors' => array() );
                foreach ( isset( $raw['errors'] ) ? $raw['errors'] : array() as $error )
                    $answer['errors'][] = array( 'message' => $error['message'], 'code' => isset( $error['extensions']['code'] ) ? $error['extensions']['code'] : '?' );
                return $answer;
            }
            $ctx->operationType = strpos( ltrim( $query ), 'mutation' ) === 0 ? 'mutation' : 'query';
            $result = \GraphQL\GraphQL::executeQuery( $this->builder( $extension )->schema(), $query, null, $ctx, $variables );
            $answer = array( 'data' => $result->data, 'errors' => array() );
            foreach ( $result->errors as $error )
            {
                $previous = $error->getPrevious();
                $answer['errors'][] = array( 'message' => $error->getMessage(),
                                             'code' => $previous instanceof expGraphQLError ? $previous->errorCode() : ( $previous !== null ? 'INTERNAL: ' . $previous->getMessage() : 'GRAPHQL' ) );
            }
            return $answer;
        }
        finally
        {
            $this->reinstallCollector();
            $this->loginAdmin();
        }
    }

    /** @return string[] the codes of the errors of an answer */
    protected static function codes( array $answer )
    {
        $codes = array();
        foreach ( $answer['errors'] as $error )
            $codes[] = $error['code'];
        return $codes;
    }

    /** The subscribe mutation for an address and the test list. */
    protected static function subscribeQuery( $alias = '' )
    {
        return 'mutation ($email: String!, $lists: [NewsletterListChoice!]!, $version: String!, $interests: [Int!], $first: String) { '
             . ( $alias !== '' ? $alias . ': ' : '' )
             . 'newsletterSubscribe(email: $email, lists: $lists, consentVersion: $version, interestIds: $interests, firstName: $first) { status } }';
    }

    protected static function subscribeVariables( $email, $version = '2026-11', ?array $lists = null )
    {
        return array( 'email' => $email, 'version' => $version, 'lists' => $lists === null ? array( array( 'listId' => self::listObjectId() ) ) : $lists );
    }
}
