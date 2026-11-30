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

    public function testRegisteredAsAHandler()
    {
        $this->assertMatchesRegularExpression( '/^Handlers\[\]=CjwNewsletterGraphQLHooks$/m', file_get_contents( dirname( __DIR__ ) . '/settings/cjw_newsletter.ini' ) );
    }
}
