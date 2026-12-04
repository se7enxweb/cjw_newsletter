<?php
/**
 * The view newsletter/layout against a live installation (admin siteaccess, the kernel's newsletter test base,
 * throwaway editions and layouts; skipped without a site or without explayouts):
 *
 *  - "Compose with blocks" makes one mail layout for an edition and opens the layout editor on it (group mail, back
 *    to the edition); composing again opens the same layout
 *  - a user who may not edit the edition is refused and nothing is made
 *  - detaching makes the edition classic again before its first send, and is refused after it
 *  - the mail check page lists the warnings of the edition
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutViewLiveTest.php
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
    class cjwNewsletterLayoutViewLiveTest extends PHPUnit\Framework\TestCase
    {
        public function testNeedsTheKernelsNewsletterTests()
        {
            $this->markTestSkipped( 'Kernel not available: tests/tests/extension/cjw_newsletter/cjwNewsletterTestCase.php is missing' );
        }
    }
    return;
}

require_once __DIR__ . '/fixtures/layout/cjwNewsletterLayoutLiveTestCase.php';

class cjwNewsletterLayoutViewLiveTest extends cjwNewsletterLayoutLiveTestCase
{
    private function composeByView( eZContentObject $edition )
    {
        $this->layoutEditions[] = (int)$edition->attribute( 'id' );
        return $this->runView( 'layout', array( 'compose', (int)$edition->attribute( 'id' ) ), array( 'ComposeButton' => '1' ) );
    }

    public function testStartComposing()
    {
        $edition = $this->newEdition();
        $r = $this->composeByView( $edition );
        $row = CjwNewsletterEditionLayout::fetchByEdition( (int)$edition->attribute( 'id' ) );
        $this->assertInstanceOf( 'CjwNewsletterEditionLayout', $row, 'the edition is a layout edition' );
        $draft = $row->draftLayout();
        $this->assertNotFalse( $draft );
        $this->assertSame( 'cjwnl_edition_' . (int)$edition->attribute( 'id' ), $draft->attribute( 'identifier' ) );
        $this->assertSame( 'mail_1_column', $draft->attribute( 'layout_type' ) );
        $this->assertTrue( expLayoutsLayoutType::isMailType( $draft->attribute( 'layout_type' ) ) );
        $this->assertSame( (string)$edition->attribute( 'name' ), (string)$draft->attribute( 'name' ) );
        $this->assertSame( eZModule::STATUS_REDIRECT, $r['exit'] );
        $this->assertStringContainsString( 'explayouts_ui_api/app?group=mail&return_to=', $r['redirect'] );
        $this->assertStringContainsString( rawurlencode( '/content/view/full/' . (int)$edition->attribute( 'main_node_id' ) ), $r['redirect'] );
        $this->assertStringEndsWith( '#layout/' . (int)$draft->attribute( 'id' ), $r['redirect'] );
    }

    public function testOnlyOneLayout()
    {
        $edition = $this->newEdition();
        $this->composeByView( $edition );
        $first = CjwNewsletterEditionLayout::fetchByEdition( (int)$edition->attribute( 'id' ) )->editorLayoutId();
        $r = $this->composeByView( $edition );
        $this->assertStringEndsWith( '#layout/' . $first, $r['redirect'], 'the existing layout opens' );
        $count = eZDB::instance()->arrayQuery( "SELECT COUNT(*) AS c FROM explayouts_layout WHERE identifier LIKE 'cjwnl_edition_" . (int)$edition->attribute( 'id' ) . "%'" );
        $this->assertSame( 1, (int)$count[0]['c'], 'no second layout' );
        $open = $this->runView( 'layout', array( 'open', (int)$edition->attribute( 'id' ) ) );
        $this->assertStringEndsWith( '#layout/' . $first, $open['redirect'] );
    }

    public function testNoRightToEdit()
    {
        $edition = $this->newEdition();
        $this->loginAnonymous();
        $r = $this->composeByView( $edition );
        $this->loginAdmin();
        $this->assertFalse( $r['exit'] === eZModule::STATUS_REDIRECT && strpos( (string)$r['redirect'], 'explayouts_ui_api' ) !== false, 'the editor is not opened' );
        $this->assertNull( CjwNewsletterEditionLayout::fetchByEdition( (int)$edition->attribute( 'id' ) ), 'nothing was made' );
        $info = CjwNewsletterLayoutHooks::fetchEdition( (int)$edition->attribute( 'main_node_id' ) );
        $this->assertTrue( $info['result']['can_edit'], 'the administrator may' );
    }

    public function testComposeNeedsAPost()
    {
        $edition = $this->newEdition();
        $this->layoutEditions[] = (int)$edition->attribute( 'id' );
        $this->runView( 'layout', array( 'compose', (int)$edition->attribute( 'id' ) ) );
        $this->assertNull( CjwNewsletterEditionLayout::fetchByEdition( (int)$edition->attribute( 'id' ) ) );
    }

    public function testDetachBeforeSending()
    {
        $edition = $this->newEdition();
        $this->composeByView( $edition );
        $row = CjwNewsletterEditionLayout::fetchByEdition( (int)$edition->attribute( 'id' ) );
        $identifier = $row->layoutIdentifier();
        $r = $this->runView( 'layout', array( 'detach', (int)$edition->attribute( 'id' ) ), array( 'DetachButton' => '1' ) );
        $this->assertSame( eZModule::STATUS_REDIRECT, $r['exit'] );
        $this->assertNull( CjwNewsletterEditionLayout::fetchByEdition( (int)$edition->attribute( 'id' ) ), 'a classic edition again' );
        $this->assertNotFalse( expLayoutsLayout::fetchByIdentifier( $identifier, 1 ), 'the layout is kept' );
        $out = $this->editionOutput( $edition );
        $this->assertStringContainsString( 'NLTEST article title', $out['body']['html'], 'rendered by the skin again' );
    }

    public function testDetachAfterASendIsRefused()
    {
        $edition = $this->newEdition();
        $this->composeByView( $edition );
        $this->editionContent( $edition )->createNewsletterSendObject( time() + 86400 );
        $r = $this->runView( 'layout', array( 'detach', (int)$edition->attribute( 'id' ) ), array( 'DetachButton' => '1' ) );
        $this->assertInstanceOf( 'CjwNewsletterEditionLayout', CjwNewsletterEditionLayout::fetchByEdition( (int)$edition->attribute( 'id' ) ) );
        $this->assertSame( 'This edition was sent with its layout: a sent edition keeps its layout.', CjwNewsletterLayoutEditions::detach( (int)$edition->attribute( 'id' ) ) );
        $this->assertSame( eZModule::STATUS_REDIRECT, $r['exit'] );
    }

    public function testTheCheckPage()
    {
        $edition = $this->newEdition();
        $this->composeByView( $edition );
        $row = CjwNewsletterEditionLayout::fetchByEdition( (int)$edition->attribute( 'id' ) );
        $this->addBlock( $row, 'image', array( 'image_url' => 'https://example.org/a.png', 'alt' => '' ) );
        $this->publish( $row );
        $r = $this->runView( 'layout', array( 'check', (int)$edition->attribute( 'id' ) ) );
        $this->assertViewOk( $r );
        $this->assertStringContainsString( 'has no alternative text', $r['content'] );
        $this->assertStringContainsString( 'scales it', $r['content'] );
        $this->assertStringContainsString( 'explayouts_ui_api/app?group=mail', $r['content'], 'a link to the layout' );
    }

    public function testSendFormRefusesAnUnpublishedLayoutAndShowsTheDraftNote()
    {
        $edition = $this->newEdition();
        $this->composeByView( $edition );
        $version = eZContentObject::fetch( (int)$edition->attribute( 'id' ) )->currentVersion();
        $errors = CjwNewsletterLayoutHooks::sendFormValidate( eZHTTPTool::instance(), $version );
        $this->assertContains( 'The layout of this edition was never published. Publish it in the layout editor first.', $errors );

        $row = CjwNewsletterEditionLayout::fetchByEdition( (int)$edition->attribute( 'id' ) );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST published' ) );
        $this->publish( $row );
        $this->assertSame( array(), CjwNewsletterLayoutHooks::sendFormValidate( eZHTTPTool::instance(), $version ), 'warnings do not block' );
        sleep( 1 );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST draft only' ) );
        $draft = $row->draftLayout();
        $draft->setAttribute( 'modified', time() + 5 );
        $draft->store();
        $check = CjwNewsletterLayoutHooks::fetchCheck( (int)$edition->attribute( 'main_node_id' ) );
        $this->assertTrue( $check['result']['newer_draft'] );
        $tpl = eZTemplate::factory();
        $tpl->setVariable( 'node_id', (int)$edition->attribute( 'main_node_id' ) );
        $tpl->setVariable( 'object_version', $version );
        $html = $tpl->fetch( 'design:newsletter/layout/send_form_part.tpl' );
        $this->assertStringContainsString( 'The layout has changes that are not published', $html );
        $this->assertStringContainsString( 'newsletter/layout/open/' . (int)$edition->attribute( 'id' ), $html, 'a link to the layout' );
    }
}
