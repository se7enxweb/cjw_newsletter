<?php
/**
 * The newsletter on the GraphQL API of Exponential 6.0.15 or later (graphql.ini [GraphQLSettings]
 * SchemaExtensionList[], settings/graphql.ini.append.php of this extension; doc/graphql.md):
 *
 *   query    newsletterLists: [NewsletterList!]!                 the lists the siteaccess offers publicly
 *   mutation newsletterSubscribe(email, lists, consentVersion, interestIds, salutation, firstName, lastName)
 *   mutation newsletterConfirm(hash)                             the confirmation link of the opt-in mail
 *   mutation newsletterUnsubscribe(hash)                         the unsubscribe link of a newsletter
 *
 * A list is offered only when cjw_newsletter.ini [GraphQLSettings] PublicListList[] names it, a consent text applies
 * to it, the caller may read it and holds newsletter/subscribe. Without such a list the schema has nothing of the
 * newsletter. The mutations are open to anonymous callers without AnonymousMutations (CjwNewsletterGraphQLGuard),
 * limited per caller and per address (CjwNewsletterSignupLimits), and a sign-up answers the same for every address
 * (CjwNewsletterSignup, the code of the HTML form too).
 *
 * The newsletter's event kinds are declared by a schema extension of their own (CjwNewsletterGraphQLEventKinds),
 * which loads on kernels without event kinds of packages too.
 *
 * On a kernel with the API contract's operation catalogue (CjwNewsletterApiOperations::kernelServes()) these fields
 * are the feature set newsletter (CjwNewsletterApiOperations, doc/newsletter-api.md), with the same names, arguments,
 * types and codes, and this schema extension steps aside (isAvailable() is false), so nothing is defined twice. Its
 * resolvers serve both; the hand-written fields remain for kernels without the catalogue and are removed once the
 * extension requires such a kernel.
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage graphql
 */

use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

class CjwNewsletterGraphQLExtension implements expGraphQLSchemaExtension, expGraphQLMutationExtension
{
    const CONFIRMED = 'CONFIRMED';
    const UNSUBSCRIBED = 'UNSUBSCRIBED';

    /** @var CjwNewsletterSignupLimits|null null: the limits of the settings */
    protected $limits;

    /** @var int[]|null null: cjw_newsletter.ini [GraphQLSettings] PublicListList[] */
    protected $publicListIds;

    /** @var array list object id => true: the lists named public without a consent text, logged in this request */
    protected static $warned = array();

    /** @var string the request the warnings belong to */
    protected static $warnedRequest = '';

    /** @var callable|null function( eZContentObject $list, eZUser|null $user ): bool, replaces the read check (tests) */
    public static $readChecker = null;

    /**
     * @var bool|null whether the hand-written fields serve: null as the kernel decides (not where the operation catalogue
     *      serves the set newsletter), true always (the tests of the resolvers), false never
     */
    public static $handWritten = null;

    /**
     * @param CjwNewsletterSignupLimits|null $limits
     * @param int[]|null $publicListIds
     */
    public function __construct( $limits = null, $publicListIds = null )
    {
        $this->limits = $limits;
        $this->publicListIds = $publicListIds === null ? null : array_map( 'intval', (array)$publicListIds );
    }

    public function isAvailable()
    {
        $handWritten = self::$handWritten !== null ? self::$handWritten
                       : !( class_exists( 'CjwNewsletterApiOperations' ) && CjwNewsletterApiOperations::kernelServes() );
        return $handWritten && $this->listsConfigured();
    }

    /**
     * @return bool the newsletter has something to offer here: a list named public (for the hand-written fields and
     *         for the feature set newsletter alike)
     */
    public function listsConfigured()
    {
        return class_exists( 'CjwNewsletterList' ) && count( $this->configuredListIds() ) > 0;
    }

    public function name()
    {
        return 'cjw_newsletter/1';
    }

    public function datatypes()
    {
        return array();
    }

    public function fieldMapping( array $attribute, expGraphQLTypes $types )
    {
        return null;
    }

    public function locationFields( expGraphQLTypes $types )
    {
        return array();
    }

    public function queryFields( expGraphQLTypes $types )
    {
        $extension = $this;
        return array(
            'newsletterLists' => array(
                'type' => Type::nonNull( Type::listOf( Type::nonNull( self::listType( $types ) ) ) ),
                'description' => 'The newsletter lists this site offers for sign-up, with the consent text a sign-up must show.',
                'resolve' => function ( $root, $args, expGraphQLContext $ctx ) use ( $extension ) {
                    return $extension->publicLists( $ctx );
                },
            ),
        );
    }

