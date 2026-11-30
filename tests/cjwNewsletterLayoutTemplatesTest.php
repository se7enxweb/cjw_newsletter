<?php
/**
 * The mail templates of the layout blocks, read as files: every block cjw_newsletter offers for mail layouts
 * ([MailBlockSettings] of its settings/explayouts.ini.append.php) has an HTML and a text template, and the HTML
 * templates carry nothing a mail program cannot show (no script, no style element, no classes but the one the
 * column media query needs, no external style sheet, no flex or grid, images with width and alt). Kernel-free:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterLayoutTemplatesTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

class cjwNewsletterLayoutTemplatesTest extends TestCase
{
    private static function ext()
    {
        return dirname( __DIR__ );
    }

    /** @return array group => name => value|string[] of an INI file of the extension (eZINI syntax, enough for these keys) */
    private static function ini( $file )
    {
        $out = array();
        $group = null;
        foreach ( file( self::ext() . '/settings/' . $file ) as $line )
        {
            $line = trim( $line );
            if ( $line === '' || $line[0] === '#' || strpos( $line, '<?php' ) === 0 || strpos( $line, '*/' ) === 0 || strpos( $line, '/*' ) === 0 )
                continue;
            if ( preg_match( '/^\[(.+)\]$/', $line, $m ) )
            {
                $group = $m[1];
                continue;
            }
            if ( $group === null || !preg_match( '/^([A-Za-z0-9_]+)(\[\])?=(.*)$/', $line, $m ) )
                continue;
            if ( $m[2] === '[]' )
            {
                if ( $m[3] !== '' )
                    $out[$group][$m[1]][] = $m[3];
                else
                    $out[$group][$m[1]] = array();
            }
            else
                $out[$group][$m[1]] = $m[3];
        }
        return $out;
    }

    private static function template( $uri )
    {
        return self::ext() . '/design/standard/templates/' . substr( $uri, strlen( 'design:' ) );
    }

    public static function mailBlocks()
    {
        $ini = self::ini( 'explayouts.ini.append.php' );
        $out = array();
        foreach ( $ini['MailBlockSettings']['AvailableBlocks'] as $id )
            $out[$id] = array( $id );
        return $out;
    }

    public function testTheCoreAndNewsletterBlocksAreOffered()
    {
        $offered = array_keys( self::mailBlocks() );
        foreach ( array( 'title', 'text', 'rich_text', 'html', 'image', 'button', 'spacer', 'divider', 'card', 'quote', 'list',
                         'single', 'column', 'two_columns' ) as $id )
            $this->assertContains( $id, $offered );
        foreach ( array( 'carousel', 'slider', 'tabs', 'accordion', 'map', 'video', 'gallery' ) as $id )
            $this->assertNotContains( $id, $offered, "$id has no mail rendering" );
    }

    public function testTheMailLayoutTypes()
    {
        $ini = self::ini( 'explayouts.ini.append.php' );
        $this->assertSame( 'mail', $ini['LayoutType_mail_1_column']['Group'] );
        $this->assertSame( array( 'main' ), $ini['LayoutType_mail_1_column']['Zones'] );
        $this->assertSame( 'mail', $ini['LayoutType_mail_header_main_footer']['Group'] );
        $this->assertSame( array( 'header', 'main', 'footer' ), $ini['LayoutType_mail_header_main_footer']['Zones'] );
    }

    /**
     * @dataProvider mailBlocks
     */
    #[\PHPUnit\Framework\Attributes\DataProvider( 'mailBlocks' )]
    public function testEveryMailBlockHasBothTemplates( $id )
    {
        $ini = self::ini( 'explayouts.ini.append.php' );
        $this->assertArrayHasKey( "MailBlock_$id", $ini );
        $this->assertSame( "design:newsletter/layout/block/$id.tpl", $ini["MailBlock_$id"]['HtmlTemplate'] );
        $this->assertSame( "design:newsletter/layout/block_text/$id.tpl", $ini["MailBlock_$id"]['TextTemplate'] );
        $this->assertFileExists( self::template( $ini["MailBlock_$id"]['HtmlTemplate'] ) );
        $this->assertFileExists( self::template( $ini["MailBlock_$id"]['TextTemplate'] ) );
    }

    public function testNoUnsafeMarkup()
    {
        $files = glob( self::ext() . '/design/standard/templates/newsletter/layout/block/*.tpl' );
        $this->assertGreaterThan( 10, count( $files ) );
        foreach ( $files as $file )
        {
            // template comments say what the template does; only the markup counts
            $tpl = preg_replace( '#\{\*.*?\*\}#s', '', file_get_contents( $file ) );
            $name = basename( $file );
            foreach ( array( '<script', '<style', '<link', '<iframe', '<form', '<video', '<audio', '<object', '<embed' ) as $bad )
                $this->assertStringNotContainsStringIgnoringCase( $bad, $tpl, "$name: $bad" );
            $this->assertDoesNotMatchRegularExpression( '/display\s*:\s*(flex|grid|inline-flex|inline-grid)/i', $tpl, "$name: flex or grid" );
            $this->assertDoesNotMatchRegularExpression( '/\son[a-z]+\s*=/i', $tpl, "$name: event attribute" );
            // the only class is the one the media query of the skin frames stacks columns with
            preg_match_all( '/\sclass\s*=\s*"([^"]*)"/i', $tpl, $m );
            foreach ( $m[1] as $class )
                $this->assertSame( 'cjwnl-col', $class, "$name: class" );
            preg_match_all( '/<img\b[^>]*>/i', $tpl, $m );
            foreach ( $m[0] as $img )
            {
                $this->assertMatchesRegularExpression( '/\swidth\s*=/', $img, "$name: image width" );
                $this->assertMatchesRegularExpression( '/\salt\s*=/', $img, "$name: image alt" );
            }
        }
    }

    public function testTwoColumnsIsATable()
    {
        $tpl = file_get_contents( self::ext() . '/design/standard/templates/newsletter/layout/block/two_columns.tpl' );
        $this->assertStringContainsString( '<table', $tpl );
        $this->assertMatchesRegularExpression( '/<td[^>]*\swidth="\{/', $tpl, 'cells with an inline width' );
        $this->assertStringContainsString( 'placeholders.left', $tpl );
        $this->assertStringContainsString( 'placeholders.right', $tpl );
    }

    public function testTextTemplatesWriteNoMarkup()
    {
        foreach ( glob( self::ext() . '/design/standard/templates/newsletter/layout/block_text/*.tpl' ) as $file )
        {
            $tpl = preg_replace( '#\{\*.*?\*\}#s', '', file_get_contents( $file ) );
            $this->assertDoesNotMatchRegularExpression( '#<(p|div|table|td|tr|a|img|span|br|h[1-6])\b#i', $tpl, basename( $file ) );
        }
    }
}
