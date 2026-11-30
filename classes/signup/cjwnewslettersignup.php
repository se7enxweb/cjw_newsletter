<?php
/**
 * One newsletter sign-up, the same for the HTML form (newsletter/subscribe) and the GraphQL API:
 *
 *  1. The input is checked completely before the address is looked up: a valid address, at least one list, every
 *     list allowed for the channel, output formats and interests the lists offer, the current consent version (and,
 *     on the form, the ticked consent box), the fields of the feature areas (form). Errors come back as a list and
 *     nothing is looked up, stored or sent, so a known and a new address get the same errors.
 *  2. The address is looked up:
 *     - the own account address of a signed-in caller: subscribed at once, no mail (SUBSCRIBED);
 *     - a new address: pending subscriptions, the consent recorded, the opt-in mail (ACCEPTED);
 *     - a known address: the information mail with the configure link, nothing of the person changes (ACCEPTED);
 *     - a blacklisted or suppressed address, or one over its mail limit: nothing at all (ACCEPTED).
 *  3. A known person's subscriptions, profile and interests are never changed here; the configure page does that.
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage signup
 */
class CjwNewsletterSignup
{
    const ACCEPTED = 'ACCEPTED';
    const SUBSCRIBED = 'SUBSCRIBED';

    const CHANNEL_FORM = 'form';
    const CHANNEL_GRAPHQL = 'graphql';

    /** @var string form or graphql */
    protected $channel;

    /** @var CjwNewsletterSignupLimits */
    protected $limits;

    /**
     * @param string $channel form or graphql
     * @param CjwNewsletterSignupLimits|null $limits null: the limits of the settings
     */
    public function __construct( $channel, $limits = null )
    {
        $this->channel = $channel === self::CHANNEL_GRAPHQL ? self::CHANNEL_GRAPHQL : self::CHANNEL_FORM;
        $this->limits = $limits instanceof CjwNewsletterSignupLimits ? $limits : CjwNewsletterSignupLimits::fromSettings();
    }

    /**
     * @param array $input email; lists (list object id => output format ids, empty: the list's first format);
     *                     consent_versions (the versions shown); consent_ticked (the versions ticked, null: not asked,
     *                     the API); interest_ids; salutation; first_name; last_name; extra_errors (errors of the form's
     *                     feature areas); on_create (function( CjwNewsletterUser ), before the opt-in mail)
     * @param eZUser|null $user the caller, for the own account address
     * @param int[]|null $allowedListIds the lists the channel may subscribe to; null: every newsletter list
     * @param string $confirmUrl where the mails link to, with {hash} (checked with confirmUrl()); '': the configure page
     * @return array status (ACCEPTED, SUBSCRIBED, null on errors), errors (key => array( field_key, message )),
     *               newsletter_user (the new or own subscriber, null otherwise), mail_send_result, subscription_result
     */
    public function subscribe( array $input, $user = null, $allowedListIds = null, $confirmUrl = '' )
    {
        $answer = array( 'status' => null, 'errors' => array(), 'newsletter_user' => null, 'mail_send_result' => null, 'subscription_result' => null );
        $input += array( 'email' => '', 'lists' => array(), 'consent_versions' => array(), 'consent_ticked' => null, 'interest_ids' => array(),
                         'salutation' => null, 'first_name' => '', 'last_name' => '', 'extra_errors' => array(), 'on_create' => null );
        $email = trim( (string)$input['email'] );
        $check = $this->check( $email, $input, $allowedListIds );
        if ( $check['errors'] )
        {
            $answer['errors'] = $check['errors'];
            return $answer;
        }
        $lists = $check['lists'];
        $consents = $check['consents'];

        // the own account address of a signed-in caller: subscribed at once, as the form has always done
        if ( $user instanceof eZUser && $user->isRegistered() && $email !== ''
             && strtolower( trim( (string)$user->attribute( 'email' ) ) ) === strtolower( $email ) )
        {
            $result = $this->create( $email, $input, $lists, $consents, CjwNewsletterUser::STATUS_CONFIRMED, (int)$user->attribute( 'contentobject_id' ) );
            $answer['status'] = self::SUBSCRIBED;
            $answer['subscription_result'] = $result;
            $answer['newsletter_user'] = CjwNewsletterUser::fetchByEmail( $email );
            if ( is_object( $answer['newsletter_user'] ) )
            {
                $this->storeInterests( $answer['newsletter_user'], $input, $check['offered_interests'] );
                if ( is_callable( $input['on_create'] ) )
                    call_user_func( $input['on_create'], $answer['newsletter_user'] );
            }
            return $answer;
        }

        $answer['status'] = self::ACCEPTED;
        if ( self::isBlocked( $email ) )
            return $answer;
        $existing = CjwNewsletterUser::fetchByEmail( $email );
        if ( is_object( $existing ) )
        {
            if ( (int)$existing->attribute( 'status' ) === CjwNewsletterUser::STATUS_BLACKLISTED || !$this->limits->addressAllowed( $email ) )
                return $answer;
            $answer['mail_send_result'] = $existing->sendSubcriptionMail( 'design:newsletter/mail/subscription_information.tpl', self::mailVariables( $existing, $confirmUrl ) );
            return $answer;
        }
        if ( !$this->limits->addressAllowed( $email ) )
            return $answer;
        $result = $this->create( $email, $input, $lists, $consents, CjwNewsletterUser::STATUS_PENDING, 0 );
        $answer['subscription_result'] = $result;
        $newsletterUser = CjwNewsletterUser::fetchByEmail( $email );
        if ( !is_object( $newsletterUser ) )
            return $answer;
        $answer['newsletter_user'] = $newsletterUser;
        $this->storeInterests( $newsletterUser, $input, $check['offered_interests'] );
        if ( is_callable( $input['on_create'] ) )
            call_user_func( $input['on_create'], $newsletterUser );
        $answer['mail_send_result'] = $newsletterUser->sendSubcriptionMail( 'design:newsletter/mail/subscription_confirmation.tpl', self::mailVariables( $newsletterUser, $confirmUrl ) );
        return $answer;
    }