    /**
     * The mutations that apply the rules of a mutation themselves and are open to anonymous callers
     * (CjwNewsletterGraphQLGuard). For a kernel that lets an extension name such mutations; the kernel's end point
     * otherwise refuses an anonymous mutation operation before any resolver runs, unless AnonymousMutations is on.
     *
     * @return string[]
     */
    public function anonymousMutationFields()
    {
        return array( 'newsletterSubscribe', 'newsletterConfirm', 'newsletterUnsubscribe' );
    }

    public function mutationFields( expGraphQLTypes $types )
    {
        $extension = $this;
        return array(
            'newsletterSubscribe' => array(
                'type' => self::signupPayloadType( $types ), // nullable as the kernel's: the mutations before a failed one keep their answers
                'description' => 'Signs an address up to public newsletter lists with double opt-in: an opt-in mail goes out, nothing is active before it is confirmed. The answer is the same for every address.',
                'args' => array(
                    'email' => array( 'type' => Type::nonNull( Type::string() ), 'description' => 'The e-mail address.' ),
                    'lists' => array( 'type' => Type::nonNull( Type::listOf( Type::nonNull( self::listChoiceType( $types ) ) ) ),
                                      'description' => 'The lists (newsletterLists) and their output formats.' ),
                    'consentVersion' => array( 'type' => Type::nonNull( Type::string() ), 'description' => 'The version of the consent text the front end showed (NewsletterList.consent.version).' ),
                    'interestIds' => array( 'type' => Type::listOf( Type::nonNull( Type::int() ) ), 'description' => 'Interests the lists offer.' ),
                    'salutation' => array( 'type' => Type::int(), 'description' => 'The salutation (cjw_newsletter.ini [NewsletterUserSettings]).' ),
                    'firstName' => array( 'type' => Type::string() ),
                    'lastName' => array( 'type' => Type::string() ),
                ),
                'resolve' => function ( $root, $args, expGraphQLContext $ctx ) use ( $extension ) {
                    return $extension->subscribe( $ctx, $args );
                },
            ),
            'newsletterConfirm' => array(
                'type' => self::confirmPayloadType( $types ),
                'description' => 'Confirms the pending subscriptions of a person: the hash of the link in the opt-in mail.',
                'args' => array( 'hash' => array( 'type' => Type::nonNull( Type::string() ), 'description' => 'The hash of the confirmation link.' ) ),
                'resolve' => function ( $root, $args, expGraphQLContext $ctx ) use ( $extension ) {
                    return $extension->confirm( $ctx, (string)$args['hash'] );
                },
            ),
            'newsletterUnsubscribe' => array(
                'type' => self::unsubscribePayloadType( $types ),
                'description' => 'Ends one subscription: the hash of the unsubscribe link of a newsletter. The same answer when it has ended already.',
                'args' => array( 'hash' => array( 'type' => Type::nonNull( Type::string() ), 'description' => 'The hash of the unsubscribe link.' ) ),
                'resolve' => function ( $root, $args, expGraphQLContext $ctx ) use ( $extension ) {
                    return $extension->unsubscribe( $ctx, (string)$args['hash'] );
                },
            ),
        );
    }

    // -------------------------------------------------------------------------------------------------- resolvers

    /**
     * The lists the caller may sign up to here.
     *
     * @param expGraphQLContext $ctx
     * @return array[] id, name, description, outputFormats, interests, consent
     */
    public function publicLists( $ctx )
    {
        $user = $ctx->user instanceof eZUser ? $ctx->user : eZUser::currentUser();
        if ( !CjwNewsletterGraphQLGuard::hasPolicy( $user, 'subscribe' ) )
            return array();
        $request = getmypid() . ':' . ( isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (string)$_SERVER['REQUEST_TIME_FLOAT'] : '' );
        if ( $request !== self::$warnedRequest )
        {
            self::$warnedRequest = $request;
            self::$warned = array();
        }
        $out = array();
        foreach ( $this->configuredListIds() as $listId )
        {
            if ( !CjwNewsletterSubscription::isNewsletterListObject( $listId ) )
                continue;
            $object = eZContentObject::fetch( $listId );
            if ( !$object instanceof eZContentObject || (int)$object->attribute( 'status' ) !== eZContentObject::STATUS_PUBLISHED )
                continue;
            $readable = self::$readChecker !== null ? (bool)call_user_func( self::$readChecker, $object, $user )
                : $object->checkAccess( 'read', false, false, false, false, $user instanceof eZUser ? (int)$user->attribute( 'contentobject_id' ) : false ) == 1;
            if ( !$readable )
                continue;
            $consent = CjwNewsletterConsent::forList( $listId );
            if ( $consent === null )
            {
                if ( !isset( self::$warned[$listId] ) )
                {
                    self::$warned[$listId] = true;
                    eZDebug::writeWarning( "The newsletter list $listId is named in cjw_newsletter.ini [GraphQLSettings] PublicListList[] but has no consent text "
                                           . '([ConsentSettings] Version and Text, or ListVersion and ListText): it is not offered on the API', __METHOD__ );
                }
                continue;
            }
            $content = CjwNewsletterList::fetchByListObjectVersion( $listId, 0 );
            if ( !is_object( $content ) )
                continue;
            $formats = array();
            foreach ( (array)$content->getOutputFormatArray() as $formatId => $formatName )
                $formats[] = array( 'id' => (int)$formatId, 'name' => (string)$formatName );
            $interests = array();
            foreach ( CjwNewsletterInterests::forList( $content ) as $interest )
                $interests[] = array( 'id' => (int)$interest->attribute( 'id' ), 'name' => (string)$interest->attribute( 'name' ) );
            $out[] = array( 'id' => $listId, 'name' => (string)$object->attribute( 'name' ), 'description' => self::description( $object ),
                            'outputFormats' => $formats, 'interests' => $interests, 'consent' => $consent );
        }
        return $out;
    }

