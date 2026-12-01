<?php
/**
 * The sign-up service (CjwNewsletterSignup) and the consent it records, on the installed site: checks before the
 * address is looked up, the same answer for new, known, blacklisted and limited addresses, the consent log row of a
 * sign-up and the columns of its subscriptions; and the HTML form (newsletter/subscribe) on top of it.
 *
 * Live: throwaway nltest-*@example.invalid data on the site of the kernel's live newsletter tests, mail through the
 * file transport. Run in a kernel tree:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSignupLiveTest.php
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once __DIR__ . '/cjwNewsletterSignupLiveCase.php';

class cjwNewsletterSignupLiveTest extends cjwNewsletterSignupLiveCase
{
    protected function signup( $channel = 'form', array $limits = array() )
    {
        return new CjwNewsletterSignup( $channel, $this->limits( $limits ) );
    }

    protected function input( $email, array $more = array() )
    {
        return $more + array( 'email' => $email, 'lists' => array( self::listObjectId() => array() ), 'consent_versions' => array( '2026-11' ),
                              'consent_ticked' => array( '2026-11' ), 'first_name' => 'New', 'last_name' => 'Person' );
    }

    // ------------------------------------------------------------------ the service

    public function testNewAddressPendingAndOptInMail()
    {
        $this->consent( '2026-11', 'T1' );
        $email = $this->newEmail( 'new' );
        $answer = $this->signup()->subscribe( $this->input( $email ) );
        $this->assertSame( array(), $answer['errors'] );
        $this->assertSame( 'ACCEPTED', $answer['status'] );
        $rows = $this->subscriptionRows( $email );
        $this->assertCount( 1, $rows );
        $this->assertSame( array( (int)self::listObjectId(), CjwNewsletterSubscription::STATUS_PENDING, '2026-11', 'form' ),
                           array( (int)$rows[0]['list_contentobject_id'], (int)$rows[0]['status'], $rows[0]['consent_version'], $rows[0]['consent_channel'] ) );
        $mails = $this->mails();
        $this->assertCount( 1, $mails, 'one opt-in mail' );
        $this->assertStringContainsString( $email, $mails[0] );
        $this->assertStringContainsString( '/newsletter/configure/' . $answer['newsletter_user']->attribute( 'hash' ), $mails[0] );
    }

    public function testConsentRowCarriesSignupWording()
    {
        if ( !CjwNewsletterMailPreferences::available() )
            $this->markTestSkipped( 'the site has no e-mail preferences (consent log)' );
        $this->consent( '2026-11', 'T1' );
        $email = $this->newEmail( 'consent' );
        $this->signup( 'graphql' )->subscribe( $this->input( $email, array( 'consent_ticked' => null ) ) );
        $rows = $this->consentRows( $email );
        $this->assertCount( 1, $rows, json_encode( $rows ) );
        $this->assertSame( array( 'action' => 'pending', 'source' => 'signup', 'wording' => 'T1 [consent version 2026-11, graphql]' ), $rows[0] );
        $this->assertSame( 'graphql', $this->subscriptionRows( $email )[0]['consent_channel'] );
    }

    public function testListTextWins()
    {
        $this->consent( '2026-11', 'T1', array( self::listObjectId() => 'b-1' ), array( self::listObjectId() => 'T2' ) );
        $email = $this->newEmail( 'listtext' );
        $answer = $this->signup()->subscribe( $this->input( $email, array( 'consent_versions' => array( 'b-1' ), 'consent_ticked' => array( 'b-1' ) ) ) );
        $this->assertSame( 'ACCEPTED', $answer['status'], json_encode( $answer['errors'] ) );
        $this->assertSame( 'b-1', $this->subscriptionRows( $email )[0]['consent_version'] );
        if ( CjwNewsletterMailPreferences::available() )
            $this->assertSame( 'T2 [consent version b-1, form]', $this->consentRows( $email )[0]['wording'] );
    }

    public function testOutsideScopeUnchanged()
    {
        if ( !CjwNewsletterMailPreferences::available() )
            $this->markTestSkipped( 'the site has no e-mail preferences (consent log)' );
        $user = $this->newSubscriber( 'bridge', CjwNewsletterUser::STATUS_PENDING, CjwNewsletterSubscription::STATUS_PENDING );
        $rows = $this->consentRows( $user->attribute( 'email' ) );
        $this->assertSame( 'pending', $rows[0]['action'] );
        $this->assertSame( 'bridge', $rows[0]['source'] );
        $this->assertStringContainsString( 'waiting for the confirmation', $rows[0]['wording'] );
        // an empty column: '' on most engines, NULL on Oracle, which stores an empty string as NULL
        $this->assertSame( '', (string)$this->subscriptionRows( $user->attribute( 'email' ) )[0]['consent_channel'] );
    }

    public function testScopeEndsOnException()
    {
        if ( !CjwNewsletterMailPreferences::available() )
            $this->markTestSkipped( 'the site has no e-mail preferences (consent log)' );
        try
        {
            CjwNewsletterMailPreferences::withSignupConsent( 'T1 [consent version 1, form]', function () { throw new RuntimeException( 'stop' ); } );
            $this->fail( 'the exception comes through' );
        }
        catch ( RuntimeException $e )
        {
            $this->assertSame( 'stop', $e->getMessage() );
        }
        $user = $this->newSubscriber( 'after', CjwNewsletterUser::STATUS_PENDING, CjwNewsletterSubscription::STATUS_PENDING );
        $this->assertSame( 'bridge', $this->consentRows( $user->attribute( 'email' ) )[0]['source'] );
    }

    public function testOwnAccountAddressConfirmedWithoutMail()
    {
        // a signed-in account of its own (never stored): the site's admin may be a subscriber already
        $email = $this->newEmail( 'own' );
        $account = new eZUser( array( 'contentobject_id' => 900000000 + getmypid() % 1000000, 'login' => 'nltest-own', 'email' => $email ) );
        $this->assertTrue( $account->isRegistered() );
        $this->consent( '2026-11', 'T1' );
        $answer = $this->signup()->subscribe( $this->input( $email ), $account );
        $this->assertSame( 'SUBSCRIBED', $answer['status'], json_encode( $answer['errors'] ) );
        $rows = $this->subscriptionRows( $email );
        $this->assertContains( (int)$rows[0]['status'], array( CjwNewsletterSubscription::STATUS_CONFIRMED, CjwNewsletterSubscription::STATUS_APPROVED ), 'active at once' );
        $this->assertSame( '2026-11', $rows[0]['consent_version'] );
        $this->assertSame( array(), $this->outbox(), 'no mail' );
        if ( CjwNewsletterMailPreferences::available() )
            $this->assertSame( 'signup', $this->consentRows( $email )[0]['source'] );
    }

    public function testOtherAddressOfASignedInUserIsPending()
    {
        $this->consent( '2026-11', 'T1' );
        $email = $this->newEmail( 'other' );
        $answer = $this->signup()->subscribe( $this->input( $email ), eZUser::fetchByName( 'admin' ) );
        $this->assertSame( 'ACCEPTED', $answer['status'] );
        $this->assertSame( CjwNewsletterSubscription::STATUS_PENDING, (int)$this->subscriptionRows( $email )[0]['status'] );
        $this->assertCount( 1, $this->outbox() );
    }

    public function testKnownAddressChangesNothing()
    {
        $this->consent( '2026-11', 'T1' );
        $user = $this->newSubscriber( 'known' );
        $email = $user->attribute( 'email' );
        $before = $this->subscriptionRows( $email );
        $consentBefore = $this->consentRows( $email );
        $answer = $this->signup()->subscribe( $this->input( $email, array( 'first_name' => 'Changed', 'last_name' => 'Other' ) ) );
        $this->assertSame( 'ACCEPTED', $answer['status'], json_encode( $answer['errors'] ) );
        $this->assertNull( $answer['newsletter_user'], 'nothing of the person comes back' );
        $this->assertSame( $before, $this->subscriptionRows( $email ), 'no subscription changed' );
        $this->assertSame( 'Test', CjwNewsletterUser::fetch( $user->attribute( 'id' ) )->attribute( 'first_name' ), 'the name is unchanged' );
        $this->assertSame( $consentBefore, $this->consentRows( $email ), 'no consent row for a known address' );
        $mails = $this->mails();
        $this->assertCount( 1, $mails, 'the information mail' );
        $this->assertStringContainsString( '/newsletter/configure/' . $user->attribute( 'hash' ), $mails[0] );
    }

    public function testAddressIsMatchedCaseInsensitively()
    {
        $this->consent( '2026-11', 'T1' );
        $user = $this->newSubscriber( 'case' );
        $email = $user->attribute( 'email' );
        $answer = $this->signup( 'form', array( 'SubscribeLimitPerAddress' => 1 ) )->subscribe( $this->input( ' ' . strtoupper( $email ) . ' ' ) );
        $this->assertSame( 'ACCEPTED', $answer['status'] );
        $this->assertSame( 1, $this->userCount( $email ), 'no second newsletter user' );
        $this->assertCount( 1, $this->outbox(), 'the information mail' );
        $this->signup( 'form', array( 'SubscribeLimitPerAddress' => 1 ) )->subscribe( $this->input( $email ) );
        $this->assertCount( 1, $this->outbox(), 'the same counter for both spellings' );
    }

    public function testBlacklistedGetsNoMail()
    {
        $this->consent( '2026-11', 'T1' );
        $email = $this->newEmail( 'black' );
        $this->blacklist( $email );
        $answer = $this->signup()->subscribe( $this->input( $email ) );
        $this->assertSame( 'ACCEPTED', $answer['status'] );
        $this->assertSame( array(), $this->outbox() );
        $this->assertSame( 0, $this->userCount( $email ), 'nothing stored' );
        $known = $this->newSubscriber( 'blackknown' );
        $this->blacklist( $known->attribute( 'email' ) );
        $this->assertSame( 'ACCEPTED', $this->signup()->subscribe( $this->input( $known->attribute( 'email' ) ) )['status'] );
        $this->assertSame( array(), $this->outbox() );
    }

    public function testOverAddressLimitSendsNothing()
    {
        $this->consent( '2026-11', 'T1' );
        $email = $this->newEmail( 'limit' );
        $signup = $this->signup( 'form', array( 'SubscribeLimitPerAddress' => 2 ) );
        foreach ( array( 1, 2, 2, 2 ) as $expected )
        {
            $this->assertSame( 'ACCEPTED', $signup->subscribe( $this->input( $email ) )['status'] );
            $this->assertCount( $expected, $this->outbox() );
        }
    }

    public function testInputErrorsBeforeLookup()
    {
        $this->consent( '2026-11', 'T1' );
        $known = $this->newSubscriber( 'errknown' );
        $new = $this->newEmail( 'errnew' );
        $forKnown = $this->signup()->subscribe( $this->input( $known->attribute( 'email' ), array( 'lists' => array() ) ) );
        $forNew = $this->signup()->subscribe( $this->input( $new, array( 'lists' => array() ) ) );
        $this->assertNull( $forKnown['status'] );
        $this->assertSame( array( 'list_array' ), array_keys( $forKnown['errors'] ) );
        $this->assertSame( $forNew['errors'], $forKnown['errors'], 'the same errors for a known and a new address' );
        $this->assertSame( array(), $this->outbox() );
        $this->assertSame( 0, $this->userCount( $new ) );
    }

    public function testListNotAllowed()
    {
        $this->consent( '2026-11', 'T1' );
        $email = $this->newEmail( 'notallowed' );
        $answer = $this->signup( 'graphql' )->subscribe( $this->input( $email, array( 'consent_ticked' => null ) ), null, array() );
        $this->assertArrayHasKey( 'list:' . self::listObjectId(), $answer['errors'] );
        $this->assertStringContainsString( (string)self::listObjectId(), $answer['errors']['list:' . self::listObjectId()]['message'] );
        $this->assertSame( 0, $this->userCount( $email ) );
        $this->assertSame( array(), $this->outbox() );
    }

    public function testInterestNotOffered()
    {
        $this->consent( '2026-11', 'T1' );
        $email = $this->newEmail( 'interest' );
        $answer = $this->signup( 'graphql' )->subscribe( $this->input( $email, array( 'consent_ticked' => null, 'interest_ids' => array( 987654 ) ) ) );
        $this->assertArrayHasKey( 'interest:987654', $answer['errors'] );
        $this->assertStringContainsString( '987654', $answer['errors']['interest:987654']['message'] );
        $this->assertSame( 0, $this->userCount( $email ) );
    }

    public function testOutputFormatNotOffered()
    {
        $this->consent( '2026-11', 'T1' );
        $email = $this->newEmail( 'format' );
        $answer = $this->signup( 'graphql' )->subscribe( $this->input( $email, array( 'consent_ticked' => null, 'lists' => array( self::listObjectId() => array( 77 ) ) ) ) );
        $this->assertArrayHasKey( 'output_format:' . self::listObjectId() . ':77', $answer['errors'] );
        $this->assertStringContainsString( '77', reset( $answer['errors'] )['message'] );
        $this->assertSame( 0, $this->userCount( $email ) );
    }

    public function testStaleConsentVersion()
    {
        $this->consent( '2026-12', 'T1' );
        $email = $this->newEmail( 'stale' );
        $api = $this->signup( 'graphql' )->subscribe( $this->input( $email, array( 'consent_ticked' => null, 'consent_versions' => array( '2026-11' ) ) ) );
        $this->assertArrayHasKey( 'consent_version', $api['errors'] );
        $this->assertStringContainsString( '2026-12', $api['errors']['consent_version']['message'] );
        $form = $this->signup()->subscribe( $this->input( $email, array( 'consent_versions' => array( '2026-11' ), 'consent_ticked' => array( '2026-11' ) ) ) );
        $this->assertArrayHasKey( 'consent_version', $form['errors'] );
        $this->assertSame( 0, $this->userCount( $email ) );
        $this->assertSame( array(), $this->outbox() );
    }

    public function testMissingTick()
    {
        $this->consent( '2026-11', 'T1' );
        $email = $this->newEmail( 'tick' );
        $answer = $this->signup()->subscribe( $this->input( $email, array( 'consent_ticked' => array() ) ) );
        $this->assertSame( array( 'consent' ), array_keys( $answer['errors'] ) );
        $this->assertSame( 0, $this->userCount( $email ) );
    }

    public function testNothingConfiguredAsBefore()
    {
        $this->consent( '', '' );
        $email = $this->newEmail( 'none' );
        $answer = $this->signup()->subscribe( $this->input( $email, array( 'consent_versions' => array(), 'consent_ticked' => array() ) ) );
        $this->assertSame( 'ACCEPTED', $answer['status'], json_encode( $answer['errors'] ) );
        $row = $this->subscriptionRows( $email )[0];
        // the version is empty: '' on most engines, NULL on Oracle, which stores an empty string as NULL
        $this->assertSame( array( '', 'form' ), array( (string)$row['consent_version'], (string)$row['consent_channel'] ) );
        if ( CjwNewsletterMailPreferences::available() )
            $this->assertSame( 'bridge', $this->consentRows( $email )[0]['source'], 'the system text, as before' );
    }

    public function testShippedDefaultConsentIsTheTranslatedDefaultText()
    {
        $this->consent( '1', '' );
        $consent = CjwNewsletterConsent::forList( self::listObjectId() );
        $this->assertSame( '1', $consent['version'] );
        $this->assertSame( ezpI18n::tr( 'cjw_newsletter/consent', CjwNewsletterConsent::DEFAULT_TEXT ), $consent['text'] );
    }

    public function testSubscriptionViewShowsConsent()
    {
        $this->consent( '2026-11', 'T1' );
        $email = $this->newEmail( 'view' );
        $this->signup( 'graphql' )->subscribe( $this->input( $email, array( 'consent_ticked' => null ) ) );
        $id = CjwNewsletterSubscription::fetchByListIdAndNewsletterUserId( self::listObjectId(), CjwNewsletterUser::fetchByEmail( $email )->attribute( 'id' ) )->attribute( 'id' );
        $label = ezpI18n::tr( 'cjw_newsletter/subscription_view', 'Consent' );
        $page = $this->runView( 'subscription_view', array( $id ) );
        $this->assertViewOk( $page );
        $this->assertMatchesRegularExpression( '#' . preg_quote( $label, '#' ) . '</th>\s*<td>\s*2026-11 \(graphql\)#', $page['content'] );
        $plain = $this->newSubscriber( 'viewplain' );
        $page = $this->runView( 'subscription_view', array( $this->subscriptionOf( $plain )->attribute( 'id' ) ) );
        $this->assertViewOk( $page );
        $this->assertDoesNotMatchRegularExpression( '#' . preg_quote( $label, '#' ) . '</th>#', $page['content'], 'no consent line without a version' );
    }

    // ------------------------------------------------------------------ the HTML form

    protected function post( $email, array $more = array() )
    {
        return $more + array( 'SubscribeButton' => 'Subscribe', 'Subscription_Email' => $email, 'Subscription_FirstName' => 'Form', 'Subscription_LastName' => 'Person',
                              'Subscription_IdArray' => array( self::listObjectId() ), 'Subscription_ListArray' => array( self::listObjectId() ),
                              'Subscription_ConsentVersion' => array( '2026-11' ), 'Subscription_ConsentTicked' => array( '2026-11' ) );
    }

    public function testFormShowsConsentAndRequiresTick()
    {
        $this->consent( '2026-11', 'NLTEST consent text <b>' );
        $this->loginAnonymous();
        $page = $this->runView( 'subscribe' );
        $this->assertViewOk( $page );
        $this->assertStringContainsString( 'NLTEST consent text &lt;b&gt;', $page['content'], 'the text, washed' );
        $this->assertStringContainsString( 'name="Subscription_ConsentVersion[]" value="2026-11"', $page['content'] );
        $this->assertStringContainsString( 'name="Subscription_ConsentTicked[]"', $page['content'] );
        $email = $this->newEmail( 'formtick' );
        $refused = $this->runView( 'subscribe', array(), $this->post( $email, array( 'Subscription_ConsentTicked' => array() ) ) );
        $this->assertStringContainsString( ezpI18n::tr( 'cjw_newsletter/subscription', 'You must agree to the consent text.' ), $refused['content'] );
        $this->assertSame( 0, $this->userCount( $email ) );
        $this->assertSame( array(), $this->outbox() );
        $this->runView( 'subscribe', array(), $this->post( $email ) );
        $row = $this->subscriptionRows( $email )[0];
        $this->assertSame( array( '2026-11', 'form' ), array( $row['consent_version'], $row['consent_channel'] ) );
        $this->assertCount( 1, $this->outbox() );
    }

    public function testFormRefusesStaleVersion()
    {
        $this->consent( '2026-12', 'NLTEST text of December' );
        $this->loginAnonymous();
        $email = $this->newEmail( 'formstale' );
        $page = $this->runView( 'subscribe', array(), $this->post( $email ) );
        $this->assertStringContainsString( ezpI18n::tr( 'cjw_newsletter/subscription', 'The consent text has changed. Please read it again.' ), $page['content'] );
        $this->assertStringContainsString( 'NLTEST text of December', $page['content'], 'the form again with the current text' );
        $this->assertStringContainsString( 'value="2026-12"', $page['content'] );
        $this->assertSame( 0, $this->userCount( $email ) );
        $this->assertSame( array(), $this->outbox() );
    }

    public function testFormWithoutConsentAsBefore()
    {
        $this->consent( '', '' );
        $this->loginAnonymous();
        $page = $this->runView( 'subscribe' );
        $this->assertStringNotContainsString( 'Subscription_ConsentTicked', $page['content'] );
        $email = $this->newEmail( 'formnone' );
        $this->runView( 'subscribe', array(), $this->post( $email, array( 'Subscription_ConsentVersion' => array(), 'Subscription_ConsentTicked' => array() ) ) );
        $this->assertCount( 1, $this->subscriptionRows( $email ) );
        $this->assertCount( 1, $this->outbox() );
    }

    public function testFormKnownAddressGetsSameWarnings()
    {
        $this->consent( '2026-11', 'T1' );
        $this->loginAnonymous();
        $known = $this->newSubscriber( 'formknown' );
        $new = $this->newEmail( 'formnew' );
        $noList = array( 'Subscription_ListArray' => array() );
        $forKnown = $this->runView( 'subscribe', array(), $this->post( $known->attribute( 'email' ), $noList ) );
        $forNew = $this->runView( 'subscribe', array(), $this->post( $new, $noList ) );
        $warning = ezpI18n::tr( 'cjw_newsletter/subscription', 'You must choose a list for subscription.' );
        $this->assertStringContainsString( $warning, $forKnown['content'] );
        $this->assertStringContainsString( $warning, $forNew['content'] );
        $strip = function ( $html, $email ) { return str_replace( $email, '', $html ); };
        $this->assertSame( $strip( $forNew['content'], $new ), $strip( $forKnown['content'], $known->attribute( 'email' ) ), 'the same page for a known and a new address' );
        $this->assertSame( array(), $this->outbox() );
    }

    public function testFormSamePageForKnownAndNew()
    {
        $this->consent( '2026-11', 'T1' );
        $this->loginAnonymous();
        $known = $this->newSubscriber( 'pageknown' );
        $new = $this->newEmail( 'pagenew' );
        $forKnown = $this->runView( 'subscribe', array(), $this->post( $known->attribute( 'email' ) ) );
        $forNew = $this->runView( 'subscribe', array(), $this->post( $new ) );
        $this->assertSame( str_replace( $new, '', $forNew['content'] ), str_replace( $known->attribute( 'email' ), '', $forKnown['content'] ) );
        $this->assertCount( 2, $this->outbox(), 'the opt-in mail and the information mail' );
    }
}
