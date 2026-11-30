<?php
/**
 * The subscription events for the GraphQL event journal: which change of status is an event, that the event names
 * the list and nothing of the person, and that an import notes nothing. No database (a fixture subscription, the
 * kernel's listener forced on, nothing written to the journal):
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterGraphQLHooksTest.php
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/graphql/cjwnewslettergraphqlhooks.php';

/** A subscription as the hook reads it. */
class cjwNewsletterGraphQLHooksTestSubscription
{
    public $values;

    public function __construct( array $values ) { $this->values = $values; }
    public function attribute( $name ) { return isset( $this->values[$name] ) ? $this->values[$name] : null; }
}

class cjwNewsletterGraphQLHooksTest extends TestCase
{
    /** @var callable|null the exception handler before the test (the kernel's cleanup handler may add one) */
    protected $exceptionHandler = null;

    protected function setUp(): void
    {
        if ( !class_exists( 'CjwNewsletterSubscription' ) )
            $this->markTestSkipped( 'the classes of cjw_newsletter are not autoloaded' );
        $this->exceptionHandler = set_exception_handler( null );
        set_exception_handler( $this->exceptionHandler );
        if ( class_exists( 'expGraphQLEventListener' ) )
        {
            expGraphQLEventListener::reset();
            expGraphQLEventListener::$forceActive = true;
        }
        // no package kinds unless a test registers them: the events are the kernel's "mutation"
        if ( class_exists( 'expGraphQLEventKinds' ) )
            expGraphQLEventKinds::setCurrent( expGraphQLEventKinds::fromExtensions( array() ) );
        CjwNewsletterGraphQLHooks::$packageEvents = null;
    }

    /** Registers the kinds of the newsletter's schema extension, with the test list public. */
    protected function registerKinds()
    {
        if ( !interface_exists( 'expGraphQLEventExtension' ) || !method_exists( 'expGraphQLEventListener', 'packageEvent' ) )
            $this->markTestSkipped( 'the kernel has no event kinds of packages' );
        $kinds = expGraphQLEventKinds::fromExtensions( array( new CjwNewsletterGraphQLEventKinds( array( 347 ) ) ) );
        $this->assertSame( array(), $kinds->refused() );
        expGraphQLEventKinds::setCurrent( $kinds );
        return $kinds;
    }

    protected function tearDown(): void
    {
        for ( $i = 0; $i < 10; $i++ )
        {
            $current = set_exception_handler( null );
            restore_exception_handler();
            if ( $current === $this->exceptionHandler )
                break;
            restore_exception_handler();
        }
        if ( class_exists( 'expGraphQLEventListener' ) )
        {
            expGraphQLEventListener::reset();
            expGraphQLEventListener::$forceActive = null;
        }
        if ( class_exists( 'expGraphQLEventKinds' ) )
            expGraphQLEventKinds::setCurrent( null );
        if ( class_exists( 'CjwNewsletterGraphQLHooks' ) )
            CjwNewsletterGraphQLHooks::$packageEvents = null;
    }

    protected static function subscription( $status )
    {
        return new cjwNewsletterGraphQLHooksTestSubscription( array( 'status' => $status, 'list_contentobject_id' => 347, 'newsletter_user_id' => 9,
                                                                     'hash' => 'secret-hash', 'email' => 'person@example.org' ) );
    }

    public function testWhichChangeIsAnEvent()
    {
        $pending = CjwNewsletterSubscription::STATUS_PENDING;
        $confirmed = CjwNewsletterSubscription::STATUS_CONFIRMED;
        $approved = CjwNewsletterSubscription::STATUS_APPROVED;
        $self = CjwNewsletterSubscription::STATUS_REMOVED_SELF;
        $admin = CjwNewsletterSubscription::STATUS_REMOVED_ADMIN;
        $this->assertSame( 'newsletterSubscriptionConfirmed', CjwNewsletterGraphQLHooks::eventName( $pending, $confirmed ) );
        $this->assertSame( 'newsletterSubscriptionConfirmed', CjwNewsletterGraphQLHooks::eventName( $pending, $approved ) );
        $this->assertSame( 'newsletterSubscriptionConfirmed', CjwNewsletterGraphQLHooks::eventName( null, $confirmed ), 'the own account address, subscribed at once' );
        $this->assertSame( 'newsletterSubscriptionConfirmed', CjwNewsletterGraphQLHooks::eventName( $self, $confirmed ), 'subscribed again' );
        $this->assertSame( 'newsletterUnsubscribed', CjwNewsletterGraphQLHooks::eventName( $confirmed, $self ) );
        $this->assertSame( 'newsletterUnsubscribed', CjwNewsletterGraphQLHooks::eventName( $approved, $admin ) );
        $this->assertNull( CjwNewsletterGraphQLHooks::eventName( $confirmed, $approved ), 'a change inside "active"' );
        $this->assertNull( CjwNewsletterGraphQLHooks::eventName( null, $pending ), 'pending' );
        $this->assertNull( CjwNewsletterGraphQLHooks::eventName( $pending, $self ), 'a pending one removed was never active' );
        $this->assertNull( CjwNewsletterGraphQLHooks::eventName( $self, $admin ) );
    }

