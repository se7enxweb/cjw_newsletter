<?php
/**
 * The base of the live queue delivery tests: the kernel's newsletter test case (an installed site, throwaway
 * subscribers on example.invalid, the file transport only) when the package sits in an installation that has it;
 * otherwise every test is skipped.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

$cjwnlKernelCase = dirname( __DIR__, 5 ) . '/tests/tests/extension/cjw_newsletter/cjwNewsletterTestCase.php';
if ( is_file( $cjwnlKernelCase ) )
{
    require_once $cjwnlKernelCase;

    abstract class cjwNewsletterQueueLiveTestCase extends cjwNewsletterTestCase
    {
        /** @var int[] sends whose batches tearDown removes */
        protected $sendIds = array();

        public function setUp(): void
        {
            parent::setUp();
            foreach ( array( 'TransportMethodCronjob', 'TransportMethodPreview', 'TransportMethodDirectly' ) as $name )
                if ( eZINI::instance( 'cjw_newsletter.ini' )->variable( 'NewsletterMailSettings', $name ) !== 'file' )
                    $this->fail( 'The newsletter transport is not the file transport: the test refuses to run.' );
            CjwNewsletterQueueDelivery::reset();
            CjwNewsletterThrottle::$now = null;
            CjwNewsletterBounce::$now = null;
        }

        public function tearDown(): void
        {
            if ( class_exists( 'CjwNewsletterQueueDelivery' ) )
            {
                CjwNewsletterQueueDelivery::reset();
                // A skipped test (no installed site) made no send; asking for the database there would throw.
                foreach ( $this->sendIds as $id )
                    eZDB::instance()->query( 'DELETE FROM cjwnl_send_batch WHERE edition_send_id = ' . (int)$id );
                $this->sendIds = array();
            }
            parent::tearDown();
        }

        /** Runs a part of the runner, waiting while another run holds its lock. */
        protected function runUnlocked( $method )
        {
            $cli = new CjwNewsletterJobOutput( false );
            for ( $i = 0; $i < 120; $i++ )
            {
                $totals = CjwNewsletterRunner::$method( $cli, 'test' );
                if ( empty( $totals['locked'] ) )
                    return $totals;
                usleep( 500000 );
            }
            $this->fail( "the lock of $method was held for a minute" );
        }

        /** A send of a new edition with its queue made, and its items reduced to the subscribers of this test. */
        protected function queuedSend( array $users )
        {
            $send = $this->editionContent( $this->newEdition() )->createNewsletterSendObject( time() - 5 );
            $this->runUnlocked( 'queueCreate' );
            $sendId = (int)$send->attribute( 'id' );
            $this->sendIds[] = $sendId;
            $keep = array();
            foreach ( $users as $user )
                $keep[] = (int)$user->attribute( 'id' );
            // other subscribers of the list are not this test's business: their items are closed
            eZDB::instance()->query( 'UPDATE cjwnl_edition_send_item SET status = 9 WHERE edition_send_id = ' . $sendId
                                     . ' AND newsletter_user_id NOT IN ( ' . implode( ', ', $keep ) . ' )' );
            return CjwNewsletterEditionSend::fetch( $sendId );
        }

        /** @return int a batch row of the send */
        protected function newBatch( $send )
        {
            $batch = CjwNewsletterSendBatch::create( array( 'edition_send_id' => (int)$send->attribute( 'id' ), 'channel' => 'email',
                'batch_number' => 1, 'item_count' => 100, 'status' => CjwNewsletterDeliverability::BATCH_RUNNING, 'created' => time() ) );
            $batch->store();
            return (int)$batch->attribute( 'id' );
        }

        /** @return array id => hash( status, batch_id, next_retry, processed ) of the send's items */
        protected function items( $send, $status = null )
        {
            $rows = eZDB::instance()->arrayQuery( 'SELECT id, status, batch_id, next_retry, processed FROM cjwnl_edition_send_item WHERE edition_send_id = '
                . (int)$send->attribute( 'id' ) . ( $status === null ? '' : ' AND status = ' . (int)$status ) . ' ORDER BY id' );
            $out = array();
            foreach ( (array)$rows as $row )
                $out[(int)$row['id']] = array_map( 'intval', $row );
            return $out;
        }

        protected function subscribers( $n, $label )
        {
            $users = array();
            for ( $i = 0; $i < $n; $i++ )
                $users[] = $this->newSubscriber( $label . $i );
            return $users;
        }
    }
}
else
{
    abstract class cjwNewsletterQueueLiveTestCase extends PHPUnit\Framework\TestCase
    {
        public function setUp(): void
        {
            $this->markTestSkipped( 'needs an installation with the kernel newsletter test case (tests/tests/extension/cjw_newsletter)' );
        }
    }
}
unset( $cjwnlKernelCase );