    /**
     * newsletterSubscribe.
     *
     * @param expGraphQLContext $ctx
     * @param array $args
     * @return array status
     */
    public function subscribe( $ctx, array $args )
    {
        $name = 'newsletterSubscribe';
        $this->guard( $ctx, 'subscribe', $name );
        $limits = $this->limits();
        $this->clientLimit( $ctx, $limits, 'subscribe', $name );
        $lists = array();
        foreach ( isset( $args['lists'] ) ? (array)$args['lists'] : array() as $choice )
        {
            $listId = (int)$choice['listId'];
            if ( !isset( $lists[$listId] ) )
                $lists[$listId] = array();
            if ( isset( $choice['outputFormatIds'] ) && is_array( $choice['outputFormatIds'] ) )
                $lists[$listId] = array_values( array_unique( array_merge( $lists[$listId], array_map( 'intval', $choice['outputFormatIds'] ) ) ) );
        }
        $allowed = array();
        foreach ( $this->publicLists( $ctx ) as $list )
            $allowed[] = (int)$list['id'];
        $input = array( 'email' => (string)$args['email'], 'lists' => $lists, 'consent_versions' => array( (string)$args['consentVersion'] ), 'consent_ticked' => null,
                        'interest_ids' => isset( $args['interestIds'] ) ? (array)$args['interestIds'] : array(),
                        'salutation' => isset( $args['salutation'] ) ? (int)$args['salutation'] : null,
                        'first_name' => isset( $args['firstName'] ) ? (string)$args['firstName'] : '',
                        'last_name' => isset( $args['lastName'] ) ? (string)$args['lastName'] : '' );
        $signup = new CjwNewsletterSignup( CjwNewsletterSignup::CHANNEL_GRAPHQL, $limits );
        $answer = $signup->subscribe( $input, $ctx->isSignedIn() ? $ctx->user : null, $allowed, CjwNewsletterSignup::confirmUrl() );
        if ( $answer['errors'] )
        {
            $messages = array();
            foreach ( $answer['errors'] as $error )
                $messages[] = $error['message'];
            $this->fail( $ctx, $name, 'bad_user_input', array_keys( $lists ) );
            throw new expGraphQLError( implode( ' ', array_unique( $messages ) ), expGraphQLError::BAD_USER_INPUT );
        }
        $this->done( $ctx, $name, array_keys( $lists ), $answer['status'] );
        return array( 'status' => $answer['status'] );
    }

    /**
     * newsletterConfirm.
     *
     * @param expGraphQLContext $ctx
     * @param string $hash the person's hash
     * @return array status, listIds
     */
    public function confirm( $ctx, $hash )
    {
        $name = 'newsletterConfirm';
        $this->guard( $ctx, 'configure', $name );
        $this->clientLimit( $ctx, $this->limits(), 'hash', $name );
        $newsletterUser = self::validHash( $hash ) ? CjwNewsletterUser::fetchByHash( $hash ) : null;
        if ( !is_object( $newsletterUser ) || $newsletterUser->isOnBlacklist()
             || in_array( (int)$newsletterUser->attribute( 'status' ), array( CjwNewsletterUser::STATUS_BLACKLISTED, CjwNewsletterUser::STATUS_REMOVED_ADMIN,
                                                                               CjwNewsletterUser::STATUS_REMOVED_SELF ), true ) )
            $this->notFound( $ctx, $name );
        // as the configure page: the first visit confirms every open subscription
        if ( !$newsletterUser->isConfirmed() )
            $newsletterUser->confirmAll();
        $public = $this->configuredListIds();
        $listIds = array();
        foreach ( CjwNewsletterSubscription::fetchSubscriptionListByNewsletterUserId( (int)$newsletterUser->attribute( 'id' ) ) as $subscription )
        {
            $listId = (int)$subscription->attribute( 'list_contentobject_id' );
            if ( in_array( (int)$subscription->attribute( 'status' ), array( CjwNewsletterSubscription::STATUS_CONFIRMED, CjwNewsletterSubscription::STATUS_APPROVED ), true )
                 && in_array( $listId, $public, true ) )
                $listIds[] = $listId;
        }
        sort( $listIds );
        $this->done( $ctx, $name, $listIds, self::CONFIRMED );
        return array( 'status' => self::CONFIRMED, 'listIds' => array_values( array_unique( $listIds ) ) );
    }