    public function testEventNamesTheListAndNothingOfThePerson()
    {
        if ( !class_exists( 'expGraphQLEventListener' ) )
            $this->markTestSkipped( 'the kernel has no GraphQL event journal' );
        CjwNewsletterGraphQLHooks::subscriptionStatusChanged( self::subscription( CjwNewsletterSubscription::STATUS_CONFIRMED ), CjwNewsletterSubscription::STATUS_PENDING, false );
        $pending = expGraphQLEventListener::pending();
        $this->assertCount( 1, $pending );
        $this->assertSame( 'mutation', $pending[0]['event'] );
        $this->assertSame( 'newsletterSubscriptionConfirmed', $pending[0]['mutation'] );
        $this->assertSame( 347, $pending[0]['objectId'] );
        $json = json_encode( $pending );
        $this->assertStringNotContainsString( 'example.org', $json );
        $this->assertStringNotContainsString( 'secret-hash', $json );
    }

    public function testRemovedNotesUnsubscribed()
    {
        if ( !class_exists( 'expGraphQLEventListener' ) )
            $this->markTestSkipped( 'the kernel has no GraphQL event journal' );
        CjwNewsletterGraphQLHooks::subscriptionStatusChanged( self::subscription( CjwNewsletterSubscription::STATUS_REMOVED_SELF ), CjwNewsletterSubscription::STATUS_APPROVED, false );
        $pending = expGraphQLEventListener::pending();
        $this->assertCount( 1, $pending );
        $this->assertSame( 'newsletterUnsubscribed', $pending[0]['mutation'] );
    }

    public function testImportNotesNothing()
    {
        if ( !class_exists( 'expGraphQLEventListener' ) )
            $this->markTestSkipped( 'the kernel has no GraphQL event journal' );
        for ( $i = 0; $i < 5; $i++ )
            CjwNewsletterGraphQLHooks::subscriptionStatusChanged( self::subscription( CjwNewsletterSubscription::STATUS_CONFIRMED ), CjwNewsletterSubscription::STATUS_PENDING, true );
        $this->assertSame( array(), expGraphQLEventListener::pending() );
    }

    public function testNobodyListensNothingNoted()
    {
        if ( !class_exists( 'expGraphQLEventListener' ) )
            $this->markTestSkipped( 'the kernel has no GraphQL event journal' );
        expGraphQLEventListener::$forceActive = false;
        CjwNewsletterGraphQLHooks::subscriptionStatusChanged( self::subscription( CjwNewsletterSubscription::STATUS_CONFIRMED ), CjwNewsletterSubscription::STATUS_PENDING, false );
        $this->assertSame( array(), expGraphQLEventListener::pending() );
    }

    public function testTheClassesLoadOnEveryKernelWithTheGraphQLApi()
    {
        if ( !interface_exists( 'expGraphQLSchemaExtension' ) )
            $this->markTestSkipped( 'the kernel has no GraphQL API' );
        $this->assertTrue( class_exists( 'CjwNewsletterGraphQLExtension' ) );
        $this->assertTrue( class_exists( 'CjwNewsletterGraphQLEventKinds' ) );
        $extension = new CjwNewsletterGraphQLExtension( null, array( 347 ) );
        $kinds = new CjwNewsletterGraphQLEventKinds( array( 347 ) );
        $this->assertInstanceOf( 'expGraphQLSchemaExtension', $kinds );
        if ( interface_exists( 'expGraphQLEventExtension' ) )
        {
            $this->assertNotInstanceOf( 'expGraphQLEventExtension', $extension, 'the main extension does not need the newer interface' );
            $this->assertInstanceOf( 'expGraphQLEventExtension', $kinds );
        }
        else
            $this->assertSame( 'CjwNewsletterGraphQLEventKindsBase', get_class( $kinds ), 'an alias of the base without the interface' );
        $this->assertTrue( $kinds->isAvailable() );
        $this->assertFalse( ( new CjwNewsletterGraphQLEventKinds( array() ) )->isAvailable(), 'available only with a public list' );
        $this->assertSame( array(), $kinds->queryFields( new expGraphQLTypes( function () { return null; } ) ), 'it adds nothing to the schema' );
        $this->assertMatchesRegularExpression( '/^SchemaExtensionList\[\]=CjwNewsletterGraphQLEventKinds$/m', file_get_contents( dirname( __DIR__ ) . '/settings/graphql.ini.append.php' ) );
    }

