<?php
/**
 * The limits of newsletter sign-ups with the kernel's rate limiter in a directory of the test, without a database:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSignupLimitsTest.php
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/signup/cjwnewslettersignuplimits.php';

class cjwNewsletterSignupLimitsTest extends TestCase
{
    /** @var string */
    protected $dir;

    protected function setUp(): void
    {
        if ( !class_exists( 'expGraphQLRateLimiter' ) )
            $this->markTestSkipped( 'the kernel has no GraphQL rate limiter' );
        $this->dir = sys_get_temp_dir() . '/cjwnl-limits-' . getmypid() . '-' . mt_rand();
    }

    protected function tearDown(): void
    {
        if ( $this->dir !== null && is_dir( $this->dir ) )
        {
            foreach ( glob( $this->dir . '/*/*' ) as $file )
                @unlink( $file );
            foreach ( glob( $this->dir . '/*' ) as $sub )
                @rmdir( $sub );
            @rmdir( $this->dir );
        }
    }

    protected function limits( array $settings = array() )
    {
        return new CjwNewsletterSignupLimits( new expGraphQLRateLimiter( $this->dir ), $settings );
    }

    /** @return string every file name and content of the counters */
    protected function counters()
    {
        $text = '';
        foreach ( glob( $this->dir . '/*/*' ) as $file )
            $text .= $file . "\n" . file_get_contents( $file ) . "\n";
        return $text;
    }

    public function testFourthMailForAddressIsRefused()
    {
        $limits = $this->limits( array( 'SubscribeLimitPerAddress' => 3, 'SubscribeLimitPerAddressWindow' => 86400 ) );
        $this->assertTrue( $limits->addressAllowed( 'a@example.org' ) );
        $this->assertTrue( $limits->addressAllowed( 'a@example.org' ) );
        $this->assertTrue( $limits->addressAllowed( 'a@example.org' ) );
        $this->assertFalse( $limits->addressAllowed( 'a@example.org' ) );
        $this->assertTrue( $limits->addressAllowed( 'b@example.org' ), 'another address counts on its own' );
    }

    public function testAddressKeyIsHashed()
    {
        $this->limits()->addressAllowed( 'secret.person@example.org' );
        $this->assertNotSame( '', $this->counters() );
        $this->assertStringNotContainsString( 'secret', $this->counters() );
        $this->assertStringNotContainsString( 'example.org', $this->counters() );
        $this->assertSame( 'cjwnl-address:' . hash( 'sha256', 'secret.person@example.org' ), CjwNewsletterSignupLimits::addressIdentity( ' Secret.Person@Example.org ' ) );
    }

    public function testCaseAndSpaceSameCounter()
    {
        $limits = $this->limits( array( 'SubscribeLimitPerAddress' => 2 ) );
        $this->assertTrue( $limits->addressAllowed( 'known@example.org' ) );
        $this->assertTrue( $limits->addressAllowed( 'Known@Example.org ' ) );
        $this->assertFalse( $limits->addressAllowed( ' KNOWN@example.org' ) );
    }

    public function testZeroSwitchesOff()
    {
        $limits = $this->limits( array( 'SubscribeLimitPerAddress' => 0, 'SubscribeLimitPerClient' => 0 ) );
        for ( $i = 0; $i < 20; $i++ )
        {
            $this->assertTrue( $limits->addressAllowed( 'a@example.org' ) );
            $this->assertTrue( $limits->clientHit( 'ip:192.0.2.1', 'subscribe' )['allowed'] );
        }
    }

    public function testNoLimiterAllowsAll()
    {
        $limits = new CjwNewsletterSignupLimits( null, array( 'SubscribeLimitPerAddress' => 1, 'SubscribeLimitPerClient' => 1 ) );
        for ( $i = 0; $i < 5; $i++ )
        {
            $this->assertTrue( $limits->addressAllowed( 'a@example.org' ) );
            $this->assertTrue( $limits->clientHit( 'ip:192.0.2.1', 'subscribe' )['allowed'] );
        }
    }

    public function testClientLimit()
    {
        $limits = $this->limits( array( 'SubscribeLimitPerClient' => 10, 'SubscribeLimitPerClientWindow' => 3600 ) );
        for ( $i = 0; $i < 10; $i++ )
            $this->assertTrue( $limits->clientHit( 'ip:192.0.2.1', 'subscribe' )['allowed'], "call $i" );
        $hit = $limits->clientHit( 'ip:192.0.2.1', 'subscribe' );
        $this->assertFalse( $hit['allowed'] );
        $this->assertGreaterThan( 0, $hit['reset'] );
        $this->assertTrue( $limits->clientHit( 'ip:192.0.2.2', 'subscribe' )['allowed'], 'another caller' );
        $this->assertTrue( $limits->clientHit( 'ip:192.0.2.1', 'hash' )['allowed'], 'the hash calls count on their own' );
    }

    public function testHashLimit()
    {
        $limits = $this->limits( array( 'HashLimitPerClient' => 30 ) );
        for ( $i = 0; $i < 30; $i++ )
            $this->assertTrue( $limits->clientHit( 'user:14', 'hash' )['allowed'] );
        $this->assertFalse( $limits->clientHit( 'user:14', 'hash' )['allowed'] );
    }

    public function testDefaults()
    {
        $this->assertSame( array( 'SubscribeLimitPerClient' => 10, 'SubscribeLimitPerClientWindow' => 3600, 'SubscribeLimitPerAddress' => 3,
                                  'SubscribeLimitPerAddressWindow' => 86400, 'HashLimitPerClient' => 30, 'HashLimitPerClientWindow' => 3600 ),
                           CjwNewsletterSignupLimits::DEFAULTS );
    }
}