    /**
     * Checks the input without looking up the address.
     *
     * @return array errors, lists (list object id => output format ids), consents (list object id => consent|null),
     *               offered_interests (ids)
     */
    protected function check( $email, array $input, $allowedListIds )
    {
        $errors = array();
        $lists = array();
        $consents = array();
        $offeredInterests = array();
        if ( !eZMail::validate( $email ) )
            $errors['email'] = self::error( 'Email', 'You must provide a valid email address.' );
        $wanted = is_array( $input['lists'] ) ? $input['lists'] : array();
        if ( count( $wanted ) === 0 )
            $errors['list_array'] = self::error( 'Newsletter', 'You must choose a list for subscription.' );
        $allowed = $allowedListIds === null ? null : array_map( 'intval', (array)$allowedListIds );
        foreach ( $wanted as $listId => $formatIds )
        {
            $listId = (int)$listId;
            $content = ( $allowed === null || in_array( $listId, $allowed, true ) ) && CjwNewsletterSubscription::isNewsletterListObject( $listId )
                ? CjwNewsletterList::fetchByListObjectVersion( $listId, 0 ) : false;
            if ( !is_object( $content ) )
            {
                $errors['list:' . $listId] = self::error( 'Newsletter', 'The list %list cannot be subscribed to here.', array( '%list' => $listId ) );
                continue;
            }
            $offeredFormats = array_map( 'intval', array_keys( (array)$content->getOutputFormatArray() ) );
            $formatIds = array_values( array_unique( array_map( 'intval', (array)$formatIds ) ) );
            foreach ( $formatIds as $formatId )
                if ( !in_array( $formatId, $offeredFormats, true ) )
                    $errors['output_format:' . $listId . ':' . $formatId] = self::error( 'Newsletter', 'The list %list does not offer the output format %format.',
                                                                                         array( '%list' => $listId, '%format' => $formatId ) );
            if ( count( $formatIds ) === 0 )
                $formatIds = array( $offeredFormats ? $offeredFormats[0] : 0 );
            $lists[$listId] = $formatIds;
            foreach ( CjwNewsletterInterests::forList( $content ) as $interest )
                $offeredInterests[] = (int)$interest->attribute( 'id' );
            $consents[$listId] = CjwNewsletterConsent::forList( $listId );
        }
        $offeredInterests = array_values( array_unique( $offeredInterests ) );
        foreach ( array_unique( array_map( 'intval', (array)$input['interest_ids'] ) ) as $interestId )
            if ( !in_array( $interestId, $offeredInterests, true ) )
                $errors['interest:' . $interestId] = self::error( 'Newsletter', 'The chosen lists do not offer the interest %interest.', array( '%interest' => $interestId ) );
        $shown = array_map( 'strval', (array)$input['consent_versions'] );
        foreach ( $consents as $listId => $consent )
        {
            if ( $consent === null )
                continue;
            if ( !in_array( $consent['version'], $shown, true ) )
            {
                $errors['consent_version'] = $this->channel === self::CHANNEL_GRAPHQL
                    ? self::error( 'Consent', 'The consent version is not the current one: the current version is %version.', array( '%version' => $consent['version'] ) )
                    : self::error( 'Consent', 'The consent text has changed. Please read it again.' );
                continue;
            }
            if ( $input['consent_ticked'] !== null && !in_array( $consent['version'], array_map( 'strval', (array)$input['consent_ticked'] ), true ) )
                $errors['consent'] = self::error( 'Consent', 'You must agree to the consent text.' );
        }
        foreach ( (array)$input['extra_errors'] as $key => $error )
            $errors[$key] = $error;
        return array( 'errors' => $errors, 'lists' => $lists, 'consents' => $consents, 'offered_interests' => $offeredInterests );
    }