    public function testTheExtensionDeclaresBothKinds()
    {
        if ( !interface_exists( 'expGraphQLEventExtension' ) )
            $this->markTestSkipped( 'the kernel has no event kinds of packages' );
        $extension = new CjwNewsletterGraphQLEventKinds( array( 347 ) );
        $this->assertInstanceOf( 'expGraphQLEventExtension', $extension );
        $declared = $extension->eventKinds();
        $this->assertSame( array( 'newsletter.subscription.confirmed', 'newsletter.unsubscribed' ), array_keys( $declared ) );
        foreach ( $declared as $kind => $definition )
        {
            $this->assertSame( '', expGraphQLEventKinds::problem( $kind, $definition ), $kind );
            $this->assertTrue( $definition['object'], "$kind: bound to the list, so only who may read it hears it" );
            $this->assertSame( array( 'listId' => 'int', 'status' => 'string' ), $definition['fields'], "$kind: ids and states, nothing of the person" );
        }
        $this->assertSame( array( 'newsletter.subscription.confirmed', 'newsletter.unsubscribed' ), array_keys( $this->registerKinds()->known() ) );
        $none = expGraphQLEventKinds::fromExtensions( array( new CjwNewsletterGraphQLEventKinds( array() ) ) );
        $this->assertSame( array(), $none->known(), 'no public list: the extension is not available, its kinds are unknown' );
    }

    public function testConfirmedIsAPackageEventWithTheListAndItsStatus()
    {
        $this->registerKinds();
        CjwNewsletterGraphQLHooks::subscriptionStatusChanged( self::subscription( CjwNewsletterSubscription::STATUS_APPROVED ), CjwNewsletterSubscription::STATUS_PENDING, false );
        $pending = expGraphQLEventListener::pending();
        $this->assertCount( 1, $pending );
        $this->assertSame( 'newsletter.subscription.confirmed', $pending[0]['event'] );
        $this->assertSame( 347, $pending[0]['objectId'] );
        $this->assertSame( array( 'listId' => 347, 'status' => 'approved' ), $pending[0]['data'] );
        $this->assertArrayNotHasKey( 'mutation', $pending[0], 'not also a mutation event' );
        $json = json_encode( $pending );
        $this->assertStringNotContainsString( 'example.org', $json );
        $this->assertStringNotContainsString( 'secret-hash', $json );
    }

    public function testUnsubscribedIsAPackageEvent()
    {
        $this->registerKinds();
        CjwNewsletterGraphQLHooks::subscriptionStatusChanged( self::subscription( CjwNewsletterSubscription::STATUS_REMOVED_ADMIN ), CjwNewsletterSubscription::STATUS_CONFIRMED, false );
        $pending = expGraphQLEventListener::pending();
        $this->assertCount( 1, $pending );
        $this->assertSame( 'newsletter.unsubscribed', $pending[0]['event'] );
        $this->assertSame( array( 'listId' => 347, 'status' => 'removed_admin' ), $pending[0]['data'] );
    }

    public function testImportNotesNoPackageEvent()
    {
        $this->registerKinds();
        CjwNewsletterGraphQLHooks::subscriptionStatusChanged( self::subscription( CjwNewsletterSubscription::STATUS_CONFIRMED ), CjwNewsletterSubscription::STATUS_PENDING, true );
        $this->assertSame( array(), expGraphQLEventListener::pending() );
    }

    public function testFallbackToTheMutationEventWhenTheKindIsNotRegistered()
    {
        if ( !class_exists( 'expGraphQLEventListener' ) )
            $this->markTestSkipped( 'the kernel has no GraphQL event journal' );
        // setUp leaves no kind registered (no public list, or a kernel without package kinds)
        CjwNewsletterGraphQLHooks::subscriptionStatusChanged( self::subscription( CjwNewsletterSubscription::STATUS_CONFIRMED ), CjwNewsletterSubscription::STATUS_PENDING, false );
        $pending = expGraphQLEventListener::pending();
        $this->assertCount( 1, $pending );
        $this->assertSame( array( 'mutation', 'newsletterSubscriptionConfirmed' ), array( $pending[0]['event'], $pending[0]['mutation'] ) );
    }

    public function testFallbackToTheMutationEventWhenSwitchedOff()
    {
        $this->registerKinds();
        CjwNewsletterGraphQLHooks::$packageEvents = false;
        CjwNewsletterGraphQLHooks::subscriptionStatusChanged( self::subscription( CjwNewsletterSubscription::STATUS_REMOVED_SELF ), CjwNewsletterSubscription::STATUS_CONFIRMED, false );
        $pending = expGraphQLEventListener::pending();
        $this->assertCount( 1, $pending );
        $this->assertSame( array( 'mutation', 'newsletterUnsubscribed' ), array( $pending[0]['event'], $pending[0]['mutation'] ) );
    }

    public function testRegisteredAsAHandler()
    {
        $this->assertMatchesRegularExpression( '/^Handlers\[\]=CjwNewsletterGraphQLHooks$/m', file_get_contents( dirname( __DIR__ ) . '/settings/cjw_newsletter.ini' ) );
    }
}
