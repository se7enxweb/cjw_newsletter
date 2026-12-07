<?php
/**
 * The feature set newsletter (doc/newsletter-api.md) of the Exponential API contract: the newsletter sign-up for
 * headless front ends, on the operation catalogue under the names the GraphQL API had before (doc/graphql.md):
 *
 *   GET  /api/content/v1/newsletter/lists        Query.newsletterLists           the lists offered for sign-up
 *   POST /api/content/v1/newsletter/subscribe    Mutation.newsletterSubscribe    double opt-in sign-up
 *   POST /api/content/v1/newsletter/confirm      Mutation.newsletterConfirm      the confirmation link of the opt-in mail
 *   POST /api/content/v1/newsletter/unsubscribe  Mutation.newsletterUnsubscribe  the unsubscribe link of a newsletter
 *   GET  /api/content/v1/newsletter/editions     Query.newsletterEditions        the editions sent to public lists (archive)
 *   GET  /api/content/v1/newsletter/preferences/{hash}  Query.newsletterPreferences  a subscriber's choices, by the configure link
 *   POST /api/content/v1/newsletter/preferences  Mutation.newsletterPreferencesSet  change them (the page newsletter/configure)
 *   GET  /api/content/v1/newsletter/stats        Query.newsletterStats           editors: the sends with their numbers
 *   GET  /api/content/v1/newsletter/stats/{sendId}  Query.newsletterStatsSend    editors: one send with its links
 *
 * The later five exist on the catalogue only (no hand-written GraphQL fields). The statistics are totals, never a
 * person (CjwNewsletterStatisticsReport), for holders of newsletter/statistics.
 *
 * One contract: the field names, arguments, type names, nullability and error codes are those of the hand-written
 * fields of CjwNewsletterGraphQLExtension, which step aside on a kernel with this catalogue (the parity test
 * tests/cjwNewsletterApiOperationsTest.php compares both). The rules stay where they were: the answers, guard, limits
 * and audit are CjwNewsletterGraphQLExtension's resolvers and CjwNewsletterGraphQLGuard, run with the GraphQL request
 * (expApiOperationCall::$context) or, over REST, with a request made of the call (signed in by a header only).
 *
 * The set is switched on by settings/rest.ini.append.php of this extension and answers only where
 * cjw_newsletter.ini [GraphQLSettings] PublicListList[] names a list, as before: without one it adds nothing.
 *
 * Only on an Exponential kernel whose catalogue serves fields an extension defined before (expApiOperationCall has
 * $context); elsewhere this file defines nothing and the hand-written fields serve.
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage api
 */

