<?php
/**
 * Mails of the newsletter reach zetacomponents/mail only without line breaks in addresses, names, the subject and
 * headers, and SMTP gets CRLF line breaks, so a line starting with "." is escaped. Needs the kernel (eZINI) and
 * zetacomponents/mail, no database:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterMailSafetyTest.php
 *
 *  MS-01 - isValidAddress() refuses an address with a trailing newline, which zetacomponents' ezcMailTools::validateEmailAddress()
 *          accepts (expcomponents' refuses it as well)
 *  MS-02 - secureMail() takes CR/LF out of names, subject and header values
 *  MS-03 - secureMail() refuses a mail with a line break in an address (MAIL FROM / RCPT TO)
 *  MS-04 - sent over SMTP with HeaderLineEnding LF, a body line starting with "." is escaped and the line break is
 *          put back afterwards
 *  MS-05 - isValidAddress() refuses a quoted local part with angle brackets, a backslash or a space
 *  MS-06 - secureMail() refuses a body part whose file name, Content-ID, content type or Content-Disposition
 *          parameter carries a line break or a quote, and lets a clean inline image through
 *  MS-07 - secureMail() takes line breaks out of the headers of a body part
 *  MS-08 - the bounce parser parses nothing when its temporary directory is not writable
 *  MS-09 - a mail without HTML and text is a failed send with a reason, not an exception of zetacomponents/mail
 *  MS-10 - a send knows whether its edition rendered anything (the send form refuses a send without content)
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/cjwnewslettertransport.php';
require_once dirname( __DIR__ ) . '/classes/cjwnewsletterlog.php';

class cjwNewsletterMailSafetyTest extends TestCase
{
    private static function mail(): ezcMail
    {
        $mail = new ezcMail();
        $mail->from = new ezcMailAddress( 'news@example.com', 'News' );
        $mail->addTo( new ezcMailAddress( 'reader@example.com', 'Reader' ) );
        $mail->subject = 'Hello';
        $mail->body = new ezcMailText( "Line one\n.\nLine three\n" );
        return $mail;
    }

    /** MS-01 */
    public function testAnAddressWithALineBreakIsNotValid()
    {
        // the gap this closes: zetacomponents/mail accepts the trailing newline; expcomponents' mail refuses it too.
        // Either way the newsletter refuses it itself, so it does not depend on which mail component is installed.
        $this->assertFalse( CjwNewsletterTransport::isValidAddress( "reader@example.com\n" ) );
        $this->assertFalse( CjwNewsletterTransport::isValidAddress( "reader@example.com\r\nRCPT TO:<x@example.org>" ) );
        $this->assertFalse( CjwNewsletterTransport::isValidAddress( "\"a\0b\"@example.com" ) );
        $this->assertFalse( CjwNewsletterTransport::isValidAddress( null ) );
        $this->assertTrue( CjwNewsletterTransport::isValidAddress( 'reader@example.com' ) );
    }

    /** MS-02 */
    public function testLineBreaksAreTakenOutOfNamesSubjectAndHeaders()
    {
        $mail = self::mail();
        $mail->from->name = "News\r\nBcc: victim@example.org";
        $mail->subject = "Hello\r\nBcc: victim@example.org";
        $mail->setHeader( 'Reply-To', new ezcMailAddress( 'news@example.com', "Eve\nBcc: victim@example.org" ) );
        $mail->setHeader( 'X-Custom', "a\r\nBcc: victim@example.org" );

        $this->assertNull( CjwNewsletterTransport::secureMail( $mail ) );
        $generated = $mail->generate();
        $this->assertDoesNotMatchRegularExpression( '/^Bcc:/mi', $generated );
        $this->assertStringContainsString( 'Bcc: victim@example.org', $mail->subject, 'kept as text on one line' );
    }

    /** MS-03 */
    public function testALineBreakInAnAddressRefusesTheMail()
    {
        $mail = self::mail();
        $mail->addTo( new ezcMailAddress( "x@example.org>\r\nRCPT TO:<victim@example.org", '' ) );
        $this->assertSame( 'invalid address in to', CjwNewsletterTransport::secureMail( $mail ) );

        $mail = self::mail();
        $mail->returnPath = new ezcMailAddress( "bounce@example.com\n", '' );
        $this->assertSame( 'invalid address in returnPath', CjwNewsletterTransport::secureMail( $mail ) );
    }

    /** MS-04 */
    public function testSmtpEscapesALineStartingWithADot()
    {
        $dir = sys_get_temp_dir() . '/cjwnl-smtp-' . getmypid();
        @mkdir( $dir, 0700 );
        $dataFile = $dir . '/data.txt';
        $server = stream_socket_server( 'tcp://127.0.0.1:0', $errno, $errstr );
        $this->assertNotFalse( $server, $errstr );
        $port = (int)substr( strrchr( stream_socket_get_name( $server, false ), ':' ), 1 );
        fclose( $server );
        $process = proc_open( array( PHP_BINARY, '-r', self::SERVER, (string)$port, $dataFile ), array(), $pipes );
        for ( $i = 0; $i < 50 && !file_exists( $dataFile . '.ready' ); $i++ )
            usleep( 100000 );
        @unlink( $dataFile . '.ready' );

        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        foreach ( array( 'SmtpTransportServer' => '127.0.0.1', 'SmtpTransportPort' => $port, 'SmtpTransportUser' => '',
                         'SmtpTransportPassword' => '', 'SmtpTransportConnectionType' => '' ) as $key => $value )
            $ini->setVariable( 'NewsletterMailSettings', $key, $value );

        $before = ezcMailTools::lineBreak();
        ezcMailTools::setLineBreak( "\n" );
        try
        {
            $transport = new CjwNewsletterTransport( 'smtp' );
            $result = $transport->send( self::mail() );
            $this->assertSame( "\n", ezcMailTools::lineBreak(), 'put back' );
        }
        finally
        {
            ezcMailTools::setLineBreak( $before );
        }
        proc_close( $process );
        $data = (string)@file_get_contents( $dataFile );
        @unlink( $dataFile );
        @rmdir( $dir );

        $this->assertTrue( $result, $result instanceof Exception ? $result->getMessage() : '' );
        $this->assertStringContainsString( "Line one\r\n..\r\nLine three", $data );
        $this->assertStringNotContainsString( "\r\n.\r\n", $data );
    }

    /** MS-05 */
    public function testAQuotedLocalPartIsNotValid()
    {
        $this->assertTrue( (bool)ezcMailTools::validateEmailAddress( '"x<y>"@example.com' ), 'the gap this closes' );
        foreach ( array( '"x<y>"@example.com', '"a b"@example.com', 'a\\b@example.com', '<a@example.com>', "a\tb@example.com" ) as $address )
            $this->assertFalse( CjwNewsletterTransport::isValidAddress( $address ), $address );
        $this->assertTrue( CjwNewsletterTransport::isValidAddress( 'first.last+tag@example.com' ) );
    }

    /** An HTML mail with one inline image, the way CjwNewsletterMailComposer builds it */
    private static function mailWithImage( ezcMailFilePart $image ): ezcMail
    {
        $mail = self::mail();
        $html = new ezcMailText( '<img src="cid:image">', 'utf-8' );
        $html->subType = 'html';
        $related = new ezcMailMultipartRelated( $html );
        $related->addRelatedPart( $image );
        $mail->body = new ezcMailMultipartAlternative( new ezcMailText( 'text', 'utf-8' ), $related );
        return $mail;
    }

    /** MS-06 */
    public function testABodyPartWithALineBreakOrQuoteInItsParametersRefusesTheMail()
    {
        $clean = self::mailWithImage( new ezcMailVirtualFile( 'var/storage/images/logo.png', 'png', 'image', 'png' ) );
        $this->assertNull( CjwNewsletterTransport::secureMail( $clean ) );
        $this->assertStringContainsString( 'filename="logo.png"', $clean->generate() );

        $image = new ezcMailVirtualFile( "logo.png\"\r\nBcc: victim@example.org", 'png', 'image', 'png' );
        $this->assertSame( 'invalid file name or content id in a mail part', CjwNewsletterTransport::secureMail( self::mailWithImage( $image ) ) );

        $image = new ezcMailVirtualFile( 'logo.png', 'png', 'image', "png\r\nBcc: victim@example.org" );
        $this->assertSame( 'invalid content type in a mail part', CjwNewsletterTransport::secureMail( self::mailWithImage( $image ) ) );

        $image = new ezcMailVirtualFile( 'logo.png', 'png', 'image', 'png' );
        $mail = self::mailWithImage( $image );
        $image->contentId = "logo\r\nBcc: victim@example.org";
        $this->assertSame( 'invalid file name or content id in a mail part', CjwNewsletterTransport::secureMail( $mail ) );

        $image = new ezcMailVirtualFile( 'logo.png', 'png', 'image', 'png' );
        $image->contentDisposition = new ezcMailContentDispositionHeader( 'inline', 'logo.png"; x="' );
        $this->assertSame( 'invalid content disposition in a mail part', CjwNewsletterTransport::secureMail( self::mailWithImage( $image ) ) );

        $image = new ezcMailVirtualFile( 'logo.png', 'png', 'image', 'png' );
        $image->contentDisposition = new ezcMailContentDispositionHeader( 'inline', 'logo.png' );
        $image->contentDisposition->additionalParameters = array( 'x' => "1\r\nBcc: victim@example.org" );
        $this->assertSame( 'invalid content disposition in a mail part', CjwNewsletterTransport::secureMail( self::mailWithImage( $image ) ) );
    }

    /** MS-07 */
    public function testLineBreaksAreTakenOutOfTheHeadersOfABodyPart()
    {
        $image = new ezcMailVirtualFile( 'logo.png', 'png', 'image', 'png' );
        $image->setHeader( 'X-Part', "a\r\nBcc: victim@example.org" );
        $mail = self::mailWithImage( $image );
        $this->assertNull( CjwNewsletterTransport::secureMail( $mail ) );
        $this->assertDoesNotMatchRegularExpression( '/^Bcc:/mi', $mail->generate() );
    }

    /** MS-08 */
    public function testTheBounceParserParsesNothingWithoutAWritableTemporaryDirectory()
    {
        require_once dirname( __DIR__ ) . '/classes/cjwnewslettermailparser.php';
        $parser = new class( null ) extends CjwNewsletterMailParser
        {
            public function getTmpDir( $createDirIfNotExists = true )
            {
                return sys_get_temp_dir() . '/cjwnl-missing-' . getmypid() . '/not/there/';
            }
        };
        $this->assertFalse( $parser->tmpDirIsWritable() );
        $this->assertFalse( $parser->parse(), 'returns before reading the message (there is no mailbox item here)' );
    }

    /** MS-09 */
    public function testAnEmptyBodyIsAFailedSendNotAnException()
    {
        require_once dirname( __DIR__ ) . '/classes/cjwnewslettermail.php';
        require_once dirname( __DIR__ ) . '/classes/cjwnewslettermailcomposer.php';
        $mail = new CjwNewsletterMail();
        $mail->setTransportMethodPreviewFromIni();
        $result = $mail->sendEmail( 'news@example.com', 'News', 'reader@example.com', 'Reader', 'Subject',
                                    array( 'html' => '', 'text' => '' ), true );
        $this->assertFalse( $result['send_result'] );
        $this->assertTrue( $result['empty_body'] );
        $this->assertSame( '', $result['email_content_type'] );
        $this->assertNotSame( '', (string)$result['send_error'] );
    }

    /** MS-10 */
    public function testASendKnowsWhetherItsEditionRenderedAnything()
    {
        require_once dirname( __DIR__ ) . '/classes/cjwnewslettereditionsend.php';
        $xml = function ( $html, $text )
        {
            return '<?xml version="1.0" encoding="utf-8"?><newsletter_edition_send xml_version="2"><output_formats>'
                 . '<output_format id="0" content_type="multipart/alternative" subject="s" site_url="" ez_url="" ez_root="" html_mail_image_include="0">'
                 . '<main_template><type name="html"><![CDATA[' . $html . ']]></type><type name="text"><![CDATA[' . $text . ']]></type></main_template>'
                 . '</output_format></output_formats></newsletter_edition_send>';
        };
        $this->assertFalse( ( new CjwNewsletterEditionSend( array( 'output_xml' => $xml( '', '' ) ) ) )->hasContent() );
        $this->assertFalse( ( new CjwNewsletterEditionSend( array( 'output_xml' => '' ) ) )->hasContent() );
        $this->assertTrue( ( new CjwNewsletterEditionSend( array( 'output_xml' => $xml( '<p>Hi</p>', '' ) ) ) )->hasContent() );
        $this->assertTrue( ( new CjwNewsletterEditionSend( array( 'output_xml' => $xml( '', 'Hi' ) ) ) )->hasContent() );
    }

    /** A one-message SMTP server: argv[1] port, argv[2] file for what came after DATA */
    const SERVER = <<<'PHP'
$server = stream_socket_server( 'tcp://127.0.0.1:' . $argv[1] );
touch( $argv[2] . '.ready' );
$client = stream_socket_accept( $server, 10 );
$say = function ( $line ) use ( $client ) { fwrite( $client, $line . "\r\n" ); };
$say( '220 test' );
$data = '';
$inData = false;
while ( ( $line = fgets( $client ) ) !== false )
{
    if ( $inData )
    {
        if ( $line === ".\r\n" ) { $inData = false; file_put_contents( $argv[2], $data ); $say( '250 ok' ); continue; }
        $data .= $line;
        continue;
    }
    $command = strtoupper( substr( $line, 0, 4 ) );
    if ( $command === 'EHLO' || $command === 'HELO' ) $say( '250 test' );
    else if ( $command === 'DATA' ) { $inData = true; $say( '354 go' ); }
    else if ( $command === 'QUIT' ) { $say( '221 bye' ); break; }
    else $say( '250 ok' );
}
PHP;
}

?>
