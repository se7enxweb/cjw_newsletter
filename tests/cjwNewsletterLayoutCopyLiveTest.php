<?php
/**
 * Copies and removal of layout editions against a live installation (admin siteaccess, the kernel's newsletter test
 * base, throwaway editions and layouts; skipped without a site or without explayouts):
 *
 *  - a copy of a template edition (recurring sends, "new articles") gets a layout of its own, published, made from
 *    the published state of the template's layout (also when the template has a newer draft)
 *  - changing the copy's layout leaves the template's layout as it is
 *  - removing an edition removes its row and its layout
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutCopyLiveTest.php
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
    class cjwNewsletterLayoutCopyLiveTest extends PHPUnit\Framework\TestCase
    {
        public function testNeedsTheKernelsNewsletterTests()
        {
            $this->markTestSkipped( 'Kernel not available: tests/tests/extension/cjw_newsletter/cjwNewsletterTestCase.php is missing' );
        }
    }
    return;
}

require_once __DIR__ . '/fixtures/layout/cjwNewsletterLayoutLiveTestCase.php';

class cjwNewsletterLayoutCopyLiveTest extends cjwNewsletterLayoutLiveTestCase
{
    private function copyOf( eZContentObject $template )
    {
        $copy = CjwNewsletterEditionBuilder::copyEdition( eZContentObject::fetch( (int)$template->attribute( 'id' ) ), self::listObjectId(), 'NLTEST copy' );
        $this->assertInstanceOf( 'eZContentObject', $copy );
        $this->createdObjectIds[] = (int)$copy->attribute( 'id' );
        $this->layoutEditions[] = (int)$copy->attribute( 'id' );
        return $copy;
    }

    private static function blockTexts( expLayoutsLayout $layout )
    {
        $texts = array();
        foreach ( expLayoutsZone::fetchByLayout( (int)$layout->attribute( 'id' ), (int)$layout->attribute( 'status' ) ) as $zone )
            foreach ( expLayoutsBlock::fetchByZone( (int)$zone->attribute( 'id' ), (int)$layout->attribute( 'status' ) ) as $block )
                $texts[] = $block->attribute( 'definition_identifier' ) . ':' . (string)expLayoutsBlock::fetch( (int)$block->attribute( 'id' ) )->parameters()['content'];
        return $texts;
    }

    public function testRecurringSendFromATemplate()
    {
        $template = $this->newEdition( null, false );
        $row = $this->compose( $template );
        $columns = $this->addBlock( $row, 'two_columns', array(), 'two_columns_50_50' );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST template left' ), 'default', $columns, 'left' );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST template text' ) );
        $this->publish( $row );
        // a newer draft of the template is not what a copy gets
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST unpublished draft' ) );

        $copy = $this->copyOf( $template );
        $copyRow = CjwNewsletterEditionLayout::fetchByEdition( (int)$copy->attribute( 'id' ) );
        $this->assertInstanceOf( 'CjwNewsletterEditionLayout', $copyRow );
        $published = $copyRow->publishedLayout();
        $this->assertNotFalse( $published, 'the copy is published' );
        $this->assertSame( 'cjwnl_edition_' . (int)$copy->attribute( 'id' ), $published->attribute( 'identifier' ) );
        $this->assertNotSame( (int)$row->publishedLayout()->attribute( 'id' ), (int)$published->attribute( 'id' ) );
        $this->assertFalse( $copyRow->draftLayout(), 'no draft is left over' );
        $out = $this->editionOutput( $copy );
        $this->assertStringContainsString( 'NLTEST template left', $out['body']['html'], 'the column block came along with its child' );
        $this->assertStringContainsString( 'NLTEST template text', $out['body']['html'] );
        $this->assertStringNotContainsString( 'NLTEST unpublished draft', $out['body']['html'] );
    }

    public function testEditingTheCopy()
    {
        $template = $this->newEdition( null, false );
        $row = $this->compose( $template );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST template text' ) );
        $this->publish( $row );
        $before = self::blockTexts( $row->publishedLayout() );

        $copy = $this->copyOf( $template );
        $copyRow = CjwNewsletterEditionLayout::fetchByEdition( (int)$copy->attribute( 'id' ) );
        $this->addBlock( $copyRow, 'text', array( 'content' => 'NLTEST only in the copy' ) );
        $this->publish( $copyRow );
        $this->assertContains( 'text:NLTEST only in the copy', self::blockTexts( $copyRow->publishedLayout() ) );
        $this->assertSame( $before, self::blockTexts( $row->publishedLayout() ), 'the template is unchanged' );
    }

    public function testCopyOfAClassicTemplateHasNoLayout()
    {
        $template = $this->newEdition( null, false );
        $copy = $this->copyOf( $template );
        $this->assertNull( CjwNewsletterEditionLayout::fetchByEdition( (int)$copy->attribute( 'id' ) ) );
    }

    public function testRemovingTheEditionRemovesItsLayout()
    {
        $edition = $this->newEdition( null, false );
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST to be removed' ) );
        $this->publish( $row );
        $identifier = $row->layoutIdentifier();
        $objectId = (int)$edition->attribute( 'id' );

        eZContentObjectOperations::remove( $objectId );
        $this->assertNull( CjwNewsletterEditionLayout::fetchByEdition( $objectId ) );
        $this->assertFalse( expLayoutsLayout::fetchByIdentifier( $identifier, 1 ) );
        $this->assertFalse( expLayoutsLayout::fetchByIdentifier( $identifier, 2 ) );
    }
}
