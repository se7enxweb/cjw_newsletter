<?php
/**
 * newsletter/configure is reached by the hash of the subscriber alone, without a login: every id it is posted goes on as
 * an integer, as in newsletter/subscribe, and CjwNewsletterSubscription::createSubscriptionByArray() casts the ids of
 * any caller. Live: throwaway nltest-*@example.invalid data on the site of the kernel's live newsletter tests. Run in a
 * kernel tree:
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterConfigureInputLiveTest.php
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once __DIR__ . '/cjwNewsletterSignupLiveCase.php';

class cjwNewsletterConfigureInputLiveTest extends cjwNewsletterSignupLiveCase
{
    public function testConfigureCastsThePostedIds()
    {
        $person = $this->newSubscriber( 'configure-ids' );
        $listId = (int)self::listObjectId();
        $this->loginAnonymous();
        $page = $this->runView( 'configure', array( $person->attribute( 'hash' ) ), array(
            'ConfirmButton' => 'Confirm',
            'Subscription_IdArray' => array( $listId . "' OR '1'='1" ),
            'Subscription_ListArray' => array( $listId . ' OR 1=1' ),
            "Subscription_OutputFormatArray_$listId" => array( "0' OR '1'='1" ) ) );
        $this->assertViewOk( $page );
        $subscription = $this->subscriptionOf( CjwNewsletterUser::fetch( $person->attribute( 'id' ) ) );
        $this->assertInstanceOf( 'CjwNewsletterSubscription', $subscription, 'the list of the cast id keeps its subscription' );
        $this->assertSame( $listId, (int)$subscription->attribute( 'list_contentobject_id' ) );
        $this->assertSame( array( 0 ), array_values( array_map( 'intval', (array)$subscription->attribute( 'output_format_array' ) ) ) );
    }

    public function testCreateSubscriptionByArrayCastsTheIdsOfEveryCaller()
    {
        $person = $this->newSubscriber( 'by-array-ids' );
        $listId = (int)self::listObjectId();
        $result = CjwNewsletterSubscription::createSubscriptionByArray( array(
            'email' => $person->attribute( 'email' ), 'first_name' => 'Array', 'last_name' => 'Person', 'salutation' => '',
            'ez_user_id' => 0,
            'id_array' => array( $listId . 'abc' ), 'list_array' => array( $listId . ' OR 1=1' ),
            'list_output_format_array' => array( $listId . 'x' => array( '0 OR 1' ) ) ), CjwNewsletterUser::STATUS_PENDING, false, 'configure' );
        $this->assertSame( array( $listId ), array_keys( $result['list_subscribe'] ), 'one list, by its integer id' );
        $this->assertSame( array(), $result['list_remove'] );
    }
}
