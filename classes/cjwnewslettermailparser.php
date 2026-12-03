<?php
/**
 * File containing the CjwNewsletterMailParser class
 *
 * @copyright Copyright (C) 2007-2012 CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur. All rights reserved.
 * @license http://ez.no/licenses/gnu_gpl GNU GPL v2
 * @version //autogentag//
 * @package cjw_newsletter
 * @see http://tools.ietf.org/html/rfc822#page-26
 * @filesource
 */
/**
 * parse mail object
 *
 * @version //autogentag//
 * @package cjw_newsletter
 */
class CjwNewsletterMailParser
{
    /**
     *
     * @var ezcMailObject
     */
    private $EzcMailObject = null;

    /**
     *
     * @var ezcMailObject
     */
    private $MailboxItem = null;


    /**
     *
     * @var ezcMailParser
     */
    private $MailParser = null;

    /**
     * @var bool
     */
    private $TmpDirWritable = false;

    /**
     * @var array temporary directories already reported as not writable in this process
     */
    private static $ReportedTmpDirs = array();

    /**
     * constructor
     *
     * @param CjwNewsletterMailboxItem $rawMailContent
     * @return void
     */
    function __construct( $mailboxItem )
    {
        $this->MailboxItem = $mailboxItem;
        $this->MailParser  = new ezcMailParser();

        // tmp dir for ezcmailparser have to be writeable
        // ... openbasedir restriction ...
        // projectvar/ cjw_newsletter/ tmp
        $tmpDir = $this->getTmpDir( true );
        $this->MailParser->setTmpDir( $tmpDir );

        // 0700 makes the directory private to the user who created it: when the cronjob and the web server run as
        // different users, the other one can no longer write there. That is reported, and nothing is parsed
        // (the messages stay unprocessed and are parsed once the directory is writable again)
        $this->TmpDirWritable = is_dir( $tmpDir ) && is_writable( $tmpDir );
        if ( !$this->TmpDirWritable && !isset( self::$ReportedTmpDirs[ $tmpDir ] ) )
        {
            // once per run, not once per message
            self::$ReportedTmpDirs[ $tmpDir ] = true;
            $user = function_exists( 'posix_geteuid' ) && function_exists( 'posix_getpwuid' ) ? posix_getpwuid( posix_geteuid() ) : false;
            $userName = is_array( $user ) && isset( $user['name'] ) ? $user['name'] : get_current_user();
            $message = "The bounce parser's temporary directory $tmpDir is not writable for the user $userName: no message is "
                     . "parsed. Run the bounce cronjob as the user who owns the directory (it is created with mode 0700), "
                     . "or remove the directory so that it is created again by that user.";
            eZDebug::writeError( $message, __METHOD__ );
            CjwNewsletterLog::writeError( 'CjwNewsletterMailParser::__construct',
                                          'parseMail',
                                          'tmp-dir-not-writable',
                                          array( 'dir' => $tmpDir, 'user' => $userName ) );
        }
    }

    /**
     * Whether the temporary directory of ezcMailParser can be written: if not, parse() parses nothing.
     *
     * @return bool
     */
    public function tmpDirIsWritable()
    {
        return $this->TmpDirWritable;
    }

    /**
     * The largest bounce message in bytes that is fetched and parsed (cjw_newsletter.ini [BounceSettings]
     * MaxMessageSize, default 10 MB).
     *
     * @return int
     */
    public static function maxMessageSize()
    {
        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        $max = $ini->hasVariable( 'BounceSettings', 'MaxMessageSize' ) ? (int)$ini->variable( 'BounceSettings', 'MaxMessageSize' ) : 0;
        return $max > 0 ? $max : 10485760;
    }

    /**
     * tmp dir for mail parser
     *    ezvardir / cjw_newsletter/tmp/
     * @return string dirname
     */
    public function getTmpDir( $createDirIfNotExists = true )
    {

        $varDir = eZSys::varDirectory();

        // $dir = $varDir . "/cjw_newsletter/tmp/";
        $dir = eZDir::path( array( $varDir,
                                   'cjw_newsletter',
                                   'tmp'
                                  )
                          );

        $fileSep  = eZSys::fileSeparator();
        $filePath = $dir .$fileSep;

        if( $createDirIfNotExists === true )
        {
            // ezcMailParser writes the attachments of a parsed mail there under predictable names
            // (<pid>-<counter>): a directory nobody else may read or write
            if( !file_exists( $filePath ) )
            {
                eZDir::mkdir( $filePath, 0700, true );
            }
            @chmod( $filePath, 0700 );
        }

        return $filePath;
    }

