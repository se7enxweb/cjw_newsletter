<?php
/**
 * Copyright CJW Network and Exponential Foundation. All rights reserved.
 *
 * Mailbox login methods ([MailboxAuthSettings]). The IMAP cases talk to the mail package's scripted IMAP server.
 * Needs the kernel autoload (eZINI, eZPersistentObject); skipped without it. Run from the installation root:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterMailboxAuthTest.php
 */
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/classes/cjwnewslettermailbox.php';

class cjwNewsletterAuthMailbox extends CjwNewsletterMailbox
{
    public $pop3Xoauth2 = true;

    public function store( $fieldFilters = null )
    {
        // no database in these tests
    }

    protected function pop3HasXoauth2()
    {
        return $this->pop3Xoauth2 && parent::pop3HasXoauth2();
    }
}

class cjwNewsletterMailboxAuthTest extends TestCase
{
    const USER = 'reader@example.org';
    const TOKEN = 'tok-test-123';
    const PASSWORD = 'pw-test-456';

    private $process;
    private $tmp;
    private $savedAuth = array();

    public function setUp(): void
    {
        if ( !class_exists( 'eZINI' ) )
            $this->markTestSkipped( 'The kernel is not loaded.' );
        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        foreach ( array( 'AuthMethod', 'TokenSource' ) as $k )
            $this->savedAuth[$k] = $ini->hasVariable( 'MailboxAuthSettings', $k ) ? $ini->variable( 'MailboxAuthSettings', $k ) : null;
        $this->tmp = sys_get_temp_dir() . '/nlauth-' . getmypid() . '-' . mt_rand();
        mkdir( $this->tmp );
    }

    public function tearDown(): void
    {
        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        foreach ( $this->savedAuth as $k => $v )
            $ini->setVariable( 'MailboxAuthSettings', $k, $v === null ? array() : $v );
        if ( $this->tmp )
        {
            foreach ( (array)glob( $this->tmp . '/*' ) as $f )
                @unlink( $f );
            @rmdir( $this->tmp );
        }
    }

    private function auth( $method, $source )
    {
        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        $ini->setVariable( 'MailboxAuthSettings', 'AuthMethod', $method === null ? array() : array( self::USER => $method ) );
        $ini->setVariable( 'MailboxAuthSettings', 'TokenSource', $source === null ? array() : array( self::USER => $source ) );
    }