    /**
     * newsletterUnsubscribe.
     *
     * @param expGraphQLContext $ctx
     * @param string $hash the subscription's hash
     * @return array status
     */
    public function unsubscribe( $ctx, $hash )
    {
        $name = 'newsletterUnsubscribe';
        $this->guard( $ctx, 'unsubscribe', $name );
        $this->clientLimit( $ctx, $this->limits(), 'hash', $name );
        $subscription = self::validHash( $hash ) ? CjwNewsletterSubscription::fetchByHash( $hash ) : null;
        $newsletterUser = is_object( $subscription ) ? $subscription->attribute( 'newsletter_user' ) : null;
        if ( !is_object( $newsletterUser ) || $newsletterUser->isOnBlacklist()
             || in_array( (int)$newsletterUser->attribute( 'status' ), array( CjwNewsletterUser::STATUS_BLACKLISTED, CjwNewsletterUser::STATUS_REMOVED_ADMIN,
                                                                               CjwNewsletterUser::STATUS_REMOVED_SELF ), true ) )
            $this->notFound( $ctx, $name );
        // as the unsubscribe page: an ended subscription stays as it is
        if ( !$subscription->isRemoved() )
            $subscription->unsubscribe();
        $listId = (int)$subscription->attribute( 'list_contentobject_id' );
        $this->done( $ctx, $name, in_array( $listId, $this->configuredListIds(), true ) ? array( $listId ) : array(), self::UNSUBSCRIBED );
        return array( 'status' => self::UNSUBSCRIBED );
    }

    // -------------------------------------------------------------------------------------------------- the set newsletter only

    /** The status names of a subscription (CjwNewsletterSubscription::STATUS_*) as the API answers them */
    const SUBSCRIPTION_STATUSES = array( 0 => 'pending', 1 => 'confirmed', 2 => 'approved', 3 => 'removed_self', 4 => 'removed_admin',
                                         6 => 'bounced_soft', 7 => 'bounced_hard', 8 => 'blacklisted' );

    /**
     * newsletterEditions (the set newsletter of the API contract): the editions sent to a public list, newest first, with
     * the address of their web version (newsletter/archive). Only finished e-mail sends of the lists of
     * PublicListList[] the caller may read, of editions the caller may read; needs newsletter/archive.
     *
     * @param expGraphQLContext $ctx
     * @param array $args listId (optional), limit, offset
     * @return array items, total, offset, limit
     */
    public function editions( $ctx, array $args )
    {
        $user = $ctx->user instanceof eZUser ? $ctx->user : eZUser::currentUser();
        $limit = isset( $args['limit'] ) ? max( 1, min( 100, (int)$args['limit'] ) ) : 20;
        $offset = isset( $args['offset'] ) ? max( 0, (int)$args['offset'] ) : 0;
        $out = array( 'items' => array(), 'total' => 0, 'offset' => $offset, 'limit' => $limit );
        if ( !CjwNewsletterGraphQLGuard::hasPolicy( $user, 'archive' ) )
            return $out;
        $lists = array();
        foreach ( $this->publicLists( $ctx ) as $list )
            $lists[(int)$list['id']] = (string)$list['name'];
        if ( isset( $args['listId'] ) && $args['listId'] !== null )
            $lists = isset( $lists[(int)$args['listId']] ) ? array( (int)$args['listId'] => $lists[(int)$args['listId']] ) : array();
        if ( !$lists )
            return $out;
        $sends = eZPersistentObject::fetchObjectList( CjwNewsletterEditionSend::definition(), null,
            array( 'list_contentobject_id' => array( array_keys( $lists ) ), 'status' => CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_FINISHED ),
            array( 'mailqueue_process_finished' => 'desc', 'id' => 'desc' ), null, true );
        $items = array();
        foreach ( (array)$sends as $send )
        {
            $channel = (string)$send->attribute( 'channel' );
            if ( $channel !== '' && $channel !== 'email' )
                continue;
            $edition = eZContentObject::fetch( (int)$send->attribute( 'edition_contentobject_id' ) );
            if ( !$edition instanceof eZContentObject )
                continue;
            $readable = self::$readChecker !== null ? (bool)call_user_func( self::$readChecker, $edition, $user )
                : $edition->checkAccess( 'read', false, false, false, false, $user instanceof eZUser ? (int)$user->attribute( 'contentobject_id' ) : false ) == 1;
            if ( !$readable )
                continue;
            $items[] = self::editionShape( $send, $edition, $lists[(int)$send->attribute( 'list_contentobject_id' )], (string)$ctx->baseUrl );
        }
        $out['total'] = count( $items );
        $out['items'] = array_slice( $items, $offset, $limit );
        return $out;
    }

