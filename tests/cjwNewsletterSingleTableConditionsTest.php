<?php
/**
 * The subscriber lists and counts find a new subscriber on every database: the conditions of these one-table queries
 * name their columns without the table (the MongoDB adapter matches nothing for "table.column" there). Live style
 * (throwaway subscribers on example.invalid); skipped without an installation:
 *
 *   EXP_TEST_SITEACCESS=admin CJWNL_TEST_LIST_OBJECT_ID=<list> php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSingleTableConditionsTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once __DIR__ . '/fixtures/queue/cjwNewsletterQueueLiveTestCase.php';

class cjwNewsletterSingleTableConditionsTest extends cjwNewsletterQueueLiveTestCase
{
    public function testTheListsSubscriptionsAreListedAndCounted()
    {
        $user = $this->newSubscriber( 'stc' );
        $id = (int)$user->attribute( 'id' );
        $ids = array();
        foreach ( (array)CjwNewsletterSubscription::fetchSubscriptionListByListId( self::listObjectId(), CjwNewsletterSubscription::STATUS_APPROVED, 0, 0, true ) as $sub )
            $ids[] = (int)$sub->attribute( 'newsletter_user_id' );
        $this->assertContains( $id, $ids, 'listed' );
        $this->assertGreaterThanOrEqual( 1, CjwNewsletterSubscription::fetchSubscriptionListByListIdCount( self::listObjectId(), CjwNewsletterSubscription::STATUS_APPROVED ) );
    }

    public function testTheUserPageFiltersByStatusListAndSearch()
    {
        $user = $this->newSubscriber( 'stp' );
        $email = (string)$user->attribute( 'email' );
        $total = 0;
        $page = CjwNewsletterUser::fetchUserPage( $email, array( CjwNewsletterUser::STATUS_CONFIRMED ), self::listObjectId(), 'email', 'asc', 10, 0, $total );
        $this->assertSame( 1, $total );
        $this->assertCount( 1, $page );
        $this->assertSame( $email, (string)$page[0]->attribute( 'email' ) );
    }

    public function testTheBlacklistPageFindsTheNoteWhateverTheCase()
    {
        $email = 'nltest-stb-' . getmypid() . '-' . mt_rand() . '@example.invalid';
        $item = CjwNewsletterBlacklistItem::create( $email, 'Probe NOTE ' . getmypid() );
        $item->store();
        try
        {
            $total = 0;
            $page = CjwNewsletterBlacklistItem::fetchPage( 'probe note ' . getmypid(), 'id', 'desc', 10, 0, $total );
            $this->assertSame( 1, $total );
            $this->assertSame( $email, (string)$page[0]->attribute( 'email' ) );
        }
        finally
        {
            $item->remove();
        }
    }
}
