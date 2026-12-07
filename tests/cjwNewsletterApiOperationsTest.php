<?php
/**
 * The feature set newsletter (CjwNewsletterApiOperations) against the hand-written GraphQL fields it replaces
 * (CjwNewsletterGraphQLExtension): the same root fields with the same arguments, descriptions and types, the same
 * Newsletter* types printed byte for byte, the same answers and errors for the same requests, and one definition
 * only on a kernel with the operation catalogue. No database: the requests tested are those answered before any
 * newsletter table is read. Run in a kernel tree with the operation catalogue:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterApiOperationsTest.php
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

foreach ( array( 'classes/signup/cjwnewslettersignup.php', 'classes/graphql/cjwnewslettergraphqlguard.php',
                 'classes/graphql/cjwnewslettergraphqlextension.php', 'classes/api/cjwnewsletterapioperations.php' ) as $file )
{
    if ( interface_exists( 'expGraphQLMutationExtension' ) )
        require_once dirname( __DIR__ ) . '/' . $file;
}

class cjwNewsletterApiOperationsTest extends TestCase
{
    /** The root fields of the newsletter, by kind. */
    const FIELDS = array( 'query' => array( 'newsletterLists' ),
                          'mutation' => array( 'newsletterSubscribe', 'newsletterConfirm', 'newsletterUnsubscribe' ) );

    /** The root fields the set added later, on the catalogue only (no hand-written field before them). */
    const LATER = array( 'query' => array( 'newsletterEditions', 'newsletterPreferences', 'newsletterStats', 'newsletterStatsSend' ),
                         'mutation' => array( 'newsletterPreferencesSet' ) );

    /** The operations for editors only: never listed to the public */
    const EDITORS = array( 'newsletter.stats', 'newsletter.statsSend' );

    /** @var array settings changed by a test: array( file, group, name, old value or null ) */
    protected $changed = array();

    /** @var array the audit records of the requests */
    public $audit = array();

    /** @var callable|null the exception handler before the test (the kernel's cleanup handler may add one) */
    protected $exceptionHandler = null;

    protected function setUp(): void
    {
        $this->exceptionHandler = set_exception_handler( null );
        set_exception_handler( $this->exceptionHandler );
        if ( !class_exists( 'CjwNewsletterApiOperations' ) || !CjwNewsletterApiOperations::kernelServes() )
            $this->markTestSkipped( 'the kernel has no operation catalogue that serves fields of an extension' );
        if ( !expGraphQL::loadLibrary() )
        {
            if ( getenv( 'CI' ) )
                $this->fail( 'webonyx/graphql-php is not installed' );
            $this->markTestSkipped( 'webonyx/graphql-php is not installed; set GRAPHQL_LIBRARY_PATH' );
        }
        $this->setIni( 'graphql.ini', 'GraphQLSettings', 'MutationsEnabled', 'enabled' );
        $this->setIni( 'graphql.ini', 'GraphQLSettings', 'AnonymousMutations', 'disabled' );
        $this->audit = array();
    }

    protected function tearDown(): void
    {
        foreach ( array_reverse( $this->changed ) as $change )
        {
            list( $file, $group, $name, $old ) = $change;
            $ini = eZINI::instance( $file );
            if ( $old === null )
                $ini->removeSetting( $group, $name );
            else
                $ini->setVariable( $group, $name, $old );
        }
        $this->changed = array();
        CjwNewsletterGraphQLGuard::$policyChecker = null;
        CjwNewsletterGraphQLExtension::$handWritten = null;
        CjwNewsletterApiOperations::$current = null;
        if ( class_exists( 'expApiOperationCatalogue' ) )
            expApiOperationCatalogue::reset();
        // the handlers the kernel added on the way (the cleanup handler of eZExecution), not left to the next test
        for ( $i = 0; $i < 10; $i++ )
        {
            $current = set_exception_handler( null );
            restore_exception_handler();
            if ( $current === $this->exceptionHandler )
                break;
            restore_exception_handler();
        }
    }

    protected function setIni( $file, $group, $name, $value )
    {
        $ini = eZINI::instance( $file );
        $this->changed[] = array( $file, $group, $name, $ini->hasVariable( $group, $name ) ? $ini->variable( $group, $name ) : null );
        $ini->setVariable( $group, $name, $value );
    }

    // ------------------------------------------------------------------ helpers

    /** @return CjwNewsletterGraphQLExtension the resolvers with the list 347 public */
    protected static function handWritten()
    {
        return new CjwNewsletterGraphQLExtension( null, array( 347 ) );
    }

    /** @return expApiOperationCatalogue the set newsletter alone */
    protected static function catalogue()
    {
        $provider = new CjwNewsletterApiOperations( self::handWritten() );
        CjwNewsletterApiOperations::$current = $provider;
        return new expApiOperationCatalogue( array( $provider ), expApiOperationCatalogue::reservedPaths(), expApiOperationCatalogue::reservedSchemas() );
    }

    /** @return GraphQL\Type\Schema the schema of the hand-written fields */
    protected static function before()
    {
        return ( new expGraphQLSchemaBuilder( expGraphQLClassCatalogue::filtered( array(), array() ), new expGraphQLNaming( 'identifier' ),
                                              array( self::handWritten() ) ) )->schema();
    }

    /** @return GraphQL\Type\Schema the schema of the catalogue */
    protected static function after()
    {
        return ( new expGraphQLSchemaBuilder( expGraphQLClassCatalogue::filtered( array(), array() ), new expGraphQLNaming( 'identifier' ),
                                              array( new expApiOperationGraphQLExtension( self::catalogue(), array( null, false ) ) ) ) )->schema();
    }

    /**
     * @param GraphQL\Type\Definition\FieldDefinition $field
     * @return string the field as a client sees it: description, arguments with their types, descriptions and defaults,
     *         its type and deprecation
     */
    protected static function signature( $field )
    {
        $lines = array( $field->name . ': ' . $field->getType() . ' | ' . $field->description . ' | ' . ( $field->deprecationReason ?? '' ) );
        foreach ( $field->args as $arg )
            $lines[] = '  ' . $arg->name . ': ' . $arg->getType() . ' | ' . $arg->description . ' | '
                       . ( $arg->defaultValueExists() ? json_encode( $arg->defaultValue ) : '-' );
        return implode( "\n", $lines );
    }

    /**
     * @param GraphQL\Type\Schema $schema
     * @return array name => the printed type, for every type of the newsletter
     */
    protected static function newsletterTypes( $schema )
    {
        $types = array();
        foreach ( $schema->getTypeMap() as $name => $type )
        {
            if ( strpos( $name, 'Newsletter' ) === 0 )
                $types[$name] = GraphQL\Utils\SchemaPrinter::printType( $type );
        }
        ksort( $types );
        return $types;
    }

    /** @return expGraphQLContext an anonymous request, its audit recorded here */
    protected function context( $mode = null, $method = 'POST' )
    {
        $user = new eZUser( array( 'contentobject_id' => 10 ) );
        $ctx = new expGraphQLContext( $user, $mode === null ? expGraphQLContext::AUTH_ANONYMOUS : $mode,
                                      new expGraphQLRepository( expGraphQLClassCatalogue::filtered( array(), array() ),
                                                                array( 'ClassList' => array(), 'ExcludedClassList' => array() ) ) );
        $ctx->httpMethod = $method;
        $ctx->requestId = 'req-1';
        $test = $this;
        $ctx->auditor = function ( $action, $name, array $data, $id ) use ( $test ) {
            unset( $data['after']['request_id'] );
            $test->audit[] = array( $action, $name, $data );
            return null;
        };
        return $ctx;
    }

    // ------------------------------------------------------------------ tests

    public function testTheSetIsValidAndNamesTheFieldsAsBefore()
    {
        $catalogue = self::catalogue();
        $this->assertSame( array(), $catalogue->errors() );
        $names = array();
        foreach ( $catalogue->operations() as $operation )
        {
            $names[$operation['kind']][] = $operation['name'];
            if ( in_array( $operation['id'], self::EDITORS, true ) )
            {
                $this->assertSame( array( 'newsletter', 'statistics' ), $operation['policy'], $operation['id'] . ': editors only' );
                $this->assertTrue( $operation['internal'], $operation['id'] . ': never to a public request' );
            }
            else
                $this->assertSame( 'public', $operation['policy'], $operation['id'] . ': open to anonymous callers, the guard decides' );
            $this->assertSame( $operation['kind'] === 'query' ? 'read' : 'graphql:write', $operation['scope'], $operation['id'] );
        }
        sort( $names['mutation'] );
        sort( $names['query'] );
        ksort( $names );
        $expected = array_merge_recursive( self::FIELDS, self::LATER );
        sort( $expected['mutation'] );
        sort( $expected['query'] );
        ksort( $expected );
        $this->assertSame( $expected, $names );
        $extension = new expApiOperationGraphQLExtension( $catalogue, array( null, false ) );
        $open = $extension->anonymousMutationFields();
        sort( $open );
        $this->assertSame( $expected['mutation'], $open, 'the mutations an anonymous caller may send: those of before and the preferences by hash' );
        $this->assertSame( self::handWritten()->anonymousMutationFields(), array( 'newsletterSubscribe', 'newsletterConfirm', 'newsletterUnsubscribe' ) );
    }

    public function testTheSchemaIsTheOneOfTheHandWrittenFields()
    {
        $before = self::before();
        $after = self::after();
        foreach ( self::FIELDS as $kind => $fields )
        {
            $rootBefore = $kind === 'query' ? $before->getQueryType() : $before->getMutationType();
            $rootAfter = $kind === 'query' ? $after->getQueryType() : $after->getMutationType();
            foreach ( $fields as $name )
                $this->assertSame( self::signature( $rootBefore->getField( $name ) ), self::signature( $rootAfter->getField( $name ) ), $name );
        }
        $typesBefore = self::newsletterTypes( $before );
        $this->assertSame( array( 'NewsletterConfirmPayload', 'NewsletterConsent', 'NewsletterInterest', 'NewsletterList', 'NewsletterListChoice',
                                  'NewsletterOutputFormat', 'NewsletterSignupPayload', 'NewsletterSignupStatus', 'NewsletterUnsubscribePayload' ),
                           array_keys( $typesBefore ) );
        $this->assertSame( $typesBefore, array_intersect_key( self::newsletterTypes( $after ), $typesBefore ), 'every type of the newsletter, printed' );
    }

    public function testTheSameRequestsGetTheSameAnswers()
    {
        $requests = array(
            // no newsletter/subscribe: no list, nothing read
            array( '{ newsletterLists { id name } }', null, 'POST', false ),
            // a mutation sent with GET
            array( 'mutation { newsletterSubscribe(email: "a@example.invalid", lists: [{ listId: 347 }], consentVersion: "1") { status } }', null, 'GET', true ),
            // a key without graphql:write
            array( 'mutation { newsletterConfirm(hash: "0123456789abcdef") { status listIds } }', expGraphQLContext::AUTH_API_KEY, 'POST', true ),
            // a session without the form token
            array( 'mutation { newsletterUnsubscribe(hash: "0123456789abcdef") { status } }', expGraphQLContext::AUTH_SESSION, 'POST', true ),
            // no policy newsletter/unsubscribe
            array( 'mutation { newsletterUnsubscribe(hash: "0123456789abcdef") { status } }', null, 'POST', false ),
            // a type error, before any resolver
            array( 'mutation { newsletterSubscribe(email: "a@example.invalid", lists: [{ outputFormatIds: [1] }], consentVersion: "1") { status } }', null, 'POST', true ),
        );
        foreach ( $requests as $i => $request )
        {
            list( $query, $mode, $method, $policy ) = $request;
            CjwNewsletterGraphQLGuard::$policyChecker = function () use ( $policy ) { return $policy; };
            $answers = array();
            $audits = array();
            foreach ( array( 'before' => self::before(), 'after' => self::after() ) as $side => $schema )
            {
                $this->audit = array();
                $ctx = $this->context( $mode, $method );
                $ctx->apiKeyScopes = $mode === expGraphQLContext::AUTH_API_KEY ? array( 'graphql:read' ) : null;
                $ctx->apiKeyId = $mode === expGraphQLContext::AUTH_API_KEY ? 7 : null;
                $answers[$side] = json_encode( GraphQL\GraphQL::executeQuery( $schema, $query, null, $ctx )->toArray() );
                $audits[$side] = $this->audit;
            }
            $this->assertSame( $answers['before'], $answers['after'], "request $i: the same JSON" );
            $this->assertSame( $audits['before'], $audits['after'], "request $i: the same audit" );
        }
        $this->assertStringContainsString( '"DISABLED"', $this->disabledAnswer(), 'mutations switched off keep their code' );
    }

    /** @return string the answer of a mutation with mutations switched off in the siteaccess, through the catalogue */
    protected function disabledAnswer()
    {
        $this->setIni( 'graphql.ini', 'GraphQLSettings', 'MutationsEnabled', 'disabled' );
        CjwNewsletterGraphQLGuard::$policyChecker = function () { return true; };
        $schema = self::after();
        $ctx = $this->context();
        if ( $schema->getMutationType() === null )
            return '"DISABLED"'; // the kernel leaves the mutation type out: nothing to call
        return json_encode( GraphQL\GraphQL::executeQuery( $schema, 'mutation { newsletterConfirm(hash: "0123456789abcdef") { status } }', null, $ctx )->toArray() );
    }

    public function testOverRestARefusalKeepsItsCodeAndGetsAStatus()
    {
        $catalogue = self::catalogue();
        CjwNewsletterGraphQLGuard::$policyChecker = function () { return false; };
        $anonymous = new eZUser( array( 'contentobject_id' => 10 ) );
        $call = new expApiOperationCall( array(), $anonymous, null, true, expApiOperationCall::TRANSPORT_REST, 'https://www.example.com' );
        try
        {
            $catalogue->run( 'newsletter.unsubscribe', array( 'hash' => '0123456789abcdef' ), $call );
            $this->fail( 'refused without newsletter/unsubscribe' );
        }
        catch ( expApiProblem $problem )
        {
            $this->assertSame( 403, $problem->status );
            $this->assertSame( 'forbidden', $problem->problemCode );
            $this->assertSame( 'FORBIDDEN', $problem->graphqlCode() );
        }
        // over REST the request is made of the call: anonymous unless a key or a token signed it in, never a session
        $ctx = CjwNewsletterApiOperations::context( $call );
        $this->assertSame( expGraphQLContext::AUTH_ANONYMOUS, $ctx->authMode );
        $this->assertSame( 'POST', $ctx->httpMethod );
        $this->assertSame( array(), $this->callLists( $catalogue, $call ), 'no subscribe policy: no list, as over GraphQL' );
        $console = new expApiOperationCall( array( 'method' => 'GET' ), $anonymous, null, false, expApiOperationCall::TRANSPORT_CONSOLE );
        $this->assertSame( expGraphQLContext::AUTH_CONSOLE, CjwNewsletterApiOperations::context( $console )->authMode );
        // the input is checked as GraphQL checked it: an explicit null is an absent optional argument
        try
        {
            $catalogue->run( 'newsletter.subscribe', array( 'email' => 'a@example.invalid', 'lists' => array( array( 'listId' => 347, 'outputFormatIds' => null ) ),
                                                            'consentVersion' => '1', 'interestIds' => null, 'salutation' => null, 'firstName' => null,
                                                            'lastName' => null ), $call );
            $this->fail( 'refused without newsletter/subscribe' );
        }
        catch ( expApiProblem $problem )
        {
            $this->assertSame( 403, $problem->status, 'the guard refused, not the input check' );
        }
    }

    protected function callLists( expApiOperationCatalogue $catalogue, expApiOperationCall $call )
    {
        $call = clone $call;
        return $catalogue->run( 'newsletter.lists', array(), $call );
    }

    public function testTheLaterOperations()
    {
        $catalogue = self::catalogue();
        $anonymous = new eZUser( array( 'contentobject_id' => 10 ) );
        $visible = array_keys( $catalogue->visibleTo( $anonymous, true )->operations() );
        foreach ( self::EDITORS as $id )
            $this->assertNotContains( $id, $visible, "$id is never listed to a public request" );
        $this->assertContains( 'newsletter.preferences', $visible );
        // the guard decides as for confirm and unsubscribe: no newsletter/configure, no preferences
        CjwNewsletterGraphQLGuard::$policyChecker = function () { return false; };
        $call = new expApiOperationCall( array(), $anonymous, null, true, expApiOperationCall::TRANSPORT_REST, 'https://www.example.com' );
        foreach ( array( 'newsletter.preferences' => array( 'hash' => '0123456789abcdef' ),
                         'newsletter.preferencesSet' => array( 'hash' => '0123456789abcdef', 'lists' => array() ) ) as $id => $input )
        {
            try
            {
                $catalogue->run( $id, $input, clone $call );
                $this->fail( "$id ran without newsletter/configure" );
            }
            catch ( expApiProblem $problem )
            {
                $this->assertSame( 403, $problem->status, $id );
            }
        }
        $this->assertSame( array( 'items' => array(), 'total' => 0, 'offset' => 0, 'limit' => 20 ), $catalogue->run( 'newsletter.editions', array(), clone $call ),
                           'no newsletter/archive: no edition' );
        $this->assertSame( 'a***@example.com', CjwNewsletterGraphQLExtension::maskAddress( 'anna@example.com' ) );
        $this->assertSame( '***', CjwNewsletterGraphQLExtension::maskAddress( 'nobody' ) );
        // the statistics: totals and links, never a person
        $report = array( 'id' => 5, 'edition' => array( 'object_id' => 61, 'name' => 'May' ), 'list' => array( 'object_id' => 347, 'name' => 'News' ),
                         'status' => 3, 'channel' => 'email', 'created' => 1796400000, 'finished' => 0, 'tracking_enabled' => true, 'sent' => 10,
                         'delivered' => 9, 'bounced' => 1, 'opens' => 7, 'unique_opens' => 5, 'clicks' => 3, 'unique_clicks' => 2, 'open_rate' => 55.6,
                         'click_rate' => 22.2, 'unsubscribes' => 1, 'bounce_rate' => 10.0, 'counted_people' => 6,
                         'links' => array( array( 'id' => 1, 'url' => 'https://www.example.com/a', 'position' => 1, 'clicks' => 3, 'unique_clicks' => 2,
                                                  'share' => 100.0, 'object' => null ) ), 'days' => array() );
        $shape = CjwNewsletterApiOperations::statsShape( $report );
        $this->assertNull( $shape['finished'] );
        $this->assertSame( array( 'url' => 'https://www.example.com/a', 'position' => 1, 'clicks' => 3, 'uniqueClicks' => 2, 'share' => 100.0 ), $shape['links'][0] );
        $operation = $catalogue->operation( 'newsletter.statsSend' );
        $this->assertSame( array(), expJsonSchemaValidator::validate( json_decode( json_encode( $shape ), true ), $catalogue->resolvable( $operation['output'] ) ) );
    }

    public function testOneDefinitionOnAKernelWithTheCatalogue()
    {
        $this->assertTrue( CjwNewsletterApiOperations::kernelServes() );
        $this->assertFalse( self::handWritten()->isAvailable(), 'the hand-written fields step aside' );
        CjwNewsletterGraphQLExtension::$handWritten = true;
        $this->assertSame( class_exists( 'CjwNewsletterList' ), self::handWritten()->isAvailable(), 'unless a test asks for them' );
        CjwNewsletterGraphQLExtension::$handWritten = null;
        $this->assertFalse( ( new CjwNewsletterApiOperations( new CjwNewsletterGraphQLExtension( null, array() ) ) )->isAvailable(), 'no public list: no set' );
        $ini = file_get_contents( dirname( __DIR__ ) . '/settings/rest.ini.append.php' );
        $this->assertStringContainsString( 'ProviderList[]=CjwNewsletterApiOperations', $ini );
        $this->assertStringContainsString( 'EnabledSetList[]=newsletter', $ini );
    }
}

?>