    /**
     * @return array a sent edition as the set newsletter answers it (pure apart from the URL helper)
     */
    public static function editionShape( $send, eZContentObject $edition, $listName, $baseUrl )
    {
        $finished = (int)$send->attribute( 'mailqueue_process_finished' );
        $path = 'newsletter/archive/' . (string)$send->attribute( 'hash' );
        eZURI::transformURI( $path );
        return array( 'sendId' => (int)$send->attribute( 'id' ), 'editionId' => (int)$edition->attribute( 'id' ),
                      'listId' => (int)$send->attribute( 'list_contentobject_id' ), 'listName' => (string)$listName,
                      'subject' => (string)$edition->attribute( 'name' ),
                      'sent' => $finished > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', $finished ) : null,
                      'archiveUrl' => preg_match( '#^https?://#', $path ) ? $path : rtrim( (string)$baseUrl, '/' ) . $path );
    }

    /**
     * newsletterPreferences: what a subscriber chose, by the hash of the "configure" link of every newsletter, as the
     * page newsletter/configure shows it: the subscriptions to the public lists, their output formats, the interests
     * offered and picked, the names. Never the address in full. Reading changes nothing.
     *
     * @param expGraphQLContext $ctx
     * @param string $hash the subscriber's hash
     * @return array
     */
    public function preferences( $ctx, $hash )
    {
        $name = 'newsletterPreferences';
        // a read: not the mutation guard (POST, form token), the policy of the configure page only
        $user = $ctx->user instanceof eZUser ? $ctx->user : eZUser::currentUser();
        if ( !CjwNewsletterGraphQLGuard::hasPolicy( $user, 'configure' ) )
        {
            $this->fail( $ctx, $name, 'policy', array() );
            throw new expGraphQLError( ezpI18n::tr( 'cjw_newsletter/graphql', 'You may not use the newsletter function %function.', null, array( '%function' => 'configure' ) ),
                                       expGraphQLError::FORBIDDEN );
        }
        $this->clientLimit( $ctx, $this->limits(), 'hash', $name );
        return $this->preferencesShape( $this->subscriberByHash( $ctx, $hash, $name ) );
    }

