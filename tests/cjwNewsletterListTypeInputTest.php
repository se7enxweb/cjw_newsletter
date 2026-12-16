<?php
/**
 * The list datatype validates only a request that carries its form part. Publishing from the edit-conflict page posts no
 * attribute fields; reading every field anyway built an empty list (no sender, no main siteaccess, no siteaccesses), and
 * the kernel stores the draft's input even when it is invalid. Without the form part the stored list stays as it is.
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterListTypeInputTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

class cjwNewsletterListTypeInputTestHttp
{
    public $post = array();

    public function hasPostVariable( $name )
    {
        return array_key_exists( $name, $this->post );
    }

    public function postVariable( $name )
    {
        return $this->post[$name] ?? null;
    }
}

class cjwNewsletterListTypeInputTestAttribute
{
    public $Content = null;
    public $error = null;

    public function attribute( $name )
    {
        return $name === 'id' ? 77 : 1;
    }

    public function setValidationError( $message )
    {
        $this->error = $message;
    }
}

class cjwNewsletterListTypeInputTest extends TestCase
{
    public function testWithoutItsFormPartTheListIsLeftAlone()
    {
        require_once dirname( __DIR__ ) . '/datatypes/cjwnewsletterlist/cjwnewsletterlisttype.php';
        $type = ( new ReflectionClass( 'CjwNewsletterListType' ) )->newInstanceWithoutConstructor();
        $http = new cjwNewsletterListTypeInputTestHttp();
        $http->post = array( 'PublishButton' => '1' );
        $attribute = new cjwNewsletterListTypeInputTestAttribute();

        $state = $type->validateObjectAttributeHTTPInput( $http, 'ContentObjectAttribute', $attribute );

        $this->assertSame( eZInputValidator::STATE_ACCEPTED, $state );
        $this->assertNull( $attribute->Content, 'no list object built from absent fields' );
        $this->assertNull( $attribute->error );
    }

    public function testTheGuardNamesTheFieldTheFormAlwaysSends()
    {
        $source = (string)file_get_contents( dirname( __DIR__ ) . '/datatypes/cjwnewsletterlist/cjwnewsletterlisttype.php' );
        $tpl = (string)file_get_contents( dirname( __DIR__ ) . '/design/admin4/templates/content/datatype/edit/cjwnewsletterlist.tpl' );
        $this->assertStringContainsString( "!\$http->hasPostVariable( \$prefix . 'EmailSender' . \$postfix )", $source );
        $this->assertStringContainsString( '_CjwNewsletterList_EmailSender_', $tpl );
    }
}
