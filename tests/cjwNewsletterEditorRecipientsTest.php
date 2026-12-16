<?php
/**
 * The editors an alert goes to, and the mail to them. No kernel, no database server:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterEditorRecipientsTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/deliverability/cjwnewslettereditorrecipients.php';
require_once dirname( __DIR__ ) . '/classes/deliverability/cjwnewslettereditormail.php';

class cjwNewsletterEditorRecipientsTest extends TestCase
{
    /** @var string[] the policy functions asked for */
    private $asked = array();

    protected function setUp(): void
    {
        $this->asked = array();
        // 1, 2, 3 enabled with the policy; 4 disabled; 5 enabled without the policy; 10 anonymous; 99 no user
        $users = array( 1 => true, 2 => true, 3 => true, 4 => false, 5 => true, 10 => true );
        $noPolicy = array( 5 );
        $groups = array( 20 => array( 2, 3, 4 ), 21 => array() );
        CjwNewsletterEditorRecipients::$lookup = array(
            'user' => function ( $id ) use ( $users ) { return array_key_exists( $id, $users ) ? $users[$id] : null; },
            'policy' => function ( $id, $fn ) use ( $noPolicy ) { $this->asked[] = $fn; return !in_array( $id, $noPolicy, true ); },
            'members' => function ( $groupId ) use ( $groups ) { return isset( $groups[$groupId] ) ? $groups[$groupId] : array(); },
            'anonymous' => function () { return 10; },
        );
    }

    protected function tearDown(): void
    {
        CjwNewsletterEditorRecipients::$lookup = null;
        CjwNewsletterEditorMail::$sender = null;
        CjwNewsletterEditorMail::$addressLookup = null;
    }

    public function testLeavesOutDisabledAnonymousAndWithoutPolicy()
    {
        $this->assertSame( array( 1 ), CjwNewsletterEditorRecipients::resolve( array( 1, 4, 5, 10 ), array(), 0, 'send' ) );
    }

    public function testEmptyGroupAddsNobody()
    {
        $this->assertSame( array(), CjwNewsletterEditorRecipients::resolve( array(), array( 21, 77 ), 0, 'send' ) );
    }

    public function testCreatorZeroOrNoUserIsLeftOut()
    {
        $this->assertSame( array( 1 ), CjwNewsletterEditorRecipients::resolve( array( 1 ), array(), 0, 'send' ) );
        $this->assertSame( array( 1 ), CjwNewsletterEditorRecipients::resolve( array( 1 ), array(), 99, 'send' ) );
    }

    public function testUsersGroupMembersAndCreatorAreMergedWithoutDuplicates()
    {
        $this->assertSame( array( 1, 2, 3 ), CjwNewsletterEditorRecipients::resolve( array( 1, 2 ), array( 20 ), 3, 'send' ) );
        $this->assertSame( array( 'send' ), array_values( array_unique( $this->asked ) ) );
    }

    public function testMembersComeOnlyFromTheGroup()
    {
        $this->assertSame( array( 2, 3 ), CjwNewsletterEditorRecipients::resolve( array(), array( 20 ), 0, 'send' ) );
    }

    public function testCreatorIsTheOnlySource()
    {
        $this->assertSame( array( 3 ), CjwNewsletterEditorRecipients::resolve( array(), array(), 3, 'send' ) );
    }

    public function testAnonymousInAGroupOrAsCreatorIsLeftOut()
    {
        $l = CjwNewsletterEditorRecipients::$lookup;
        $l['members'] = function ( $groupId ) { return array( 10, 1 ); };
        CjwNewsletterEditorRecipients::$lookup = $l;
        $this->assertSame( array( 1 ), CjwNewsletterEditorRecipients::resolve( array(), array( 20 ), 0, 'send' ) );
        $this->assertSame( array(), CjwNewsletterEditorRecipients::resolve( array(), array(), 10, 'send' ) );
    }

    public function testGroupWithOnlyADisabledMemberAddsNobody()
    {
        $l = CjwNewsletterEditorRecipients::$lookup;
        $l['members'] = function ( $groupId ) { return array( 4 ); };
        CjwNewsletterEditorRecipients::$lookup = $l;
        $this->assertSame( array(), CjwNewsletterEditorRecipients::resolve( array(), array( 20 ), 0, 'send' ) );
    }

    public function testThrowingSenderIsNotCountedAndOthersStillGetMail()
    {
        $got = array();
        CjwNewsletterEditorMail::$addressLookup = function ( $id ) { return 'user' . $id . '@example.org'; };
        CjwNewsletterEditorMail::$sender = function ( $address ) use ( &$got ) {
            if ( $address === 'user2@example.org' )
                throw new RuntimeException( 'boom' );
            $got[] = $address;
            return true;
        };
        $this->assertSame( 2, CjwNewsletterEditorMail::send( array( 1, 2, 3 ), 'S', 'T' ) );
        $this->assertSame( array( 'user1@example.org', 'user3@example.org' ), $got );
    }

    public function testSendCountsSkipsUsersWithoutAddress()
    {
        $mails = array();
        CjwNewsletterEditorMail::$addressLookup = function ( $id ) { return $id === 2 ? '' : 'user' . $id . '@example.org'; };
        CjwNewsletterEditorMail::$sender = function ( $address, $subject, $text ) use ( &$mails ) {
            $mails[] = array( $address, $subject, $text );
            return $address !== 'user3@example.org';
        };
        $this->assertSame( 1, CjwNewsletterEditorMail::send( array( 1, 2, 3 ), 'Subject', 'Body' ) );
        $this->assertSame( array( array( 'user1@example.org', 'Subject', 'Body' ), array( 'user3@example.org', 'Subject', 'Body' ) ), $mails );
    }

    public function testSendWithEmptyListSendsNothing()
    {
        $called = false;
        CjwNewsletterEditorMail::$sender = function () use ( &$called ) { $called = true; return true; };
        $this->assertSame( 0, CjwNewsletterEditorMail::send( array(), 'S', 'T' ) );
        $this->assertFalse( $called );
    }
}
