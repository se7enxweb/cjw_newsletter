<?php
/**
 * The bridge to the workflow extension is feature-detected and fails closed:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterWorkflowApprovalTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/editorial/cjwnewsletterworkflowapproval.php';

class cjwNewsletterWorkflowApprovalTest extends TestCase
{
    protected function tearDown(): void
    {
        CjwNewsletterWorkflowApproval::$available = null;
        CjwNewsletterWorkflowApproval::$provider = null;
    }

    public function testNotAvailableWithoutTheEngine()
    {
        CjwNewsletterWorkflowApproval::$available = false;
        CjwNewsletterWorkflowApproval::$provider = static function () {
            throw new Exception( 'must not be called' );
        };
        $this->assertFalse( CjwNewsletterWorkflowApproval::available() );
        $this->assertSame(
            array( 'state' => 'unavailable', 'workflow' => '', 'stage' => '', 'instance' => '' ),
            CjwNewsletterWorkflowApproval::state( 7, 2 )
        );
    }

    public function testNoWorkflowBoundIsPassedThrough()
    {
        CjwNewsletterWorkflowApproval::$available = true;
        CjwNewsletterWorkflowApproval::$provider = static function ( $edition, $version ) {
            return array( 'state' => 'none', 'workflow' => '', 'stage' => '', 'instance' => '' );
        };
        $this->assertSame( 'none', CjwNewsletterWorkflowApproval::state( 7, 2 )['state'] );
    }

    public function testAnswerIsNormalizedAndArgumentsAreIntegers()
    {
        CjwNewsletterWorkflowApproval::$available = true;
        $seen = array();
        CjwNewsletterWorkflowApproval::$provider = static function ( $edition, $version ) use ( &$seen ) {
            $seen = array( $edition, $version );
            return array( 'state' => 'running', 'workflow' => 'Edition review', 'stage' => 'Legal check', 'instance' => 'abc' );
        };
        $r = CjwNewsletterWorkflowApproval::state( '7', '2' );
        $this->assertSame( array( 7, 2 ), $seen );
        $this->assertSame(
            array( 'state' => 'running', 'workflow' => 'Edition review', 'stage' => 'Legal check', 'instance' => 'abc' ),
            $r
        );
    }

    public function testThrowableFailsClosed()
    {
        CjwNewsletterWorkflowApproval::$available = true;
        CjwNewsletterWorkflowApproval::$provider = static function () {
            throw new RuntimeException( 'table missing' );
        };
        $r = CjwNewsletterWorkflowApproval::state( 7, 2 );
        $this->assertSame( 'error', $r['state'] );
        $this->assertSame( 'table missing', $r['message'] );
    }

    public function testUnknownOrMalformedAnswerFailsClosed()
    {
        CjwNewsletterWorkflowApproval::$available = true;
        foreach ( array( null, 'approved', array(), array( 'state' => 'published' ) ) as $bad )
        {
            CjwNewsletterWorkflowApproval::$provider = static function () use ( $bad ) {
                return $bad;
            };
            $this->assertSame( 'error', CjwNewsletterWorkflowApproval::state( 7, 2 )['state'] );
        }
    }
}