    /**
     * newsletterPreferencesSet: changes what a subscriber chose, through the code of the page newsletter/configure
     * (CjwNewsletterSubscription::createSubscriptionByArray(), context configure): the public lists named are
     * subscribed (an unconfirmed subscriber is confirmed first, as the page's first visit does), the public lists not
     * named are ended by the subscriber; lists that are not public are never touched. Interests are those the
     * subscribed lists offer.
     *
     * @param expGraphQLContext $ctx
     * @param array $args hash, lists (listId, outputFormatIds), interestIds, salutation, firstName, lastName
     * @return array the preferences after
     */
    public function setPreferences( $ctx, array $args )
    {
        $name = 'newsletterPreferencesSet';
        $this->guard( $ctx, 'configure', $name );
        $this->clientLimit( $ctx, $this->limits(), 'hash', $name );
        $newsletterUser = $this->subscriberByHash( $ctx, isset( $args['hash'] ) ? $args['hash'] : '', $name );
        $public = array();
        foreach ( $this->publicLists( $ctx ) as $list )
            $public[(int)$list['id']] = $list;
        $wanted = array();
        $formats = array();
        foreach ( isset( $args['lists'] ) ? (array)$args['lists'] : array() as $choice )
        {
            $listId = isset( $choice['listId'] ) ? (int)$choice['listId'] : 0;
            if ( !isset( $public[$listId] ) )
            {
                $this->fail( $ctx, $name, 'bad_user_input', array( $listId ) );
                throw new expGraphQLError( ezpI18n::tr( 'cjw_newsletter/graphql', 'The list %id is not offered here.', null, array( '%id' => $listId ) ),
                                           expGraphQLError::BAD_USER_INPUT );
            }
            $offered = array_map( 'intval', array_column( $public[$listId]['outputFormats'], 'id' ) );
            $ids = isset( $choice['outputFormatIds'] ) && $choice['outputFormatIds'] ? array_values( array_intersect( array_map( 'intval', (array)$choice['outputFormatIds'] ), $offered ) ) : array();
            if ( !$ids )
                $ids = $offered ? array( $offered[0] ) : array( 0 );
            $wanted[] = $listId;
            $formats[$listId] = $ids;
        }
        if ( !$newsletterUser->isConfirmed() )
            $newsletterUser->confirmAll();
        $data = array( 'email' => (string)$newsletterUser->attribute( 'email' ), 'ez_user_id' => (int)$newsletterUser->attribute( 'ez_user_id' ),
                       'salutation' => array_key_exists( 'salutation', $args ) && $args['salutation'] !== null ? (int)$args['salutation'] : $newsletterUser->attribute( 'salutation' ),
                       'first_name' => array_key_exists( 'firstName', $args ) && $args['firstName'] !== null ? trim( (string)$args['firstName'] ) : (string)$newsletterUser->attribute( 'first_name' ),
                       'last_name' => array_key_exists( 'lastName', $args ) && $args['lastName'] !== null ? trim( (string)$args['lastName'] ) : (string)$newsletterUser->attribute( 'last_name' ),
                       'id_array' => array_keys( $public ), 'list_array' => $wanted, 'list_output_format_array' => $formats );
        // the subscriber is confirmed now, so a newly chosen list starts confirmed (createUpdateNewsletterSubscription())
        $result = CjwNewsletterSubscription::createSubscriptionByArray( $data, CjwNewsletterUser::STATUS_PENDING, false, 'configure' );
        if ( !is_array( $result ) || !empty( $result['errors'] ) )
        {
            $this->fail( $ctx, $name, 'bad_user_input', $wanted );
            throw new expGraphQLError( ezpI18n::tr( 'cjw_newsletter/graphql', 'The choices could not be stored.' ), expGraphQLError::BAD_USER_INPUT );
        }
        $newsletterUser = CjwNewsletterUser::fetch( (int)$newsletterUser->attribute( 'id' ) );
        if ( isset( $args['interestIds'] ) && is_array( $args['interestIds'] ) )
        {
            $choices = CjwNewsletterInterests::choicesForUser( (int)$newsletterUser->attribute( 'id' ) );
            CjwNewsletterInterests::setForUser( (int)$newsletterUser->attribute( 'id' ), $args['interestIds'], $choices['offered_ids'] );
        }
        $this->done( $ctx, $name, $wanted, 'SAVED' );
        return $this->preferencesShape( $newsletterUser );
    }

    /**
     * @return CjwNewsletterUser the subscriber of a hash, not blacklisted or removed; NOT_FOUND otherwise
     */
    protected function subscriberByHash( $ctx, $hash, $name )
    {
        $newsletterUser = self::validHash( $hash ) ? CjwNewsletterUser::fetchByHash( $hash ) : null;
        if ( !is_object( $newsletterUser ) || $newsletterUser->isOnBlacklist()
             || in_array( (int)$newsletterUser->attribute( 'status' ), array( CjwNewsletterUser::STATUS_BLACKLISTED, CjwNewsletterUser::STATUS_REMOVED_ADMIN,
                                                                               CjwNewsletterUser::STATUS_REMOVED_SELF ), true ) )
            $this->notFound( $ctx, $name );
        return $newsletterUser;
    }

    /**
     * @param CjwNewsletterUser $newsletterUser
     * @return array the preferences: only the public lists, the address masked
     */
    protected function preferencesShape( $newsletterUser )
    {
        $public = $this->configuredListIds();
        $id = (int)$newsletterUser->attribute( 'id' );
        $subscriptions = array();
        foreach ( CjwNewsletterSubscription::fetchSubscriptionListByNewsletterUserId( $id ) as $subscription )
        {
            $listId = (int)$subscription->attribute( 'list_contentobject_id' );
            if ( !in_array( $listId, $public, true ) )
                continue;
            $status = (int)$subscription->attribute( 'status' );
            $subscriptions[] = array( 'listId' => $listId, 'listName' => (string)CjwNewsletterPlaceholders::listName( $listId ),
                                      'status' => isset( self::SUBSCRIPTION_STATUSES[$status] ) ? self::SUBSCRIPTION_STATUSES[$status] : 'pending',
                                      'outputFormatIds' => array_values( array_map( 'intval', array_keys( (array)$subscription->attribute( 'output_format_array' ) ) ) ) );
        }
        $interests = array();
        $choices = CjwNewsletterInterests::choicesForUser( $id );
        foreach ( $choices['interests'] as $interest )
            $interests[] = array( 'id' => (int)$interest['id'], 'name' => (string)$interest['name'], 'listName' => (string)$interest['list_name'], 'picked' => (bool)$interest['checked'] );
        $salutation = $newsletterUser->attribute( 'salutation' );
        return array( 'email' => self::maskAddress( (string)$newsletterUser->attribute( 'email' ) ), 'confirmed' => (bool)$newsletterUser->isConfirmed(),
                      'salutation' => $salutation === null || $salutation === '' ? null : (int)$salutation,
                      'firstName' => (string)$newsletterUser->attribute( 'first_name' ), 'lastName' => (string)$newsletterUser->attribute( 'last_name' ),
                      'subscriptions' => $subscriptions, 'interests' => $interests );
    }