    /**
     * Basics parse
     *
     * @return array / boolean
     */
    public function parse( )
    {
        if ( !$this->TmpDirWritable )
        {
            return false;
        }
        // parse set to mailobject
        $rawMail = $this->MailboxItem->getRawMailMessageContent();
        if ( !is_string( $rawMail ) || $rawMail === '' )
        {
            return false;
        }
        if ( strlen( $rawMail ) > self::maxMessageSize() )
        {
            CjwNewsletterLog::writeError( 'CjwNewsletterMailparser::parse',
                                          'parseMail',
                                          'message-too-large',
                                          array( 'size' => strlen( $rawMail ), 'max' => self::maxMessageSize() ) );
            return false;
        }
        $set = new ezcMailVariableSet( $rawMail );

        try
        {
            $ezcMailObjectArray = $this->MailParser->parseMail( $set );
        }
        catch( Exception $e )
        {
            CjwNewsletterLog::writeError(
                                            'CjwNewsletterMailparser::parse',
                                            'parseMail',
                                            'ezcMailParser->parseMail-failed',
                                             array( 'error-code' => $e->getMessage() ) );
            return false;
        }


        if ( count( $ezcMailObjectArray ) > 0 )
        {
            $this->EzcMailObject = $ezcMailObjectArray[0];

            // return standard email headers
            $parsedMailInfosArray = $this->getHeaders();

            // return x-cwl- email headers
            $parsedCjwMailHeaderArray = $this->getCjwHeaders();

            if ( !is_array( $parsedMailInfosArray ) )
            {
                return false;
            }
            // merge header arrays
            $parseArray = array_merge( $parsedMailInfosArray, $parsedCjwMailHeaderArray );
            // the message is judged once; the recorded code, the kind and the action all come from this result
            $classification = CjwNewsletterBounce::classify( $rawMail );
            $kind = $classification['kind'];
            $isBounce = in_array( $kind, array( CjwNewsletterBounce::HARD, CjwNewsletterBounce::SOFT, CjwNewsletterBounce::COMPLAINT ), true );
            $detail = $classification['detail'] !== '' ? $classification['detail'] : $kind;
            $parseArray['classification'] = $classification;
            $parseArray['error_code'] = $isBounce ? substr( $detail, 0, 50 ) : '0';
            $parseArray['bounce_kind'] = $kind;
            $parseArray['bounce_reason'] = $classification['reason'];
            $parseArray['final_recipient'] = count( $classification['addresses'] ) > 0 ? reset( $classification['addresses'] ) : '';
            return $parseArray;
        }
        else
        {
            return false;
        }
    }

    /**
     * Returns standard headers
     *
     * @todo set some data to DB
     * @return array / boolean
     */
    private function getHeaders()
    {
        $ezcMailObject = $this->EzcMailObject;

        if( is_object(  $ezcMailObject ) )
        {
            $subject   = $ezcMailObject->getHeader( 'Subject' );
            $from      = $ezcMailObject->getHeader( 'From' );
            $to        = $ezcMailObject->getHeader( 'To' );
            $date      = $ezcMailObject->getHeader( 'Date' );

            return array( 'subject'         => $subject,
                          'from'            => $from,
                          'to'              => $to,
                          'email_send_date' => $date );
        }
        else
        {
            return false;
        }
    }

    /**
     * parse own xcjw headers
     *
     * @return unknown_type
     */
    private function getCjwHeaders()
    {
        $textArray = $this->MailboxItem->getRawMailMessageContent( true );
        if ( !is_array( $textArray ) )
        {
            return array();
        }
        $xcjwHeaderArray = array();
        $i = 0;

        // loop if smaller than 200 lines to have better performance
        // we expect that all x-cjw- headers are in the first 100-200 lines
        while( count( $textArray ) > $i && $i < 200 )
        {
            // the mail server of a bounce quotes the headers in its own case
            if ( stripos( ltrim( $textArray[$i], "> \t" ), 'x-cjwnl-' ) === 0 )
            {
                $explodeTextArray = explode( ':', ltrim( $textArray[ $i ], "> \t" ), 2 );
                if ( count( $explodeTextArray ) === 2 )
                {
                    $key = strtolower( trim( $explodeTextArray[ 0 ] ) );
                    $value = trim( $explodeTextArray[ 1 ] );
                    $xcjwHeaderArray[ $key ] = $value;
                }
            }
            $i++;
        }
        return $xcjwHeaderArray;
    }
}

?>
