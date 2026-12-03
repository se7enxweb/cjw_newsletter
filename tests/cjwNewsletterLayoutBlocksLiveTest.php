<?php
/**
 * The newsletter blocks of mail layouts against a live installation (admin siteaccess, the kernel's newsletter test
 * base, throwaway editions, layouts and subscribers; skipped without a site or without explayouts):
 *
 *  - the edition-articles block shows the articles taken from an article pool, in the order of the edition
 *  - a conditional container reaches only the subscribers who match, in the HTML and in the text part
 *  - the newsletter blocks are offered for mail layouts only, never for a page
 *  - an edition-articles block shows each language's articles in the output of that language, same arrangement
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutBlocksLiveTest.php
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
    class cjwNewsletterLayoutBlocksLiveTest extends PHPUnit\Framework\TestCase
    {
        public function testNeedsTheKernelsNewsletterTests()
        {
            $this->markTestSkipped( 'Kernel not available: tests/tests/extension/cjw_newsletter/cjwNewsletterTestCase.php is missing' );
        }
    }
    return;
}

require_once __DIR__ . '/fixtures/layout/cjwNewsletterLayoutLiveTestCase.php';

class cjwNewsletterLayoutBlocksLiveTest extends cjwNewsletterLayoutLiveTestCase
{
    /** @var array the rendering columns of the test list before the test */
    private $savedListRows = array();

    public function setUp(): void
    {
        parent::setUp();
        $this->savedListRows = eZDB::instance()->arrayQuery( 'SELECT contentobject_attribute_id, contentobject_attribute_version, language_array_string, personalize_content FROM cjwnl_list WHERE contentobject_id = ' . self::listObjectId() );
        CjwNewsletterRendering::clearCache();
    }

    public function tearDown(): void
    {
        if ( self::$bootError === null && $this->savedListRows )
        {
            $db = eZDB::instance();
            foreach ( $this->createdObjectIds as $id )
                foreach ( $db->arrayQuery( 'SELECT id FROM cjwnl_edition_send WHERE edition_contentobject_id = ' . (int)$id ) as $row )
                    $db->query( 'DELETE FROM cjwnl_edition_send_output WHERE edition_send_id = ' . (int)$row['id'] );
            foreach ( $this->savedListRows as $row )
                $db->query( "UPDATE cjwnl_list SET language_array_string = '" . $db->escapeString( $row['language_array_string'] ) . "', personalize_content = " . (int)$row['personalize_content']
                    . ' WHERE contentobject_attribute_id = ' . (int)$row['contentobject_attribute_id'] . ' AND contentobject_attribute_version = ' . (int)$row['contentobject_attribute_version'] );
            CjwNewsletterConditions::$active = false;
            CjwNewsletterRendering::clearCache();
        }
        parent::tearDown();
    }

    public function testArticlesFromAPool()
    {
        $edition = $this->newEdition( null, false );
        $source = $this->newEdition( null, false );
        $one = $this->newArticle( $source, 'NLTEST pool one' );
        $two = $this->newArticle( $source, 'NLTEST pool two' );
        $this->assertNotFalse( CjwNewsletterEditionBuilder::addArticle( $edition, $one->attribute( 'main_node' ), 1 ) );
        $this->assertNotFalse( CjwNewsletterEditionBuilder::addArticle( $edition, $two->attribute( 'main_node' ), 1 ) );
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'newsletter_articles', array(), 'list' );
        $this->publish( $row );
        $out = $this->editionOutput( $edition, 'company' );
        foreach ( array( 'html', 'text' ) as $part )
        {
            $first = strpos( $out['body'][$part], 'NLTEST pool one' );
            $second = strpos( $out['body'][$part], 'NLTEST pool two' );
            $this->assertNotFalse( $first, $part );
            $this->assertNotFalse( $second, $part );
            $this->assertLessThan( $second, $first, "$part: in the order of the edition" );
        }
    }

    public function testConditionalContainer()
    {
        $edition = $this->newEdition( null, false );
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST for everybody' ) );
        $condition = $this->addBlock( $row, 'newsletter_condition', array( 'field' => 'custom_1', 'value' => 'gold' ) );
        $this->addBlock( $row, 'image', array( 'image_url' => 'https://example.org/gold.png', 'alt' => 'NLTEST-GOLD image' ), 'default', $condition, 'main' );
        $this->publish( $row );

        $gold = $this->newSubscriber( 'gold' );
        $gold->setAttribute( 'custom_data_text_1', 'gold' );
        $gold->store();
        $plain = $this->newSubscriber( 'plain' );
        $send = $this->editionContent( $edition )->createNewsletterSendObject( time() + 86400 );
        $mailGold = CjwNewsletterRendering::mailFor( $send, $gold );
        $mailPlain = CjwNewsletterRendering::mailFor( $send, $plain );
        $this->assertStringContainsString( 'NLTEST-GOLD image', $mailGold['html'] );
        $this->assertStringContainsString( 'NLTEST-GOLD image', $mailGold['text'] );
        $this->assertStringNotContainsString( 'NLTEST-GOLD', $mailPlain['html'] . $mailPlain['text'] );
        $this->assertStringContainsString( 'NLTEST for everybody', $mailPlain['html'] );
        $this->assertStringNotContainsString( '[[cjwnl:', $mailGold['html'] . $mailGold['text'] . $mailPlain['html'] . $mailPlain['text'] );
    }

    public function testNotInWebLayouts()
    {
        foreach ( array( 'newsletter_articles', 'newsletter_interests', 'newsletter_condition' ) as $id )
        {
            $this->assertFalse( expLayoutsBlockHandlerFactory::allowedInGroup( $id, 'site' ), "$id is not offered for a page" );
            $this->assertTrue( expLayoutsBlockHandlerFactory::allowedInGroup( $id, 'mail' ), "$id is offered for mail" );
            $this->assertNotContains( $id, expLayoutsBlockHandlerFactory::blocksForGroup( 'site' ) );
            $this->assertContains( $id, expLayoutsBlockHandlerFactory::getMailBlocks() );
        }
        foreach ( array( 'carousel', 'video', 'map', 'tabs', 'accordion' ) as $id )
            $this->assertFalse( expLayoutsBlockHandlerFactory::allowedInGroup( $id, 'mail' ), "$id is not offered for mail" );
    }

    public function testTwoLanguages()
    {
        $main = CjwNewsletterRendering::mainLanguage( CjwNewsletterList::fetchByListObjectVersion( self::listObjectId(), 0 ) );
        CjwNewsletterTranslatableFields::apply();
        $edition = $this->newEdition( null, false );
        $article = $this->newArticle( $edition, 'NLTEST main language text' );
        // the other language: neither the main language of the list nor the language the objects were made in (the
        // administration's, which can differ from the list's main language on a new installation)
        $made = (string)$article->attribute( 'initial_language_code' );
        $other = null;
        foreach ( array( 'ger-DE', 'eng-GB', 'eng-US' ) as $locale )
            if ( $other === null && $locale !== $main && $locale !== $made && eZContentLanguage::fetchByLocale( $locale ) )
                $other = $locale;
        if ( $other === null )
            $this->markTestSkipped( 'The site has no third language' );
        eZDB::instance()->query( "UPDATE cjwnl_list SET language_array_string = ';" . $main . ';' . $other . ";' WHERE contentobject_id = " . self::listObjectId() );
        CjwNewsletterRendering::clearCache();

        $this->translate( $edition, $other, array( 'title' => 'NLTEST other edition', 'short_title' => 'NLTEST other' ) );
        $this->translate( $article, $other, array( 'title' => 'NLTEST other title', 'short_description' => '<?xml version="1.0" encoding="utf-8"?><section xmlns:image="http://ez.no/namespaces/ezpublish3/image/" xmlns:xhtml="http://ez.no/namespaces/ezpublish3/xhtml/" xmlns:custom="http://ez.no/namespaces/ezpublish3/custom/"><paragraph>NLTEST other language text</paragraph></section>' ) );
        $row = $this->compose( $edition );
        $this->addBlock( $row, 'text', array( 'content' => 'NLTEST shared block text' ) );
        $this->addBlock( $row, 'newsletter_articles', array(), 'list' );
        $this->publish( $row );

        $mainOut = $this->editionOutput( $edition, 'company' );
        $otherOut = $this->editionOutput( $edition, 'company', $other );
        $this->assertStringContainsString( 'NLTEST main language text', $mainOut['body']['html'] );
        $this->assertStringContainsString( 'NLTEST other language text', $otherOut['body']['html'] );
        $this->assertStringNotContainsString( 'NLTEST main language text', $otherOut['body']['html'] );
        foreach ( array( $mainOut, $otherOut ) as $out )
            $this->assertLessThan( strpos( $out['body']['html'], 'NLTEST', strpos( $out['body']['html'], 'NLTEST shared block text' ) + 10 ),
                                   strpos( $out['body']['html'], 'NLTEST shared block text' ), 'the same arrangement' );
        $check = CjwNewsletterLayoutEditions::check( eZContentObject::fetch( (int)$edition->attribute( 'id' ) ), (int)eZContentObject::fetch( (int)$edition->attribute( 'id' ) )->attribute( 'current_version' ) );
        $this->assertContains( 'shared_text', array_column( $check['warnings'], 'code' ), 'the check says that block text is shared' );
    }

    /** Publishes a translation of an object with the given texts. */
    private function translate( eZContentObject $object, $locale, array $texts )
    {
        $object = eZContentObject::fetch( (int)$object->attribute( 'id' ) );
        $version = $object->createNewVersionIn( $locale, $object->attribute( 'initial_language_code' ) );
        $map = array();
        foreach ( $version->contentObjectAttributes( $locale ) as $attribute )
            $map[$attribute->attribute( 'contentclass_attribute_identifier' )] = $attribute;
        foreach ( $texts as $identifier => $text )
        {
            $map[$identifier]->setAttribute( 'data_text', $text );
            $map[$identifier]->store();
        }
        eZOperationHandler::execute( 'content', 'publish', array( 'object_id' => $object->attribute( 'id' ), 'version' => $version->attribute( 'version' ) ) );
        eZContentObject::clearCache();
    }
}
