<?php
/**
 * The limits of newsletter sign-ups (cjw_newsletter.ini [GraphQLSettings]), counted with the rate limiter of the
 * kernel's GraphQL API in its own counters (the identities start with "cjwnl-", so they never meet the kernel's):
 *
 *  - per address: the opt-in and information mails one address gets in a window (SubscribeLimitPerAddress), on the
 *    form and on the API; the address is counted by its SHA-256 hash, never by itself. Over the limit no mail goes
 *    out and the answer stays the same.
 *  - per caller of the API: sign-ups (SubscribeLimitPerClient) and confirm/unsubscribe calls (HashLimitPerClient)
 *    of one IP address, user or API key.
 *
 * Without the kernel's rate limiter (a kernel without the GraphQL API) nothing is limited. A limit of 0 is off.
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage signup
 */
class CjwNewsletterSignupLimits
{
    /** The settings and their defaults. */
    const DEFAULTS = array( 'SubscribeLimitPerClient' => 10, 'SubscribeLimitPerClientWindow' => 3600,
                            'SubscribeLimitPerAddress' => 3, 'SubscribeLimitPerAddressWindow' => 86400,
                            'HashLimitPerClient' => 30, 'HashLimitPerClientWindow' => 3600 );

    /** @var expGraphQLRateLimiter|null */
    protected $limiter;

    /** @var array */
    protected $settings;

    /**
     * @param expGraphQLRateLimiter|object|null $limiter anything with hit( identity, limit, window ); null: no limits
     * @param array $settings the names of DEFAULTS; missing ones take the default
     */
    public function __construct( $limiter, array $settings = array() )
    {
        $this->limiter = $limiter;
        $this->settings = array();
        foreach ( self::DEFAULTS as $name => $default )
            $this->settings[$name] = isset( $settings[$name] ) && is_numeric( $settings[$name] ) ? (int)$settings[$name] : $default;
    }

    /**
     * @return self the limits of the current siteaccess, counted in the installation's var/cache/graphql/rate
     */
    public static function fromSettings()
    {
        $settings = array();
        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        foreach ( array_keys( self::DEFAULTS ) as $name )
            if ( $ini->hasVariable( 'GraphQLSettings', $name ) )
                $settings[$name] = $ini->variable( 'GraphQLSettings', $name );
        $limiter = null;
        if ( class_exists( 'expGraphQLRateLimiter' ) )
            $limiter = new expGraphQLRateLimiter( expGraphQLRateLimiter::directoryOf( class_exists( 'expGraphQL' ) ? expGraphQL::rootDir() : eZSys::rootDir() ) );
        return new self( $limiter, $settings );
    }

    /**
     * Counts a mail to an address, unless the address is over its limit.
     *
     * @param string $email
     * @return bool the mail may go out
     */
    public function addressAllowed( $email )
    {
        if ( $this->limiter === null )
            return true;
        $hit = $this->limiter->hit( self::addressIdentity( $email ), $this->settings['SubscribeLimitPerAddress'], $this->settings['SubscribeLimitPerAddressWindow'] );
        return !empty( $hit['allowed'] );
    }

    /**
     * Counts a call of an API caller.
     *
     * @param string $identity ip:<address>, user:<id> or key:<id> (clientIdentity())
     * @param string $kind subscribe or hash
     * @return array allowed, limit, remaining, reset (seconds until the window ends)
     */
    public function clientHit( $identity, $kind )
    {
        if ( $this->limiter === null )
            return array( 'allowed' => true, 'limit' => 0, 'remaining' => 0, 'reset' => 0 );
        $prefix = $kind === 'hash' ? 'Hash' : 'Subscribe';
        return $this->limiter->hit( 'cjwnl-client:' . ( $kind === 'hash' ? 'hash' : 'subscribe' ) . ':' . $identity,
                                    $this->settings[$prefix . 'LimitPerClient'], $this->settings[$prefix . 'LimitPerClientWindow'] );
    }

    /**
     * @param string $email
     * @return string the counter of an address: its hash, never the address
     */
    public static function addressIdentity( $email )
    {
        return 'cjwnl-address:' . hash( 'sha256', strtolower( trim( (string)$email ) ) );
    }

    /**
     * @param expGraphQLContext $ctx
     * @return string who calls: key:<id> for an API key, user:<id> for a signed-in user, else ip:<address>
     */
    public static function clientIdentity( $ctx )
    {
        if ( !empty( $ctx->apiKeyId ) )
            return 'key:' . (int)$ctx->apiKeyId;
        if ( $ctx->isSignedIn() && $ctx->user instanceof eZUser )
            return 'user:' . (int)$ctx->user->attribute( 'contentobject_id' );
        return 'ip:' . ( isset( $_SERVER['REMOTE_ADDR'] ) ? (string)$_SERVER['REMOTE_ADDR'] : '' );
    }
}

?>
