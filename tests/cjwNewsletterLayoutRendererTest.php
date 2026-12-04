<?php
/**
 * The mail renderer of a layout edition over a prepared layout (the array expLayoutsRenderer::prepareLayout() gives),
 * with a recording template callback. Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutRendererTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/layout/cjwnewsletterlayoutrenderer.php';

class cjwNewsletterLayoutRendererTest extends TestCase
{
    private $fetched = array();

    private static function block( $id, $definition, $parentId = 0, $placeholder = '', array $values = array() )
    {
        return array( 'id' => $id, 'definition_identifier' => $definition, 'view_type' => 'default', 'parameters' => array(),
                      'values' => $values, 'parent_id' => $parentId, 'placeholder' => $placeholder, 'children' => array() );
    }

    private static function layout()
    {
        return array( 'id' => 3, 'identifier' => 'cjwnl_edition_7', 'layout_type' => 'mail_header_main_footer', 'zones' => array(
            array( 'id' => 1, 'identifier' => 'header', 'blocks' => array( self::block( 1, 'title' ) ) ),
            array( 'id' => 2, 'identifier' => 'main', 'blocks' => array(
                self::block( 2, 'text' ),
                self::block( 3, 'two_columns' ),
                self::block( 4, 'text', 3, 'left' ),
                self::block( 5, 'text', 3, 'right' ),
                self::block( 6, 'divider' ),
            ) ),
        ) );
    }

    private function templates( array $without = array() )
    {
        return function ( $definition ) use ( $without ) {
            if ( in_array( $definition, $without, true ) || $definition === 'carousel_gone' )
                return false;
            return array( 'html' => "html:$definition", 'text' => "text:$definition" );
        };
    }

    private function fetch()
    {
        return function ( $uri, array $block, array $children ) {
            $this->fetched[] = array( $uri, $block['id'], $children );
            $inner = '';
            if ( isset( $children['placeholders'] ) )
                foreach ( $children['placeholders'] as $name => $part )
                    $inner .= '[' . $name . ':' . ( strpos( $uri, 'html:' ) === 0 ? $part['html'] : $part['text'] ) . ']';
            return '<' . $uri . '#' . $block['id'] . $inner . '>';
        };
    }

    public function testZonesAndBlocksInOrder()
    {
        $result = CjwNewsletterLayoutRenderer::render( self::layout(), $this->templates(), $this->fetch() );
        $order = array();
        foreach ( $this->fetched as $f )
            if ( strpos( $f[0], 'html:' ) === 0 )
                $order[] = $f[1];
        // children are rendered before their container, which receives them
        $this->assertSame( array( 1, 2, 4, 5, 3, 6 ), $order );
        $this->assertSame( '<html:title#1><html:text#2><html:two_columns#3[left:<html:text#4>][right:<html:text#5>]><html:divider#6>', $result['html'] );
        $this->assertStringStartsWith( '<text:title#1>', $result['text'] );
        $this->assertSame( array(), $result['left_out'] );
    }

    public function testChildrenRenderedInsideContainer()
    {
        CjwNewsletterLayoutRenderer::render( self::layout(), $this->templates(), $this->fetch() );
        foreach ( $this->fetched as $f )
        {
            if ( $f[0] === 'html:two_columns' )
            {
                $this->assertSame( '<html:text#4>', $f[2]['placeholders']['left']['html'] );
                $this->assertSame( '<text:text#5>', $f[2]['placeholders']['right']['text'] );
                $this->assertSame( '<html:text#4><html:text#5>', $f[2]['html'] );
                return;
            }
        }
        $this->fail( 'two_columns was not fetched' );
    }

    public function testBlockWithoutMailTemplatesIsLeftOut()
    {
        $layout = self::layout();
        $layout['zones'][1]['blocks'][] = self::block( 7, 'carousel' );
        $result = CjwNewsletterLayoutRenderer::render( $layout, $this->templates( array( 'carousel' ) ), $this->fetch() );
        $this->assertSame( array( 7 ), $result['left_out'] );
        foreach ( $this->fetched as $f )
            $this->assertNotSame( 7, $f[1], 'a left-out block is never fetched' );
        $this->assertStringNotContainsString( 'carousel', $result['html'] . $result['text'] );
    }

    public function testUnknownDefinitionIsLeftOut()
    {
        $layout = self::layout();
        $layout['zones'][1]['blocks'][] = self::block( 8, 'carousel_gone' );
        $layout['zones'][1]['blocks'][] = self::block( 9, 'text', 8, 'main' );
        $result = CjwNewsletterLayoutRenderer::render( $layout, $this->templates(), $this->fetch() );
        $this->assertSame( array( 8 ), $result['left_out'] );
        foreach ( $this->fetched as $f )
            $this->assertNotContains( $f[1], array( 8, 9 ), 'the children of a left-out container are not shown either' );
    }

    public function testRenderedBlocksAreListedForTheCheck()
    {
        $result = CjwNewsletterLayoutRenderer::render( self::layout(), $this->templates(), $this->fetch() );
        $this->assertSame( array( 1, 2, 4, 5, 3, 6 ), array_keys( $result['blocks'] ) );
        $this->assertSame( 'text', $result['blocks'][4]['definition_identifier'] );
        $this->assertSame( '<html:text#4>', $result['blocks'][4]['html'] );
    }

    public function testEmptyOrBrokenLayout()
    {
        $this->assertSame( array( 'html' => '', 'text' => '', 'left_out' => array(), 'blocks' => array() ),
                           CjwNewsletterLayoutRenderer::render( array(), $this->templates(), $this->fetch() ) );
        $layout = array( 'zones' => array( array( 'identifier' => 'main', 'blocks' => array( 'x', array( 'id' => 0 ) ) ) ) );
        $result = CjwNewsletterLayoutRenderer::render( $layout, $this->templates(), $this->fetch() );
        $this->assertSame( '', $result['html'] );
    }

    public function testWidthsFollowTheColumns()
    {
        $layout = self::layout();
        $layout['zones'][1]['blocks'][1]['view_type'] = 'two_columns_33_66';
        $layout['zones'][1]['blocks'][] = self::block( 10, 'column', 3, 'right' );
        $layout['zones'][1]['blocks'][] = self::block( 11, 'image', 10, 'main' );
        $widths = array();
        CjwNewsletterLayoutRenderer::render( $layout, $this->templates(), function ( $uri, array $block, array $children ) use ( &$widths ) {
            $widths[$block['id']] = array( $block['mail_width'], $block['mail_nested'] );
            return '';
        }, 600 );
        // 600 less the side padding of a top block (2 x 24) is 552; columns split 552 less the 24 between them
        $this->assertSame( array( 552, false ), $widths[2] );
        $this->assertSame( array( 552, false ), $widths[3] );
        $this->assertSame( array( 176, true ), $widths[4] );
        $this->assertSame( array( 352, true ), $widths[5] );
        $this->assertSame( array( 352, true ), $widths[10] );
        $this->assertSame( array( 352, true ), $widths[11] );
        $this->assertSame( array( 264, 264 ), CjwNewsletterLayoutRenderer::columnWidths( 'two_columns_50_50', 552 ) );
        $this->assertSame( array( 352, 176 ), CjwNewsletterLayoutRenderer::columnWidths( 'two_columns_66_33', 552 ) );
        $this->assertSame( array( 264, 264 ), CjwNewsletterLayoutRenderer::columnWidths( 'default', 552 ) );
    }

    public function testCycleInParentsDoesNotLoop()
    {
        $layout = array( 'zones' => array( array( 'identifier' => 'main', 'blocks' => array(
            self::block( 1, 'column', 2, 'main' ), self::block( 2, 'column', 1, 'main' ) ) ) ) );
        $result = CjwNewsletterLayoutRenderer::render( $layout, $this->templates(), $this->fetch() );
        $this->assertSame( '', $result['html'], 'blocks whose parents form a cycle have no top and are not shown' );
    }
}
