<?php
/**
 * The newsletter blocks of mail layouts (edition articles, articles for your interests, conditional container):
 * their parameters and values, and the condition markers the container writes around its blocks. Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutBlocksTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

if ( !interface_exists( 'expLayoutsBlockHandlerInterface' ) )
{
    interface expLayoutsBlockHandlerInterface
    {
        public function getParameters();
        public function getValues( $block );
    }
}
require_once dirname( __DIR__ ) . '/classes/rendering/cjwnewsletterconditions.php';
require_once dirname( __DIR__ ) . '/classes/rendering/cjwnewsletterinterestblock.php';
require_once dirname( __DIR__ ) . '/classes/layout/cjwnewsletterlayoutrenderer.php';
require_once dirname( __DIR__ ) . '/classes/layout/cjwnewsletterarticlesblockhandler.php';
require_once dirname( __DIR__ ) . '/classes/layout/cjwnewsletterinterestsblockhandler.php';
require_once dirname( __DIR__ ) . '/classes/layout/cjwnewsletterconditionblockhandler.php';

class cjwNewsletterLayoutBlocksTest extends TestCase
{
    protected function setUp(): void
    {
        CjwNewsletterConditions::$active = true;
        CjwNewsletterConditions::$stack = array();
    }

    protected function tearDown(): void
    {
        CjwNewsletterConditions::$active = false;
        CjwNewsletterConditions::$stack = array();
    }

    private static function block( $id, $definition, $parentId = 0, array $parameters = array(), array $values = array() )
    {
        return array( 'id' => $id, 'definition_identifier' => $definition, 'view_type' => 'default', 'parameters' => $parameters,
                      'values' => $values, 'parent_id' => $parentId, 'placeholder' => $parentId ? 'main' : '', 'children' => array() );
    }

    /** Renders a layout as the output command does, with the condition block writing its markers. */
    private static function render( array $blocks )
    {
        $handler = new CjwNewsletterConditionBlockHandler();
        return CjwNewsletterLayoutRenderer::render( array( 'zones' => array( array( 'identifier' => 'main', 'blocks' => $blocks ) ) ),
            function ( $definition ) { return array( 'html' => "html:$definition", 'text' => "text:$definition" ); },
            function ( $uri, array $block, array $children ) use ( $handler ) {
                $part = strpos( $uri, 'html:' ) === 0 ? 'html' : 'text';
                if ( $block['definition_identifier'] === 'newsletter_condition' )
                    return $handler->wrap( $block['values']['settings'], $children[$part] );
                return "[$part " . $block['id'] . ']';
            } );
    }

    public function testConditionWrapsChildren()
    {
        $settings = array( 'interest' => 'events' );
        $handler = new CjwNewsletterConditionBlockHandler();
        $values = $handler->getValues( self::block( 1, 'newsletter_condition', 0, $settings ) );
        $this->assertSame( array( 'interest' => 'events' ), $values['settings'] );
        $this->assertSame( 'interest events', $values['description'] );

        $result = self::render( array( self::block( 1, 'newsletter_condition', 0, array(), $values ), self::block( 2, 'image', 1 ) ) );
        foreach ( array( 'html', 'text' ) as $part )
        {
            $this->assertMatchesRegularExpression( '#^\[\[cjwnl:if:([a-z0-9]+):[A-Za-z0-9_-]+\]\]\[' . $part . ' 2\]\[\[cjwnl:endif:\1\]\]$#', $result[$part], $part );
        }
        $this->assertSame( array(), CjwNewsletterConditions::$stack );
    }

    public function testNestedConditionsBalance()
    {
        $outer = array( 'settings' => array( 'language' => 'ger-DE' ), 'description' => '' );
        $inner = array( 'settings' => array( 'interest' => 'events' ), 'description' => '' );
        $result = self::render( array( self::block( 1, 'newsletter_condition', 0, array(), $outer ),
                                       self::block( 2, 'newsletter_condition', 1, array(), $inner ),
                                       self::block( 3, 'text', 2 ) ) );
        preg_match_all( '#\[\[cjwnl:(if|endif):([a-z0-9]+)#', $result['html'], $m, PREG_SET_ORDER );
        $this->assertCount( 4, $m );
        $this->assertSame( array( 'if', 'if', 'endif', 'endif' ), array_column( $m, 1 ) );
        $this->assertSame( $m[1][2], $m[2][2], 'the inner condition is closed first' );
        $this->assertSame( $m[0][2], $m[3][2] );
        $this->assertNotSame( $m[0][2], $m[1][2] );
        $this->assertSame( array(), CjwNewsletterConditions::$stack );
    }

    public function testConditionParametersAreThoseOfTheRichTextTag()
    {
        $handler = new CjwNewsletterConditionBlockHandler();
        $parameters = $handler->getParameters();
        foreach ( array( 'field', 'operator', 'value', 'list', 'language', 'interest', 'negate' ) as $name )
            $this->assertArrayHasKey( $name, $parameters );
        $this->assertSame( array_merge( array( '' ), CjwNewsletterConditions::fields() ), array_keys( $parameters['field']['options'] ) );
        $this->assertSame( array_merge( array( '' ), CjwNewsletterConditions::operators() ), array_keys( $parameters['operator']['options'] ) );
        // unknown keys and fields are dropped as in the tag
        $values = $handler->getValues( self::block( 1, 'newsletter_condition', 0, array( 'field' => 'password', 'value' => 'x', 'other' => 'y' ) ) );
        $this->assertSame( array( 'value' => 'x' ), $values['settings'] );
    }

    public function testInterestsMarker()
    {
        $handler = new CjwNewsletterInterestsBlockHandler();
        $values = $handler->getValues( self::block( 1, 'newsletter_interests', 0, array( 'limit' => '3', 'heading' => 'For you' ) ) );
        $this->assertSame( 3, $values['limit'] );
        $this->assertSame( 'For you', $values['heading'] );
        $marker = CjwNewsletterInterestsBlockHandler::marker( $values, '#b3261e' );
        $this->assertMatchesRegularExpression( CjwNewsletterInterestBlock::PATTERN, $marker );
        preg_match( CjwNewsletterInterestBlock::PATTERN, $marker, $m );
        $this->assertSame( '3', $m[1] );
        $this->assertSame( array( 'h' => 'For you', 'a' => '#b3261e' ), json_decode( base64_decode( strtr( $m[2], '-_', '+/' ) ), true ) );
        $this->assertSame( 0, $handler->getValues( self::block( 1, 'newsletter_interests', 0, array( 'limit' => 'x' ) ) )['limit'] );
        $this->assertSame( 20, $handler->getValues( self::block( 1, 'newsletter_interests', 0, array( 'limit' => '99' ) ) )['limit'] );
    }

    public function testArticlesOrderedByPriority()
    {
        $children = array( array( 'node_id' => 31, 'priority' => 2 ), array( 'node_id' => 30, 'priority' => 1 ),
                           array( 'node_id' => 33, 'priority' => 1 ), array( 'node_id' => 29, 'priority' => 5 ) );
        $this->assertSame( array( 30, 33, 31, 29 ), CjwNewsletterArticlesBlockHandler::orderByPriority( $children ) );
        $this->assertSame( array( 30, 33 ), CjwNewsletterArticlesBlockHandler::orderByPriority( $children, 2 ) );
    }

    public function testArticlesBlockWithoutAnEdition()
    {
        CjwNewsletterArticlesBlockHandler::$editionNodeId = 0;
        $handler = new CjwNewsletterArticlesBlockHandler();
        $this->assertSame( array( 'node_ids' => array(), 'limit' => 0, 'show_intro' => true ), $handler->getValues( self::block( 1, 'newsletter_articles' ) ) );
        $this->assertArrayHasKey( 'limit', $handler->getParameters() );
    }
}
