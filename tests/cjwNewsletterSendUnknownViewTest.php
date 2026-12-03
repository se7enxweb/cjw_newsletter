<?php
/**
 * newsletter/send_unknown on the real database: an administrator sends the items of unknown outcome of a send again
 * or closes them (POST only), a user without the newsletter's send permission changes nothing. Live style
 * (throwaway subscribers on example.invalid); skipped without an installation:
 *
 *   EXP_TEST_SITEACCESS=admin CJWNL_TEST_LIST_OBJECT_ID=<list> php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterSendUnknownViewTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once __DIR__ . '/fixtures/queue/cjwNewsletterQueueLiveTestCase.php';

class cjwNewsletterSendUnknownViewTest extends cjwNewsletterQueueLiveTestCase
{
    private $method = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null;
    }

    public function tearDown(): void
    {
        if ( $this->method === null )
            unset( $_SERVER['REQUEST_METHOD'] );
        else
            $_SERVER['REQUEST_METHOD'] = $this->method;
        parent::tearDown();
    }

    /** @return array the send and the ids of its two unknown items */
    private function unknownSend( $label )
    {
        $send = $this->queuedSend( $this->subscribers( 2, $label ) );
        $ids = array_keys( $this->items( $send, CjwNewsletterEditionSendItem::STATUS_NEW ) );
        eZDB::instance()->query( 'UPDATE cjwnl_edition_send_item SET status = 3 WHERE id IN ( ' . implode( ', ', $ids ) . ' )' );
        return array( $send, $ids );
    }

    public function testSendAgain()
    {
        list( $send, $ids ) = $this->unknownSend( 'ua' );
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $r = $this->runView( 'send_unknown', array( (int)$send->attribute( 'id' ) ), array( 'UnknownAction' => 'resend' ) );
        $this->assertNotEmpty( $r['redirect'], 'back to the edition' );
        foreach ( $ids as $id )
        {
            $this->assertSame( CjwNewsletterEditionSendItem::STATUS_NEW, $this->items( $send )[$id]['status'] );
            $this->assertSame( 0, $this->items( $send )[$id]['next_retry'] );
        }
    }

    public function testClose()
    {
        list( $send, $ids ) = $this->unknownSend( 'uc' );
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->runView( 'send_unknown', array( (int)$send->attribute( 'id' ) ), array( 'UnknownAction' => 'close' ) );
        foreach ( $ids as $id )
            $this->assertSame( CjwNewsletterEditionSendItem::STATUS_ABORT, $this->items( $send )[$id]['status'] );
    }

    public function testGetChangesNothing()
    {
        list( $send, $ids ) = $this->unknownSend( 'ug' );
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->runView( 'send_unknown', array( (int)$send->attribute( 'id' ) ), array( 'UnknownAction' => 'close' ) );
        foreach ( $ids as $id )
            $this->assertSame( CjwNewsletterEditionSendItem::STATUS_UNKNOWN, $this->items( $send )[$id]['status'] );
    }

    public function testWithoutTheSendPermissionNothingChanges()
    {
        list( $send, $ids ) = $this->unknownSend( 'un' );
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->loginAnonymous();
        $r = $this->runView( 'send_unknown', array( (int)$send->attribute( 'id' ) ), array( 'UnknownAction' => 'resend' ) );
        $this->loginAdmin();
        $this->assertNotSame( eZModule::STATUS_OK, $r['exit'], 'refused' );
        foreach ( $ids as $id )
            $this->assertSame( CjwNewsletterEditionSendItem::STATUS_UNKNOWN, $this->items( $send )[$id]['status'] );
    }

    public function testWrongActionChangesNothing()
    {
        list( $send, $ids ) = $this->unknownSend( 'uw' );
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->runView( 'send_unknown', array( (int)$send->attribute( 'id' ) ), array( 'UnknownAction' => 'delete' ) );
        foreach ( $ids as $id )
            $this->assertSame( CjwNewsletterEditionSendItem::STATUS_UNKNOWN, $this->items( $send )[$id]['status'] );
    }
}
