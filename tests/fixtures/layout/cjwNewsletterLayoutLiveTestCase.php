<?php
/**
 * The base of the live tests of layout editions: the kernel's newsletter test base (admin siteaccess, throwaway
 * editions of the test list) plus helpers that compose an edition, put blocks into its layout, publish it and render
 * it through the output command. Every layout a test makes is removed with the edition's row in tearDown. A test is
 * skipped where explayouts with mail layouts is not active.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

abstract class cjwNewsletterLayoutLiveTestCase extends cjwNewsletterTestCase
{
    /** @var int[] edition objects whose layout this test made */
    protected $layoutEditions = array();

    public function setUp(): void
    {
        parent::setUp();
        if ( !class_exists( 'CjwNewsletterLayoutOutput' ) || !CjwNewsletterLayoutOutput::available() )
            $this->markTestSkipped( 'explayouts with mail layouts is not active' );
        if ( !expLayoutsLayoutType::isMailType( 'mail_1_column' ) )
            $this->markTestSkipped( 'the mail layout types of cjw_newsletter are not in the settings' );
    }

    public function tearDown(): void
    {
        if ( class_exists( 'CjwNewsletterEditionLayout' ) && class_exists( 'expLayoutsLayout' ) )
        {
            $service = new expLayoutsCoreLayoutService();
            foreach ( array_unique( $this->layoutEditions ) as $objectId )
            {
                foreach ( array( 'cjwnl_edition_' . (int)$objectId, 'cjwnl_edition_' . (int)$objectId . '_2' ) as $identifier )
                {
                    foreach ( array( 1, 2 ) as $status )
                    {
                        $layout = expLayoutsLayout::fetchByIdentifier( $identifier, $status );
                        if ( $layout )
                            $service->delete( (int)$layout->attribute( 'id' ) );
                    }
                }
                CjwNewsletterEditionLayout::removeByEdition( (int)$objectId );
            }
        }
        $this->layoutEditions = array();
        parent::tearDown();
    }

    /** @return CjwNewsletterEditionLayout the edition composed with blocks (its layout is a draft) */
    protected function compose( eZContentObject $edition )
    {
        $row = CjwNewsletterLayoutEditions::compose( $edition, (int)eZUser::currentUserID() );
        $this->assertInstanceOf( 'CjwNewsletterEditionLayout', $row );
        $this->layoutEditions[] = (int)$edition->attribute( 'id' );
        return $row;
    }

    /** @return expLayoutsLayout the draft of the edition's layout, made from the published state when it has none */
    protected function draft( CjwNewsletterEditionLayout $row )
    {
        $draft = $row->draftLayout();
        if ( !$draft )
        {
            $service = new expLayoutsCoreLayoutService();
            $draft = $service->createDraft( (int)$row->publishedLayout()->attribute( 'id' ) );
        }
        $this->assertNotFalse( $draft );
        return $draft;
    }

    /**
     * Adds a block to the draft of the edition's layout, after the blocks the zone has.
     *
     * @return int the block id
     */
    protected function addBlock( CjwNewsletterEditionLayout $row, $definition, array $parameters = array(), $viewType = 'default', $parentId = 0, $placeholder = '', $zone = 'main' )
    {
        $draft = $this->draft( $row );
        $zoneObject = null;
        foreach ( expLayoutsZone::fetchByLayout( (int)$draft->attribute( 'id' ), 1 ) as $z )
            if ( $z->attribute( 'identifier' ) === $zone )
                $zoneObject = $z;
        $this->assertNotNull( $zoneObject, "zone $zone" );
        $block = expLayoutsBlock::create( (int)$zoneObject->attribute( 'id' ), (int)$draft->attribute( 'id' ), $definition, $definition );
        $block->setAttribute( 'view_type', $viewType );
        $block->setAttribute( 'position', count( expLayoutsBlock::fetchByZone( (int)$zoneObject->attribute( 'id' ), 1 ) ) );
        if ( $parentId > 0 )
        {
            $block->setAttribute( 'parent_id', (int)$parentId );
            $block->setAttribute( 'placeholder', (string)$placeholder );
        }
        $block->store();
        foreach ( $parameters as $name => $value )
            expLayoutsBlockParameter::set( (int)$block->attribute( 'id' ), $name, $value );
        return (int)$block->attribute( 'id' );
    }

    /** Publishes the draft of the edition's layout. */
    protected function publish( CjwNewsletterEditionLayout $row )
    {
        $service = new expLayoutsCoreLayoutService();
        $this->assertNotFalse( $service->publish( (int)$row->draftLayout()->attribute( 'id' ) ) );
        $this->assertTrue( $row->isPublished() );
    }

    /**
     * The output of the edition as the output command makes it (no subscriber: every conditional part kept).
     *
     * @return array the output array of the command (subject, body html/text, layout ...)
     */
    protected function editionOutput( eZContentObject $edition, $skin = 'news', $language = '' )
    {
        $content = $this->editionContent( $edition );
        $list = $content->attribute( 'list_attribute_content' );
        $result = CjwNewsletterEdition::getOutputRaw( (int)$edition->attribute( 'id' ), (int)$content->attribute( 'contentobject_attribute_version' ),
            0, (string)$list->attribute( 'main_siteaccess' ), $skin, 0, $language );
        $this->assertTrue( empty( $result['error'] ), 'the output command ran' );
        return $result;
    }
}
