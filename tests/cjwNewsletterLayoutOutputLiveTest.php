<?php
/**
 * A layout edition through the output command against a live installation (admin siteaccess, the kernel's
 * newsletter test base, throwaway editions and layouts; skipped without a site or without explayouts):
 *
 *  - a classic edition is rendered by the skin's templates as before
 *  - a layout edition is rendered inside the skin's layout frame (header, footer, unsubscribe link)
 *  - the text part: a button is its label and absolute address, a divider a line of dashes, a spacer an empty line
 *  - two columns are a table with inline widths, free HTML loses its script
 *  - a placeholder in a text block is filled per subscriber (escaped in HTML), a button link is tracked
 *  - a send keeps the output it was made with when the layout changes afterwards
 *  - a block whose mail rendering is gone is left out and reported
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutOutputLiveTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

$cjwnlBase = dirname( __DIR__, 3 ) . '/tests/tests/extension/cjw_newsletter/cjwNewsletterTestCase.php';
if ( is_file( $cjwnlBase ) && !class_exists( 'cjwNewsletterTestCase', false ) )
    require_once $cjwnlBase;
unset( $cjwnlBase );

if ( !class_exists( 'cjwNewsletterTestCase', false ) )
{
    class cjwNewsletterLayoutOutputLiveTest extends PHPUnit\Framework\TestCase
    {
        public function testNeedsTheKernelsNewsletterTests()
        {
            $this->markTestSkipped( 'Kernel not available: tests/tests/extension/cjw_newsletter/cjwNewsletterTestCase.php is missing' );
        }
    }
    return;
}

require_once __DIR__ . '/fixtures/layout/cjwNewsletterLayoutLiveTestCase.php';

class cjwNewsletterLayoutOutputLiveTest extends cjwNewsletterLayoutLiveTestCase
{
    public function testClassicEditionUnchanged()
    {
        $edition = $this->newEdition();
        $out = $this->editionOutput( $edition );
        $this->assertStringContainsString( 'NLTEST article title', $out['body']['html'] );
        $this->assertStringContainsString( 'NLTEST article title', $out['body']['text'] );
        $this->assertArrayNotHasKey( 'layout', $out );
        $this->assertStringEndsWith( '/outputformat/html.tpl', $out['template'] );
    }

    public function testSkinFrame()
    {
        $edition = $this->newEdition();
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST block text in the frame' ) );
        $this->publish( $row );
        $out = $this->editionOutput( $edition, 'news' );
        $html = $out['body']['html'];
        $this->assertStringEndsWith( '/news/outputformat/layout_html.tpl', $out['template'] );
        $this->assertStringContainsString( 'images/newsletter/skin/news/logo.png', $html, 'the header of news' );
        $this->assertStringContainsString( 'background-color:#222222', $html, 'the footer of news' );
        $this->assertStringContainsString( '[[unsubscribe_url]]', $html );
        $this->assertStringContainsString( 'NLTEST block text in the frame', $html );
        $this->assertLessThan( strpos( $html, 'background-color:#222222' ), strpos( $html, 'NLTEST block text in the frame' ), 'the block is above the footer' );
        $this->assertStringNotContainsString( 'NLTEST article title', $html, 'the classic body is not drawn' );
        $this->assertStringContainsString( 'NLTEST block text in the frame', $out['body']['text'] );
        $this->assertStringContainsString( '[[unsubscribe_url]]', $out['body']['text'] );
        $this->assertStringContainsString( '<meta name="color-scheme" content="light" />', $html );
        $this->assertSame( (int)$row->publishedLayout()->attribute( 'id' ), $out['layout']['layout_id'] );
    }

    public function testButtonDividerAndSpacerInTheTextPart()
    {
        $edition = $this->newEdition();
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'button', array( 'text' => 'Read more', 'url' => 'https://example.org/article/1' ) );
        $this->addBlock( $row, 'divider' );
        $this->addBlock( $row, 'spacer', array( 'height' => '24' ) );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST after the spacer' ) );
        $this->publish( $row );
        $out = $this->editionOutput( $edition, 'company' );
        $text = $out['body']['text'];
        $this->assertMatchesRegularExpression( '#Read more: https://example\.org/article/1\n#', $text );
        $this->assertMatchesRegularExpression( '#\n-{20,}\n#', $text );
        $this->assertStringContainsString( 'NLTEST after the spacer', $text );
        $html = $out['body']['html'];
        $this->assertStringContainsString( 'href="https://example.org/article/1"', $html );
        $this->assertStringContainsString( 'height="24"', $html );
    }

    public function testTwoColumnsAndFreeHtml()
    {
        $edition = $this->newEdition();
        $row = $this->compose( $edition );
        $columns = $this->addBlock( $row, 'two_columns', array(), 'two_columns_50_50' );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST left' ), 'default', $columns, 'left' );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST right' ), 'default', $columns, 'right' );
        $html = $this->addBlock( $row, 'html', array( 'content' => '<p onclick="x()">NLTEST free</p><script>alert(1)</script>' ) );
        $this->publish( $row );
        $out = $this->editionOutput( $edition, 'shop' );
        $body = $out['body']['html'];
        $this->assertMatchesRegularExpression( '#<td class="cjwnl-col" width="264"[^>]*>.*NLTEST left.*</td>\s*<td class="cjwnl-col" width="264"[^>]*>.*NLTEST right#s', $body );
        $this->assertStringContainsString( 'NLTEST free', $body );
        $this->assertStringNotContainsString( '<script', strtolower( preg_replace( '#<head>.*</head>#s', '', $body ) ) );
        $this->assertStringNotContainsString( 'onclick', $body );
        $publishedHtmlId = null;
        foreach ( $out['layout']['blocks'] as $id => $block )
            if ( $block['definition_identifier'] === 'html' )
                $publishedHtmlId = $id;
        $this->assertSame( array( 'script', 'onclick' ), $out['layout']['removed'][$publishedHtmlId] );
        $this->assertNotNull( $html );
    }

    public function testPlaceholderInATextBlock()
    {
        $edition = $this->newEdition();
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'text', array( 'content' => 'Hello [[first_name]]' ) );
        $this->publish( $row );
        $user = $this->newSubscriber( 'layout' );
        $user->setAttribute( 'first_name', 'Ana' );
        $user->store();
        // a send of the edition with personal content, as the queue renders each mail of it
        $send = $this->editionContent( $edition )->createNewsletterSendObject( time() + 86400 );
        $send->setAttribute( 'personalize_content', 1 );
        $send->store();
        $mail = CjwNewsletterRendering::mailFor( $send, $user );
        $this->assertStringContainsString( 'Hello Ana', $mail['html'] );
        $this->assertStringContainsString( 'Hello Ana', $mail['text'] );
        $user->setAttribute( 'first_name', 'Ana & <b>' );
        $user->store();
        CjwNewsletterRendering::clearCache();
        $mail = CjwNewsletterRendering::mailFor( $send, $user );
        $this->assertStringContainsString( 'Hello Ana &amp; &lt;b&gt;', $mail['html'] );
        $this->assertStringContainsString( 'Hello Ana & <b>', $mail['text'] );
    }

    public function testTrackedLinkInAButton()
    {
        $edition = $this->newEdition();
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'button', array( 'text' => 'Go', 'url' => 'https://example.org/tracked-page' ) );
        $this->publish( $row );
        $out = $this->editionOutput( $edition );
        $state = array( 'rewritten' => 0, 'position' => 0, 'links' => array() );
        $tracked = CjwNewsletterTracking::rewriteHtml( $out['body']['html'], CjwNewsletterTracking::baseUrl( $out['ez_url'] ), 999999, $state );
        $this->assertStringNotContainsString( 'href="https://example.org/tracked-page"', $tracked, 'the button link is rewritten like any link' );
        $this->assertMatchesRegularExpression( '#href="[^"]*/newsletter/r/[^"]+"[^>]*>Go</a>#', $tracked );
        eZDB::instance()->query( 'DELETE FROM cjwnl_link WHERE edition_send_id = 999999' );
    }

    public function testChangedAfterSending()
    {
        $edition = $this->newEdition();
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST as sent' ) );
        $this->publish( $row );
        $send = $this->editionContent( $edition )->createNewsletterSendObject( time() + 86400 );
        $this->assertStringContainsString( 'NLTEST as sent', $send->attribute( 'output_xml' ) );
        $stored = $send->attribute( 'output_xml' );

        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST added later' ) );
        $this->publish( $row );
        $this->assertStringContainsString( 'NLTEST added later', $this->editionOutput( $edition )['body']['html'], 'a new output has the change' );
        $again = CjwNewsletterEditionSend::fetch( (int)$send->attribute( 'id' ) );
        $this->assertSame( $stored, $again->attribute( 'output_xml' ), 'the send keeps what it was made with' );
        $this->assertStringNotContainsString( 'NLTEST added later', $again->attribute( 'output_xml' ) );
    }

    public function testBlockWithoutMailRenderingIsLeftOut()
    {
        $edition = $this->newEdition();
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST shown' ) );
        $carousel = $this->addBlock( $row, 'carousel' );
        $this->publish( $row );
        $out = $this->editionOutput( $edition );
        $this->assertStringContainsString( 'NLTEST shown', $out['body']['html'] );
        $this->assertCount( 1, $out['layout']['left_out'] );
        $warnings = CjwNewsletterLayoutEditions::check( eZContentObject::fetch( (int)$edition->attribute( 'id' ) ), (int)$edition->attribute( 'current_version' ) );
        $codes = array_column( $warnings['warnings'], 'code' );
        $this->assertContains( 'left_out', $codes );
        $this->assertGreaterThan( 0, $carousel );
    }

    public function testEditionWithoutPublishedLayoutRendersAnEmptyFrame()
    {
        $edition = $this->newEdition();
        $this->compose( $edition );
        $out = $this->editionOutput( $edition );
        $this->assertFalse( $out['layout']['published'] );
        $this->assertStringContainsString( '[[unsubscribe_url]]', $out['body']['html'] );
    }

    public function testMailPreview()
    {
        $edition = $this->newEdition();
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST in the preview' ) );
        $this->publish( $row );
        $content = $this->editionContent( $edition );
        // what newsletter/preview shows: the mail in the chosen skin, its text part beside it
        $preview = CjwNewsletterEdition::getOutput( (int)$edition->attribute( 'id' ), (int)$content->attribute( 'contentobject_attribute_version' ),
            0, (string)$content->attribute( 'list_attribute_content' )->attribute( 'main_siteaccess' ), 'company', 0 );
        $this->assertSame( 'multipart/alternative', $preview['content_type'] );
        $this->assertStringContainsString( 'images/newsletter/skin/company/logo.png', $preview['body']['html'], 'the frame of company' );
        $this->assertStringContainsString( 'NLTEST in the preview', $preview['body']['html'] );
        $this->assertStringContainsString( 'NLTEST in the preview', $preview['body']['text'] );
    }

    public function testTestMailIsTheMailRendering()
    {
        $edition = $this->newEdition();
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTESTTESTMAILBLOCK' ) );
        $this->publish( $row );
        $to = $this->newEmail( 'layouttest' );
        $r = $this->runView( 'send', array( $edition->attribute( 'main_node_id' ) ), array( 'SendNewsletterTestButton' => '1', 'EmailReseiverTestInput' => $to ) );
        $this->assertSame( eZModule::STATUS_OK, $r['exit'] );
        $files = $this->outbox();
        $this->assertNotEmpty( $files, 'a test mail was written' );
        $text = $this->mailText( $files[0] );
        $this->assertStringContainsString( $to, $text );
        $this->assertSame( 2, substr_count( $text, 'NLTESTTESTMAILBLOCK' ), 'the block in the HTML and in the text part' );
        $this->assertStringNotContainsString( 'NLTEST article title', $text, 'not the classic body' );
    }
}