    /**
     * @param string $email
     * @return string the address with the local part shortened to its first character (pure)
     */
    public static function maskAddress( $email )
    {
        $at = strrpos( (string)$email, '@' );
        if ( $at === false || $at === 0 )
            return '***';
        return substr( $email, 0, 1 ) . '***' . substr( $email, $at );
    }

    // -------------------------------------------------------------------------------------------------- internals

    /** @return int[] the lists named public in the siteaccess */
    public function configuredListIds()
    {
        if ( $this->publicListIds !== null )
            return $this->publicListIds;
        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        $ids = $ini->hasVariable( 'GraphQLSettings', 'PublicListList' ) ? (array)$ini->variable( 'GraphQLSettings', 'PublicListList' ) : array();
        $out = array();
        foreach ( $ids as $id )
            if ( (int)$id > 0 )
                $out[] = (int)$id;
        return array_values( array_unique( $out ) );
    }

    protected function limits()
    {
        if ( $this->limits === null )
            $this->limits = CjwNewsletterSignupLimits::fromSettings();
        return $this->limits;
    }

    protected function guard( $ctx, $policyFunction, $name )
    {
        $refusal = CjwNewsletterGraphQLGuard::refusal( $ctx, $policyFunction, $name );
        if ( $refusal !== null )
            throw new expGraphQLError( $refusal[0], $refusal[1] );
    }

    protected function clientLimit( $ctx, CjwNewsletterSignupLimits $limits, $kind, $name )
    {
        $hit = $limits->clientHit( CjwNewsletterSignupLimits::clientIdentity( $ctx ), $kind );
        if ( !empty( $hit['allowed'] ) )
            return;
        $this->fail( $ctx, $name, 'rate_limited', array() );
        throw new expGraphQLError( ezpI18n::tr( 'cjw_newsletter/graphql', 'Too many newsletter requests: at most %limit. Try again in %reset seconds.', null,
                                                array( '%limit' => (int)$hit['limit'], '%reset' => (int)$hit['reset'] ) ), expGraphQLError::RATE_LIMITED );
    }

    protected function notFound( $ctx, $name )
    {
        $this->fail( $ctx, $name, 'not_found', array() );
        throw new expGraphQLError( ezpI18n::tr( 'cjw_newsletter/graphql', 'This link is not valid (any more).' ), expGraphQLError::NOT_FOUND );
    }

    /** The audit of a mutation that was carried out: never the address, the names or the hash. */
    protected function done( $ctx, $name, array $listIds, $status )
    {
        $ctx->audit( 'event', CjwNewsletterGraphQLGuard::AUDIT, array( 'object' => array( 'type' => 'graphql', 'id' => 'mutation' ), 'result' => 'done',
                                                                      'after' => CjwNewsletterGraphQLGuard::auditExtra( $ctx, $name )
                                                                                 + array( 'lists' => array_values( array_map( 'intval', $listIds ) ), 'status' => (string)$status ) ) );
    }

    protected function fail( $ctx, $name, $reason, array $listIds )
    {
        $ctx->audit( 'event', CjwNewsletterGraphQLGuard::AUDIT_FAILED, array( 'object' => array( 'type' => 'graphql', 'id' => 'mutation' ),
                                                                             'result' => $reason === 'bad_user_input' ? 'failed' : 'refused', 'reason' => $reason,
                                                                             'after' => CjwNewsletterGraphQLGuard::auditExtra( $ctx, $name )
                                                                                        + array( 'lists' => array_values( array_map( 'intval', $listIds ) ) ) ) );
    }

    /** @return bool a hash as the links carry them (hex, at most 64 characters) */
    protected static function validHash( $hash )
    {
        return is_string( $hash ) && preg_match( '/^[0-9a-f]{16,64}$/i', $hash ) === 1;
    }