    /** Starts the package's fake IMAP server (copy of ezcMailFakeImapServer's start logic); returns the port. */
    private function startFakeImap( array $config, &$pipes )
    {
        $script = dirname( __DIR__, 3 ) . '/vendor/se7enxweb/expcomponents-mail/tests/local_imap/fake_imap_server.php';
        if ( !is_file( $script ) )
            $this->markTestSkipped( 'The installed expcomponents-mail has no fake IMAP server.' );
        $descriptors = array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'file', '/dev/null', 'w' ) );
        $this->process = proc_open( array( PHP_BINARY, $script, json_encode( $config ) ), $descriptors, $pipes );
        $line = is_resource( $this->process ) ? fgets( $pipes[1] ) : false;
        if ( $line === false || strpos( $line, 'PORT ' ) !== 0 )
            $this->fail( 'The fake IMAP server did not report a port' );
        return (int)substr( $line, 5 );
    }

    private function stopFakeImap( array $pipes )
    {
        fclose( $pipes[0] );
        $output = stream_get_contents( $pipes[1] );
        fclose( $pipes[1] );
        proc_close( $this->process );
        $result = json_decode( trim( (string)$output ), true );
        return is_array( $result ) ? $result : array( 'log' => array(), 'state' => array() );
    }

    private function fakeConfig()
    {
        return array(
            'users' => array( self::USER => self::PASSWORD ),
            'tokens' => array( self::USER => self::TOKEN ),
            // the mailbox reads INBOX when no folder is set; the fake server matches names exactly
            'mailboxes' => array( 'INBOX' => array( 'uidvalidity' => 1, 'uidnext' => 1, 'messages' => array() ) )
        );
    }

    private function box( $port, $type = 'imap', $password = self::PASSWORD )
    {
        return new cjwNewsletterAuthMailbox( array( 'id' => 0, 'type' => $type, 'server' => '127.0.0.1', 'port' => $port,
            'user_name' => self::USER, 'password' => $password, 'is_ssl' => 0, 'delete_mails_from_server' => 0 ) );
    }

    private function logText()
    {
        $logDir = eZDir::path( array( eZSys::varDirectory(), eZINI::instance()->variable( 'FileSettings', 'LogDir' ) ) );
        $text = '';
        foreach ( (array)glob( $logDir . '/cjw_newsletter*.log' ) as $f )
            $text .= (string)file_get_contents( $f );
        return $text;
    }

    public function testXoauth2OverImap()
    {
        $file = $this->tmp . '/token';
        file_put_contents( $file, self::TOKEN . "\n" );
        $this->auth( 'xoauth2', 'file:' . $file );
        // a kernel without eZMailTokenSource takes the token from the password field
        $secret = class_exists( 'eZMailTokenSource' ) ? self::PASSWORD : self::TOKEN;
        $port = $this->startFakeImap( $this->fakeConfig(), $pipes );
        try
        {
            $result = $this->box( $port, 'imap', $secret )->connect();
            $this->assertIsObject( $result, is_string( $result ) ? $result : '' );
            $result->disconnect();
        }
        finally
        {
            $server = $this->stopFakeImap( $pipes );
        }
        $this->assertStringContainsString( 'AUTHENTICATE XOAUTH2', implode( "\n", $server['log'] ) );
        $this->assertSame( self::USER, $server['state']['auth_user'] );
        $log = $this->logText();
        $this->assertStringNotContainsString( self::TOKEN, $log );
        $this->assertStringNotContainsString( self::PASSWORD, $log );
    }

    public function testDefaultsUnchanged()
    {
        $this->auth( null, null );
        $port = $this->startFakeImap( $this->fakeConfig(), $pipes );
        try
        {
            $result = $this->box( $port )->connect();
            $this->assertIsObject( $result, is_string( $result ) ? $result : '' );
            $result->disconnect();
        }
        finally
        {
            $server = $this->stopFakeImap( $pipes );
        }
        $log = implode( "\n", $server['log'] );
        $this->assertStringContainsString( ' LOGIN ', $log );
        $this->assertStringContainsString( self::PASSWORD, $log );
        $this->assertStringNotContainsString( 'AUTHENTICATE', $log );
        $this->assertStringContainsString( ' LOGIN "' . self::USER . '"', $log );
        // the fake server's auth_user names the user of an XOAUTH2 login only
        $this->assertNull( $server['state']['auth_user'] );
    }

    public function testTokenMissing()
    {
        $this->auth( 'xoauth2', 'file:' . $this->tmp . '/missing-token' );
        $port = $this->startFakeImap( $this->fakeConfig(), $pipes );
        try
        {
            $result = $this->box( $port, 'imap', '' )->connect();
        }
        finally
        {
            $server = $this->stopFakeImap( $pipes );
        }
        $this->assertIsString( $result );
        $this->assertStringContainsString( 'no token for mailbox ' . self::USER, $result );
        $log = implode( "\n", $server['log'] );
        $this->assertStringNotContainsString( 'LOGIN', $log );
        $this->assertStringNotContainsString( 'AUTHENTICATE', $log );
    }

    public function testXoauth2OverPop3OnAnOldPackage()
    {
        $this->auth( 'xoauth2', 'file:' . $this->tmp . '/token' );
        $port = $this->startFakePop3( $pipes, $proc );
        $box = $this->box( $port, 'pop3' );
        $box->pop3Xoauth2 = false;
        $result = $box->connect();
        proc_terminate( $proc );
        proc_close( $proc );
        $this->assertIsString( $result );
        $this->assertStringContainsString( 'no XOAUTH2 for POP3', $result );
    }

    /** A stand-in POP3 server that only greets, so the transport can be created. */
    private function startFakePop3( &$pipes, &$proc )
    {
        $code = '$s = stream_socket_server( "tcp://127.0.0.1:0", $en, $es ); '
            . 'echo stream_socket_get_name( $s, false ), "\n"; fflush( STDOUT ); '
            . '$c = @stream_socket_accept( $s, 20 ); if ( !$c ) exit; '
            . 'fwrite( $c, "+OK nltest ready\r\n" ); '
            . 'while ( ( $l = fgets( $c ) ) !== false ) { fwrite( $c, "-ERR no\r\n" ); }';
        $proc = proc_open( array( PHP_BINARY, '-r', $code ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
        $name = trim( (string)fgets( $pipes[1] ) );
        return (int)substr( strrchr( $name, ':' ), 1 );
    }
}