if ( interface_exists( 'expApiOperationProvider' ) )
{

class CjwNewsletterApiOperations implements expApiOperationProvider
{
    /** The GraphQL code of a refusal => array( HTTP status, problem code ) over REST. */
    const STATUSES = array(
        'DISABLED' => array( 503, 'disabled' ),
        'BAD_USER_INPUT' => array( 400, 'bad_request' ),
        'FORBIDDEN' => array( 403, 'forbidden' ),
        'NOT_FOUND' => array( 404, 'not_found' ),
        'RATE_LIMITED' => array( 429, 'rate_limited' ),
    );

    /** @var CjwNewsletterGraphQLExtension|null the resolvers (tests give their own limits and lists) */
    protected $resolvers;

    /**
     * @param CjwNewsletterGraphQLExtension|null $resolvers null: the settings'
     */
    public function __construct( $resolvers = null )
    {
        $this->resolvers = $resolvers;
    }

    /**
     * @return bool the kernel's catalogue serves fields an extension defined before: the hand-written fields step aside
     */
    public static function kernelServes()
    {
        return interface_exists( 'expApiOperationProvider' ) && class_exists( 'expApiOperationCall' )
               && property_exists( 'expApiOperationCall', 'context' ) && class_exists( 'expGraphQLContext' );
    }

    public function set()
    {
        return 'newsletter';
    }

    public function description()
    {
        return 'Newsletter: the lists a site offers, double opt-in subscribe, confirm and unsubscribe, the archive of editions, a subscriber\'s preferences, statistics for editors.';
    }

    public function version()
    {
        return '1';
    }

    public function isAvailable()
    {
        return self::kernelServes() && $this->resolvers()->listsConfigured();
    }

    /**
     * @return CjwNewsletterGraphQLExtension
     */
    public function resolvers()
    {
        if ( $this->resolvers === null )
            $this->resolvers = new CjwNewsletterGraphQLExtension();
        return $this->resolvers;
    }

    public function schemas()
    {
        $int = array( 'type' => 'integer' );
        $string = array( 'type' => 'string' );
        $number = array( 'type' => 'number', 'description' => 'Percent, one decimal.' );
        $ref = function ( $name ) { return array( '$ref' => '#/components/schemas/' . $name ); };
        $named = function ( $description ) use ( $int, $string ) {
            return array( 'type' => 'object', 'description' => $description, 'required' => array( 'id', 'name' ),
                          'properties' => array( 'id' => $int, 'name' => $string ) );
        };
        return array(
            'NewsletterOutputFormat' => $named( 'An output format of a newsletter list (html, text ...).' ),
            'NewsletterInterest' => $named( 'An interest a newsletter list offers.' ),
            'NewsletterConsent' => array( 'type' => 'object', 'description' => 'The consent text a sign-up shows, and its version, which the sign-up names.',
                                          'required' => array( 'version', 'text' ), 'properties' => array( 'version' => $string, 'text' => $string ) ),
            'NewsletterList' => array(
                'type' => 'object',
                'description' => 'A newsletter list this site offers for sign-up.',
                'required' => array( 'id', 'name', 'description', 'outputFormats', 'interests', 'consent' ),
                'properties' => array(
                    'id' => array( 'type' => 'integer', 'description' => 'The content object id of the list.' ),
                    'name' => $string,
                    'description' => array( 'type' => array( 'string', 'null' ), 'description' => 'The short description as plain text.' ),
                    'outputFormats' => array( 'type' => 'array', 'items' => $ref( 'NewsletterOutputFormat' ) ),
                    'interests' => array( 'type' => 'array', 'items' => $ref( 'NewsletterInterest' ) ),
                    'consent' => $ref( 'NewsletterConsent' ),
                ),
            ),
            // an argument only: GraphQL keeps the name it had (no suffix Input)
            'NewsletterListChoice' => array(
                'type' => 'object',
                'x-graphql-name' => 'NewsletterListChoice',
                'description' => 'A list to sign up to, with the output formats wanted (default: the list\'s first).',
                'required' => array( 'listId' ),
                'properties' => array( 'listId' => $int,
                                       'outputFormatIds' => array( 'type' => array( 'array', 'null' ), 'items' => $int ) ),
            ),
            'NewsletterSignupStatus' => array(
                'type' => 'string',
                'description' => 'ACCEPTED: an opt-in or information mail is on its way, when the address may get one. SUBSCRIBED: the own account address of the caller, subscribed at once.',
                'enum' => array( CjwNewsletterSignup::ACCEPTED, CjwNewsletterSignup::SUBSCRIBED ),
            ),
            'NewsletterSignupPayload' => array( 'type' => 'object', 'required' => array( 'status' ),
                                                'properties' => array( 'status' => $ref( 'NewsletterSignupStatus' ) ) ),
            'NewsletterConfirmPayload' => array( 'type' => 'object', 'required' => array( 'status', 'listIds' ), 'properties' => array(
                'status' => array( 'type' => 'string', 'description' => 'CONFIRMED' ),
                'listIds' => array( 'type' => 'array', 'items' => $int, 'description' => 'The public lists the person is subscribed to now.' ) ) ),
            'NewsletterUnsubscribePayload' => array( 'type' => 'object', 'required' => array( 'status' ), 'properties' => array(
                'status' => array( 'type' => 'string', 'description' => 'UNSUBSCRIBED' ) ) ),
            'NewsletterEdition' => array( 'type' => 'object', 'description' => 'An edition sent to a public list.',
                'required' => array( 'sendId', 'editionId', 'listId', 'listName', 'subject', 'sent', 'archiveUrl' ),
                'properties' => array( 'sendId' => $int, 'editionId' => $int, 'listId' => $int, 'listName' => $string, 'subject' => $string,
                                       'sent' => array( 'type' => array( 'string', 'null' ), 'description' => 'ISO 8601: when the send finished.' ),
                                       'archiveUrl' => array( 'type' => 'string', 'description' => 'The web version (newsletter/archive).' ) ) ),
            'NewsletterEditionPage' => array( 'type' => 'object', 'required' => array( 'items', 'total', 'offset', 'limit' ),
                'properties' => array( 'items' => array( 'type' => 'array', 'items' => $ref( 'NewsletterEdition' ) ), 'total' => $int, 'offset' => $int, 'limit' => $int ) ),
            'NewsletterSubscriptionChoice' => array( 'type' => 'object', 'required' => array( 'listId', 'listName', 'status', 'outputFormatIds' ),
                'properties' => array( 'listId' => $int, 'listName' => $string,
                                       'status' => array( 'type' => 'string', 'enum' => array( 'pending', 'confirmed', 'approved', 'removed_self', 'removed_admin', 'bounced_soft', 'bounced_hard', 'blacklisted' ) ),
                                       'outputFormatIds' => array( 'type' => 'array', 'items' => $int ) ) ),
            'NewsletterInterestChoice' => array( 'type' => 'object', 'required' => array( 'id', 'name', 'listName', 'picked' ),
                'properties' => array( 'id' => $int, 'name' => $string, 'listName' => $string, 'picked' => array( 'type' => 'boolean' ) ) ),
            'NewsletterPreferences' => array( 'type' => 'object', 'description' => 'A subscriber\'s choices on the public lists; the address masked.',
                'required' => array( 'email', 'confirmed', 'salutation', 'firstName', 'lastName', 'subscriptions', 'interests' ),
                'properties' => array( 'email' => $string, 'confirmed' => array( 'type' => 'boolean' ), 'salutation' => array( 'type' => array( 'integer', 'null' ) ),
                                       'firstName' => $string, 'lastName' => $string,
                                       'subscriptions' => array( 'type' => 'array', 'items' => $ref( 'NewsletterSubscriptionChoice' ) ),
                                       'interests' => array( 'type' => 'array', 'items' => $ref( 'NewsletterInterestChoice' ) ) ) ),
            'NewsletterSendStats' => array( 'type' => 'object', 'description' => 'The numbers of one send: totals only, never a person.',
                'required' => array( 'sendId', 'editionId', 'editionName', 'listId', 'listName', 'status', 'channel', 'created', 'finished', 'trackingEnabled',
                                     'sent', 'delivered', 'bounced', 'opens', 'uniqueOpens', 'clicks', 'uniqueClicks', 'openRate', 'clickRate', 'unsubscribes', 'bounceRate', 'links' ),
                'properties' => array( 'sendId' => $int, 'editionId' => $int, 'editionName' => $string, 'listId' => $int, 'listName' => $string,
                                       'status' => array( 'type' => 'integer', 'description' => 'CjwNewsletterEditionSend::STATUS_* (3: finished).' ),
                                       'channel' => $string, 'created' => $string, 'finished' => array( 'type' => array( 'string', 'null' ) ),
                                       'trackingEnabled' => array( 'type' => 'boolean' ),
                                       'sent' => $int, 'delivered' => $int, 'bounced' => $int, 'opens' => $int, 'uniqueOpens' => $int, 'clicks' => $int, 'uniqueClicks' => $int,
                                       'openRate' => $number, 'clickRate' => $number, 'unsubscribes' => $int, 'bounceRate' => $number,
                                       'links' => array( 'type' => 'array', 'description' => 'Per link, most clicked first; empty in a list of sends.',
                                                         'items' => $ref( 'NewsletterLinkStats' ) ) ) ),
            'NewsletterLinkStats' => array( 'type' => 'object', 'required' => array( 'url', 'position', 'clicks', 'uniqueClicks', 'share' ),
                'properties' => array( 'url' => $string, 'position' => $int, 'clicks' => $int, 'uniqueClicks' => $int, 'share' => $number ) ),
            'NewsletterStatsPage' => array( 'type' => 'object', 'required' => array( 'items', 'total', 'offset', 'limit' ),
                'properties' => array( 'items' => array( 'type' => 'array', 'items' => $ref( 'NewsletterSendStats' ) ), 'total' => $int, 'offset' => $int, 'limit' => $int ) ),
        );
    }

    public function operations()
    {
        $class = __CLASS__;
        $nullable = function ( $name ) {
            // nullable as the hand-written mutations were: the mutations before a failed one keep their answers
            return array( 'oneOf' => array( array( '$ref' => '#/components/schemas/' . $name ), array( 'type' => 'null' ) ) );
        };
        $hash = function ( $description ) {
            return array( 'type' => 'object', 'required' => array( 'hash' ),
                          'properties' => array( 'hash' => array( 'type' => 'string', 'description' => $description ) ) );
        };
        return array(
            array( 'id' => 'newsletter.lists', 'kind' => 'query', 'http' => array( 'GET', '/lists' ),
                   'summary' => 'The newsletter lists this site offers for sign-up, with the consent text a sign-up must show.',
                   'output' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/NewsletterList' ) ),
                   'policy' => 'public', 'handler' => array( $class, 'lists' ) ),
            array( 'id' => 'newsletter.subscribe', 'kind' => 'mutation', 'http' => array( 'POST', '/subscribe' ),
                   'summary' => 'Signs an address up to public newsletter lists with double opt-in: an opt-in mail goes out, nothing is active before it is confirmed. The answer is the same for every address.',
                   'input' => array( 'type' => 'object', 'required' => array( 'email', 'lists', 'consentVersion' ), 'properties' => array(
                       'email' => array( 'type' => 'string', 'description' => 'The e-mail address.' ),
                       'lists' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/NewsletterListChoice' ),
                                         'description' => 'The lists (newsletterLists) and their output formats.' ),
                       'consentVersion' => array( 'type' => 'string', 'description' => 'The version of the consent text the front end showed (NewsletterList.consent.version).' ),
                       'interestIds' => array( 'type' => array( 'array', 'null' ), 'items' => array( 'type' => 'integer' ), 'description' => 'Interests the lists offer.' ),
                       'salutation' => array( 'type' => array( 'integer', 'null' ), 'description' => 'The salutation (cjw_newsletter.ini [NewsletterUserSettings]).' ),
                       'firstName' => array( 'type' => array( 'string', 'null' ) ),
                       'lastName' => array( 'type' => array( 'string', 'null' ) ),
                   ) ),
                   'output' => $nullable( 'NewsletterSignupPayload' ),
                   'policy' => 'public', 'scope' => 'graphql:write', 'handler' => array( $class, 'subscribe' ) ),
            array( 'id' => 'newsletter.confirm', 'kind' => 'mutation', 'http' => array( 'POST', '/confirm' ),
                   'summary' => 'Confirms the pending subscriptions of a person: the hash of the link in the opt-in mail.',
                   'input' => $hash( 'The hash of the confirmation link.' ),
                   'output' => $nullable( 'NewsletterConfirmPayload' ),
                   'policy' => 'public', 'scope' => 'graphql:write', 'events' => array( 'newsletter.subscription.confirmed' ),
                   'handler' => array( $class, 'confirm' ) ),
            array( 'id' => 'newsletter.unsubscribe', 'kind' => 'mutation', 'http' => array( 'POST', '/unsubscribe' ),
                   'summary' => 'Ends one subscription: the hash of the unsubscribe link of a newsletter. The same answer when it has ended already.',
                   'input' => $hash( 'The hash of the unsubscribe link.' ),
                   'output' => $nullable( 'NewsletterUnsubscribePayload' ),
                   'policy' => 'public', 'scope' => 'graphql:write', 'events' => array( 'newsletter.unsubscribed' ),
                   'handler' => array( $class, 'unsubscribe' ) ),
            array( 'id' => 'newsletter.editions', 'kind' => 'query', 'http' => array( 'GET', '/editions' ),
                   'summary' => 'The editions sent to the public lists, newest first, with the address of their web version.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'properties' => array(
                       'listId' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Only this public list.' ),
                       'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ),
                       'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ) ) ),
                   'output' => array( '$ref' => '#/components/schemas/NewsletterEditionPage' ),
                   'policy' => 'public', 'handler' => array( $class, 'editions' ) ),
            array( 'id' => 'newsletter.preferences', 'kind' => 'query', 'http' => array( 'GET', '/preferences/{hash}' ),
                   'summary' => 'A subscriber\'s choices on the public lists, by the hash of the configure link of a newsletter. Reading changes nothing.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'hash' ),
                                     'properties' => array( 'hash' => array( 'type' => 'string', 'pattern' => '^[0-9a-fA-F]{16,64}$', 'description' => 'The hash of the configure link.' ) ) ),
                   'output' => array( '$ref' => '#/components/schemas/NewsletterPreferences' ),
                   'policy' => 'public', 'handler' => array( $class, 'preferences' ) ),
            array( 'id' => 'newsletter.preferencesSet', 'kind' => 'mutation', 'http' => array( 'POST', '/preferences' ),
                   'summary' => 'Changes a subscriber\'s choices as the page newsletter/configure does: the public lists named are subscribed, the others ended; lists that are not public are never touched.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'hash', 'lists' ), 'properties' => array(
                       'hash' => array( 'type' => 'string', 'pattern' => '^[0-9a-fA-F]{16,64}$', 'description' => 'The hash of the configure link.' ),
                       'lists' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/NewsletterListChoice' ),
                                         'description' => 'Every public list the subscriber wants; an empty list ends them all.' ),
                       'interestIds' => array( 'type' => array( 'array', 'null' ), 'items' => array( 'type' => 'integer' ), 'description' => 'The interests wanted, of those the lists offer; null leaves them.' ),
                       'salutation' => array( 'type' => array( 'integer', 'null' ) ),
                       'firstName' => array( 'type' => array( 'string', 'null' ), 'maxLength' => 255 ),
                       'lastName' => array( 'type' => array( 'string', 'null' ), 'maxLength' => 255 ) ) ),
                   'output' => array( '$ref' => '#/components/schemas/NewsletterPreferences' ),
                   'policy' => 'public', 'scope' => 'graphql:write', 'handler' => array( $class, 'preferencesSet' ) ),
            array( 'id' => 'newsletter.stats', 'kind' => 'query', 'http' => array( 'GET', '/stats' ),
                   'summary' => 'Editors: the sends with their numbers, newest first (totals only).',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'properties' => array(
                       'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25 ),
                       'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ) ) ),
                   'output' => array( '$ref' => '#/components/schemas/NewsletterStatsPage' ),
                   'policy' => array( 'newsletter', 'statistics' ), 'internal' => true, 'handler' => array( $class, 'stats' ) ),
            array( 'id' => 'newsletter.statsSend', 'kind' => 'query', 'http' => array( 'GET', '/stats/{sendId}' ),
                   'summary' => 'Editors: one send with its numbers and its links (totals only).',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'sendId' ),
                                     'properties' => array( 'sendId' => array( 'type' => 'integer', 'minimum' => 1 ) ) ),
                   'output' => array( '$ref' => '#/components/schemas/NewsletterSendStats' ),
                   'policy' => array( 'newsletter', 'statistics' ), 'internal' => true, 'handler' => array( $class, 'statsSend' ) ),
        );
    }

    // -------------------------------------------------------------------------------------------------- handlers

    /** @var self|null the provider whose resolvers the handlers use (tests); null: the settings' */
    public static $current = null;

    /**
     * @return CjwNewsletterGraphQLExtension
     */
    protected static function resolve()
    {
        $provider = self::$current !== null ? self::$current : new self();
        return $provider->resolvers();
    }

    public static function lists( array $input, expApiOperationCall $call )
    {
        return self::run( $call, function ( $ctx ) { return self::resolve()->publicLists( $ctx ); } );
    }

    public static function subscribe( array $input, expApiOperationCall $call )
    {
        return self::run( $call, function ( $ctx ) use ( $input ) { return self::resolve()->subscribe( $ctx, $input ); } );
    }

    public static function confirm( array $input, expApiOperationCall $call )
    {
        return self::run( $call, function ( $ctx ) use ( $input ) { return self::resolve()->confirm( $ctx, (string)$input['hash'] ); } );
    }

    public static function unsubscribe( array $input, expApiOperationCall $call )
    {
        return self::run( $call, function ( $ctx ) use ( $input ) { return self::resolve()->unsubscribe( $ctx, (string)$input['hash'] ); } );
    }

    public static function editions( array $input, expApiOperationCall $call )
    {
        return self::run( $call, function ( $ctx ) use ( $input ) { return self::resolve()->editions( $ctx, $input ); } );
    }

    public static function preferences( array $input, expApiOperationCall $call )
    {
        return self::run( $call, function ( $ctx ) use ( $input ) { return self::resolve()->preferences( $ctx, (string)$input['hash'] ); } );
    }

    public static function preferencesSet( array $input, expApiOperationCall $call )
    {
        return self::run( $call, function ( $ctx ) use ( $input ) { return self::resolve()->setPreferences( $ctx, $input ); } );
    }

    public static function stats( array $input, expApiOperationCall $call )
    {
        $limit = isset( $input['limit'] ) ? (int)$input['limit'] : 25;
        $offset = isset( $input['offset'] ) ? (int)$input['offset'] : 0;
        $items = array();
        foreach ( CjwNewsletterStatisticsReport::sends( $limit, $offset ) as $report )
            $items[] = self::statsShape( $report );
        return array( 'items' => $items, 'total' => CjwNewsletterStatisticsReport::sendCount(), 'offset' => $offset, 'limit' => $limit );
    }

    public static function statsSend( array $input, expApiOperationCall $call )
    {
        $send = CjwNewsletterEditionSend::fetch( (int)$input['sendId'] );
        if ( !is_object( $send ) )
            throw new expApiProblem( 404, 'There is no send ' . (int)$input['sendId'] . '.' );
        return self::statsShape( CjwNewsletterStatisticsReport::send( $send ) );
    }

    /**
     * A report of CjwNewsletterStatisticsReport::send() as the contract answers it (pure): totals and links only.
     *
     * @param array $r
     * @return array NewsletterSendStats
     */
    public static function statsShape( array $r )
    {
        $iso = function ( $t ) { return (int)$t > 0 ? gmdate( 'Y-m-d\\TH:i:s\\Z', (int)$t ) : null; };
        $links = array();
        foreach ( isset( $r['links'] ) ? (array)$r['links'] : array() as $link )
            $links[] = array( 'url' => (string)$link['url'], 'position' => (int)$link['position'], 'clicks' => (int)$link['clicks'],
                              'uniqueClicks' => (int)$link['unique_clicks'], 'share' => (float)$link['share'] );
        return array( 'sendId' => (int)$r['id'], 'editionId' => (int)$r['edition']['object_id'], 'editionName' => (string)$r['edition']['name'],
                      'listId' => (int)$r['list']['object_id'], 'listName' => (string)$r['list']['name'], 'status' => (int)$r['status'],
                      'channel' => (string)$r['channel'], 'created' => (string)$iso( $r['created'] ), 'finished' => $iso( $r['finished'] ),
                      'trackingEnabled' => (bool)$r['tracking_enabled'], 'sent' => (int)$r['sent'], 'delivered' => (int)$r['delivered'],
                      'bounced' => (int)$r['bounced'], 'opens' => (int)$r['opens'], 'uniqueOpens' => (int)$r['unique_opens'], 'clicks' => (int)$r['clicks'],
                      'uniqueClicks' => (int)$r['unique_clicks'], 'openRate' => (float)$r['open_rate'], 'clickRate' => (float)$r['click_rate'],
                      'unsubscribes' => (int)$r['unsubscribes'], 'bounceRate' => (float)$r['bounce_rate'], 'links' => $links );
    }

    /**
     * Runs a resolver with the request of the call; a refusal keeps its GraphQL code and gets the HTTP status of it.
     *
     * @param expApiOperationCall $call
     * @param callable $resolver function( expGraphQLContext $ctx )
     * @return mixed
     * @throws expApiProblem
     */
    protected static function run( expApiOperationCall $call, callable $resolver )
    {
        try
        {
            return $resolver( self::context( $call ) );
        }
        catch ( expGraphQLError $error )
        {
            $code = $error->errorCode();
            list( $status, $problem ) = isset( self::STATUSES[$code] ) ? self::STATUSES[$code] : array( 500, 'internal' );
            throw new expApiProblem( $status, $error->getMessage(), $problem, array(), $code );
        }
    }

    /**
     * @param expApiOperationCall $call
     * @return expGraphQLContext the GraphQL request of a call over GraphQL; over REST and in the console one made of the
     *         call: signed in by a key or a token (the REST layer reads no session cookie), the method of the operation
     */
    public static function context( expApiOperationCall $call )
    {
        if ( $call->context instanceof expGraphQLContext )
            return $call->context;
        $key = $call->key;
        if ( $call->transport === expApiOperationCall::TRANSPORT_CONSOLE )
            $mode = expGraphQLContext::AUTH_CONSOLE;
        else if ( $key !== null )
            $mode = expGraphQLContext::AUTH_API_KEY;
        else
            $mode = $call->user->isAnonymous() ? expGraphQLContext::AUTH_ANONYMOUS : expGraphQLContext::AUTH_TOKEN;
        $ctx = new expGraphQLContext( $call->user, $mode, new expGraphQLRepository( new expGraphQLClassCatalogue( array() ), array( 'ClassList' => array(), 'ExcludedClassList' => array() ) ), $call->baseUrl );
        $ctx->apiKeyId = $key !== null && method_exists( $key, 'attribute' ) ? (int)$key->attribute( 'id' ) : null;
        $ctx->apiKeyScopes = $key !== null ? $key->scopeList() : null;
        $ctx->apiKeyPublic = $key !== null && $key->isPublic();
        $ctx->httpMethod = isset( $call->operation['method'] ) ? (string)$call->operation['method'] : 'POST';
        return $ctx;
    }
}

}

?>