    /** @return string|null the short description of a list as plain text, null when the class has none */
    protected static function description( eZContentObject $object )
    {
        $map = $object->dataMap();
        if ( !isset( $map['short_description'] ) )
            return null;
        $attribute = $map['short_description'];
        $text = (string)$attribute->attribute( 'data_text' );
        if ( $attribute->attribute( 'data_type_string' ) === 'ezxmltext' )
            $text = html_entity_decode( strip_tags( preg_replace( '#<(/paragraph|/header|/li|line)\b[^>]*>#', "$0\n", preg_replace( '/^<\?xml[^>]*\?>/', '', $text ) ) ),
                                        ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        return trim( preg_replace( '/[ \t]+/', ' ', preg_replace( "/\s*\n\s*/", "\n", $text ) ) );
    }

    // -------------------------------------------------------------------------------------------------- types

    protected static function listType( expGraphQLTypes $types )
    {
        return $types->register( 'NewsletterList', function () use ( $types ) {
            $named = function ( $name, $description ) {
                return new ObjectType( array( 'name' => $name, 'description' => $description, 'fields' => array(
                    'id' => array( 'type' => Type::nonNull( Type::int() ) ), 'name' => array( 'type' => Type::nonNull( Type::string() ) ) ) ) );
            };
            $format = $types->register( 'NewsletterOutputFormat', function () use ( $named ) { return $named( 'NewsletterOutputFormat', 'An output format of a newsletter list (html, text ...).' ); } );
            $interest = $types->register( 'NewsletterInterest', function () use ( $named ) { return $named( 'NewsletterInterest', 'An interest a newsletter list offers.' ); } );
            $consent = $types->register( 'NewsletterConsent', function () {
                return new ObjectType( array( 'name' => 'NewsletterConsent', 'description' => 'The consent text a sign-up shows, and its version, which the sign-up names.',
                    'fields' => array( 'version' => array( 'type' => Type::nonNull( Type::string() ) ), 'text' => array( 'type' => Type::nonNull( Type::string() ) ) ) ) );
            } );
            return new ObjectType( array(
                'name' => 'NewsletterList',
                'description' => 'A newsletter list this site offers for sign-up.',
                'fields' => array(
                    'id' => array( 'type' => Type::nonNull( Type::int() ), 'description' => 'The content object id of the list.' ),
                    'name' => array( 'type' => Type::nonNull( Type::string() ) ),
                    'description' => array( 'type' => Type::string(), 'description' => 'The short description as plain text.' ),
                    'outputFormats' => array( 'type' => Type::nonNull( Type::listOf( Type::nonNull( $format ) ) ) ),
                    'interests' => array( 'type' => Type::nonNull( Type::listOf( Type::nonNull( $interest ) ) ) ),
                    'consent' => array( 'type' => Type::nonNull( $consent ) ),
                ),
            ) );
        } );
    }

    protected static function listChoiceType( expGraphQLTypes $types )
    {
        return $types->register( 'NewsletterListChoice', function () {
            return new InputObjectType( array(
                'name' => 'NewsletterListChoice',
                'description' => 'A list to sign up to, with the output formats wanted (default: the list\'s first).',
                'fields' => array( 'listId' => array( 'type' => Type::nonNull( Type::int() ) ),
                                   'outputFormatIds' => array( 'type' => Type::listOf( Type::nonNull( Type::int() ) ) ) ),
            ) );
        } );
    }

    protected static function signupPayloadType( expGraphQLTypes $types )
    {
        return $types->register( 'NewsletterSignupPayload', function () use ( $types ) {
            $status = $types->register( 'NewsletterSignupStatus', function () {
                return new EnumType( array( 'name' => 'NewsletterSignupStatus',
                    'description' => 'ACCEPTED: an opt-in or information mail is on its way, when the address may get one. SUBSCRIBED: the own account address of the caller, subscribed at once.',
                    'values' => array( 'ACCEPTED' => array( 'value' => CjwNewsletterSignup::ACCEPTED ), 'SUBSCRIBED' => array( 'value' => CjwNewsletterSignup::SUBSCRIBED ) ) ) );
            } );
            return new ObjectType( array( 'name' => 'NewsletterSignupPayload', 'fields' => array( 'status' => array( 'type' => Type::nonNull( $status ) ) ) ) );
        } );
    }

    protected static function confirmPayloadType( expGraphQLTypes $types )
    {
        return $types->register( 'NewsletterConfirmPayload', function () {
            return new ObjectType( array( 'name' => 'NewsletterConfirmPayload', 'fields' => array(
                'status' => array( 'type' => Type::nonNull( Type::string() ), 'description' => 'CONFIRMED' ),
                'listIds' => array( 'type' => Type::nonNull( Type::listOf( Type::nonNull( Type::int() ) ) ), 'description' => 'The public lists the person is subscribed to now.' ) ) ) );
        } );
    }

    protected static function unsubscribePayloadType( expGraphQLTypes $types )
    {
        return $types->register( 'NewsletterUnsubscribePayload', function () {
            return new ObjectType( array( 'name' => 'NewsletterUnsubscribePayload', 'fields' => array(
                'status' => array( 'type' => Type::nonNull( Type::string() ), 'description' => 'UNSUBSCRIBED' ) ) ) );
        } );
    }
}

?>