    /**
     * Creates the subscriptions with the consent recorded: the wording in the consent log, version and channel on
     * every subscription.
     */
    protected function create( $email, array $input, array $lists, array $consents, $userStatus, $ezUserId )
    {
        $data = array( 'email' => $email, 'salutation' => $input['salutation'], 'first_name' => trim( (string)$input['first_name'] ),
                       'last_name' => trim( (string)$input['last_name'] ), 'id_array' => array_keys( $lists ), 'list_array' => array_keys( $lists ),
                       'list_output_format_array' => $lists );
        if ( $ezUserId > 0 )
            $data['ez_user_id'] = $ezUserId;
        $wordings = array();
        foreach ( $consents as $listId => $consent )
            if ( $consent !== null )
                $wordings[$listId] = CjwNewsletterConsent::wording( $consent, $this->channel );
        $result = CjwNewsletterMailPreferences::withSignupConsent( $wordings, function () use ( $data, $userStatus ) {
            return CjwNewsletterSubscription::createSubscriptionByArray( $data, $userStatus, true, 'subscribe' );
        } );
        if ( is_array( $result ) && isset( $result['list_subscribe'] ) )
        {
            foreach ( $result['list_subscribe'] as $listId => $subscription )
            {
                if ( !$subscription instanceof CjwNewsletterSubscription )
                    continue;
                $subscription->setAttribute( 'consent_version', isset( $consents[$listId] ) ? (string)$consents[$listId]['version'] : '' );
                $subscription->setAttribute( 'consent_channel', $this->channel );
                $subscription->store();
            }
        }
        return $result;
    }

    /** The interests of a new subscriber, among those its lists offer (the API; the form has none of its own). */
    protected function storeInterests( CjwNewsletterUser $newsletterUser, array $input, array $offered )
    {
        $wanted = array_map( 'intval', (array)$input['interest_ids'] );
        if ( $wanted && $offered )
            CjwNewsletterInterests::setForUser( (int)$newsletterUser->attribute( 'id' ), $wanted, $offered );
    }

    /**
     * @param string $email
     * @return bool the address is on the newsletter blacklist or the kernel's suppression list
     */
    public static function isBlocked( $email )
    {
        if ( CjwNewsletterBlacklistItem::isEmailOnBlacklist( $email ) )
            return true;
        return class_exists( 'expMailSuppression' ) && CjwNewsletterMailPreferences::available() && expMailSuppression::isSuppressed( $email );
    }

    /**
     * The link the mails of an API sign-up name (cjw_newsletter.ini [GraphQLSettings] ConfirmUrl): an https: address
     * with {hash} in it, else '' (and a warning in the log).
     *
     * @param string|null $setting null: the setting of the siteaccess
     * @return string
     */
    public static function confirmUrl( $setting = null )
    {
        if ( $setting === null )
        {
            $ini = eZINI::instance( 'cjw_newsletter.ini' );
            $setting = $ini->hasVariable( 'GraphQLSettings', 'ConfirmUrl' ) ? $ini->variable( 'GraphQLSettings', 'ConfirmUrl' ) : '';
        }
        $setting = trim( (string)$setting );
        if ( $setting === '' )
            return '';
        if ( stripos( $setting, 'https://' ) !== 0 || strpos( $setting, '{hash}' ) === false || preg_match( '/[\s"<>]/', $setting ) )
        {
            eZDebug::writeWarning( 'cjw_newsletter.ini [GraphQLSettings] ConfirmUrl is not an https: address with {hash}; the mails link to the site', __METHOD__ );
            return '';
        }
        return $setting;
    }

    /** @return array the variables of a sign-up mail: confirm_url when the sign-up came with one */
    protected static function mailVariables( CjwNewsletterUser $newsletterUser, $confirmUrl )
    {
        if ( $confirmUrl === '' )
            return array();
        return array( 'confirm_url' => str_replace( '{hash}', rawurlencode( (string)$newsletterUser->attribute( 'hash' ) ), $confirmUrl ) );
    }

    /** @return array field_key, message: translated as the form shows them */
    protected static function error( $field, $message, array $values = array() )
    {
        return array( 'field_key' => ezpI18n::tr( 'cjw_newsletter/subscription', $field ),
                      'message' => ezpI18n::tr( 'cjw_newsletter/subscription', $message, null, $values ) );
    }
}

?>
