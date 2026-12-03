<?php
/**
 * File containing the CjwNewsletterMail class
 *
 * @copyright Copyright (C) 2007-2012 CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur. All rights reserved.
 * @license http://ez.no/licenses/gnu_gpl GNU GPL v2
 * @version //autogentag//
 * @package cjw_newsletter
 * @filesource
 */
/**
 * Generate output and mail
 *
 * @version //autogentag//
 * @package cjw_newsletter
 */
class CjwNewsletterMail
{

    /**
     *
     * @var string  CRLF - windows
     */
    const HEADER_LINE_ENDING_CRLF = "\r\n";
    /**
     *
     * @var string  CR   - mac
     */
    const HEADER_LINE_ENDING_CR = "\r";
    /**
     *
     * @var string  LF   - UNIX-MACOSX
     */
    const HEADER_LINE_ENDING_LF = "\n";

    /**
     *
     * @var string
     */
    protected $transportMethod = 'file';

    /**
     *
     * @var array assosiative array for additional email Header with some variables
     *      for better bounce parsing
     *      for example
     *      array['X-CJWNL-Edition']=lsjdfo13uru32s
     */
    private $ExtraEmailHeaderItemArray = array();

    /**
     * which header line ending should be used for mail creation
     * @var string
     */
    private $HeaderLineEnding = null;


    /**
     *
     * The MailEncoding Values from ezcMail Konstants
     *
     * 7bit | 8bit | binary | quoted-printable | base64
     *
     * @var string
     */
    private $ContentTransferEncoding = ezcMail::EIGHT_BIT;

    /**
     * The category of the e-mail preferences (Exponential 6.0.15 and later) the mails belong to; set, they go
     * through the mail gate (see setMailCategory()). null: sent as before.
     *
     * @var string|null
     */
    private $MailCategory = null;

    /**
     * The mails sent after this go through the mail gate of the e-mail preferences as this category: a person
     * who switched it off, or all optional e-mail, or whose address is suppressed does not get them, and the gate
     * adds its footer and the List-Unsubscribe headers. Without the e-mail preferences nothing changes. Test mails
     * (preview) are never gated.
     *
     * @param string|null $category e.g. 'newsletter'; null switches the gate off again
     */
    public function setMailCategory( $category )
    {
        $this->MailCategory = $category === null || $category === '' ? null : (string)$category;
    }

    /**
     * Constructor
     *
     * @return void
     */
    public function __construct()
    {
        $this->setHeaderLineEndingFromIni();
        $this->resetExtraMailHeaders();
        $this->setContentTransferEncodingFromIni();
        //include_once( dirname( __FILE__ ).'/CjwNewsletterErrorHandler.php' );
    }

    /**
     * Generated all outputformats
     *
     * @param unknown_type $objectVersion
     * @return array
     */
    function getAllOutputFormatTextByContentObjectVersion( $objectVersion, $forceSettingImageIncludeTo = -1 )
    {
        $outputFormatTextArray = array();
        $dataMap = $objectVersion->attribute('data_map');
        $editionAttribute = $dataMap['newsletter_edition'];
        $editionAttributeContent = $editionAttribute->attribute('content');
        $listAttributeContent = $editionAttributeContent->attribute('list_attribute_content');
        $outputFormatArray = $listAttributeContent->attribute('output_format_array');
        $mainSiteAccess = $listAttributeContent->attribute('main_siteaccess');
        $skinName = $listAttributeContent->attribute('skin_name');
        $editionContentObjectId = $objectVersion->attribute('contentobject_id');
        $versionId = $objectVersion->attribute('version');
        $emailSender = $listAttributeContent->attribute('email_sender');
        $emailSenderName = $listAttributeContent->attribute('email_sender_name');
        $emailReplyTo = $listAttributeContent->attribute('email_reply_to');
        $emailReturnPath = $listAttributeContent->attribute('email_return_path');

        foreach ( $outputFormatArray as $outputFormatId => $outputName )
        {
            $newsletterContentArray = CjwNewsletterEdition::getOutput( $editionContentObjectId, $versionId, $outputFormatId, $mainSiteAccess, $skinName, $forceSettingImageIncludeTo );
            $newsletterContentArray['email_sender'] = $emailSender;
            $newsletterContentArray['email_sender_name'] = $emailSenderName;
            $newsletterContentArray['email_reply_to'] = $emailReplyTo;
            $newsletterContentArray['email_return_path'] = $emailReturnPath;

            $outputFormatTextArray[ $outputName ] = $newsletterContentArray;
        }
        return $outputFormatTextArray;
    }

    /**
     * Send testnewsletter to one email address
     *
     * @param unknown_type $editonContentObjectVersion
     * @param unknown_type $emailReceiver
     * @param $forceSettingImageIncludeTo
     *          -1 - use settings from ini to send a testmail
     *           0 - will not include images in mail ignoring ini setting
     *           1 - will include all images in mail ignoring ini setting
     * @return unknown_type
     */
    function sendNewsletterTestMail( $editonContentObjectVersion, $emailReceiver, $forceSettingImageIncludeTo = -1 )
    {

        // read from ini if inlude images into email message
        //$imageInclude = CjwNewsletterEdition::imageIncludeIsEnabled();

        // generate all newsletter versions
        $outputFormatTextArray = $this->getAllOutputFormatTextByContentObjectVersion( $editonContentObjectVersion, $forceSettingImageIncludeTo );
        $sendResult = array();
        $this->setTransportMethodPreviewFromIni();

        // 4.2.0: test mails are marked (subject prefix, X-Cjwnl-Test header) and, unless switched off, every
        // address gets a mail of its own (CjwNewsletterTestSend)
        $receivers = array( $emailReceiver );
        $marked = class_exists( 'CjwNewsletterTestSend' );
        if ( $marked )
        {
            $this->setExtraMailHeader( 'test', '1' );
            if ( CjwNewsletterTestSend::oneMailPerAddress() )
            {
                $parsed = CjwNewsletterTestSend::parseAddresses( $emailReceiver );
                if ( $parsed['valid'] )
                    $receivers = $parsed['valid'];
            }
        }

        // send one mail for every version
        foreach ( $outputFormatTextArray as $outputFormat )
        {
            foreach ( $receivers as $index => $receiver )
            {
                $result = $this->sendEmail( $outputFormat['email_sender'],
                                            $outputFormat['email_sender_name'],
                                            $receiver,
                                            $emailReceiverName = 'Tester ',
                                            $marked ? CjwNewsletterTestSend::markSubject( $outputFormat['subject'] ) : $outputFormat['subject'],
                                            $outputFormat['body'],
                                            $isPreview = true,
                                            'utf-8',
                                            $outputFormat['email_reply_to'],
                                            $outputFormat['email_return_path']
                                             );

                $sendResult[ $outputFormat['output_format'] . ( $index ? '-' . $index : '' ) ] = $result;
            }
        }
        if ( $marked )
            $this->resetExtraMailHeaders();
        return $sendResult;
    }

    /**
     * Mainfunction for mail send
     *
     * @param unknown_type $emailSender
     * @param unknown_type $emailSenderName
     * @param unknown_type $emailReceiver
     * @param unknown_type $emailReceiverName
     * @param unknown_type $emailSubject
     * @param unknown_type $emailBodyArray
     * @param boolean $isPreview
     * @param string $emailCharset
     * @return array
     */
    public function sendEmail( $emailSender,
                        $emailSenderName,
                        $emailReceiver,
                        $emailReceiverName,
                        $emailSubject,
                        $emailBodyArray,
                        $isPreview = false,
                        $emailCharset = 'utf-8',
                        $emailReplyTo = false,
                        $emailReturnPath = false
                         )
    {

        $transportMethod = $this->transportMethod;
        //$mail = new ezcMailComposer();
        $mail = new CjwNewsletterMailComposer();


        // Encode the UTF-8 as base64 or QUOTED_PRINTABLE for 7 bit MTAs
        // $mail->encoding = ezcMail::BASE64;
        // $mail->encoding = ezcMail::QUOTED_PRINTABLE;

        $mail->encoding = $this->ContentTransferEncoding;

        $mail->charset = $emailCharset;
        $mail->subjectCharset = $emailCharset;
        // from and to addresses, and subject
        $mail->from = new ezcMailAddress( trim( $emailSender ),
                                          CjwNewsletterTransport::cleanHeaderText( $emailSenderName ),
                                          $mail->charset );
        // returnpath for email bounces
        if ( !( $emailReturnPath && $emailReturnPath != '' ) )
        {
            $mail->returnPath = $mail->from;
        }
        else
        {
            $mail->returnPath = new ezcMailAddress( trim( $emailReturnPath ),
                                                    '',
                                                    $mail->charset );
        }
        $mail->setHeader( 'Errors-To', $mail->returnPath );

        // reply-to
        if ( !( $emailReplyTo && $emailReplyTo != '' ) )
        {
            $mail->setHeader( 'Reply-To', $mail->from );
        }
        else
        {
            $mail->setHeader( 'Reply-To', new ezcMailAddress( trim( $emailReplyTo ),
                                                         '',
                                                         $mail->charset ) );
        }


        if ( $isPreview )
        {
            $explodeReceiverArr = explode( ';', $emailReceiver );
            foreach ( $explodeReceiverArr as $index => $receiver )
            {
                // check if email
                if ( $receiver != '' )
                {
                    $mail->addTo( new ezcMailAddress( trim( $receiver ),
                                                      'NL Test Receiver'. $index,
                                                       $mail->charset ) );
                }
            }
        }
        else
        {
            $mail->addTo( new ezcMailAddress( trim( $emailReceiver ),
                                              CjwNewsletterTransport::cleanHeaderText( $emailReceiverName ),
                                              $mail->charset ) );
        }

        if ( array_key_exists( 'html', $emailBodyArray ) == false )
            $emailBodyArray['html'] = '';
        if ( array_key_exists( 'text', $emailBodyArray ) == false )
            $emailBodyArray['text'] = '';

        $mail->subject = CjwNewsletterTransport::cleanHeaderText( $emailSubject );
        if ( $emailBodyArray['html'] == '' )
        {
            // tue nix - da kein html da ist
        }
        else
        {
            $mail->htmlText = $emailBodyArray['html'];
        }

        // body: plain
        // $mail->plainText = "Here is the text version of the mail.";
        if ( $emailBodyArray['text'] == '' )
        {
            // $mail->plainText = "Text version of this mail does not exists.";
        }
        else
        {
            $mail->plainText = $emailBodyArray['text'];
        }

        $emailContentType = '';
        if ( $emailBodyArray['html'] != '' && $emailBodyArray['text'] != '' )
        {
            $emailContentType = 'multipart/alternative';
        }
        else if ( $emailBodyArray['html'] != '' )
        {
            $emailContentType = 'text/html';
        }
        elseif ( $emailBodyArray['text'] != '' )
        {
            $emailContentType = 'text/plain';
        }

        // Neither part has content (the edition rendered nothing, e.g. the list's main siteaccess reads another
        // database): zetacomponents/mail refuses an empty body with an exception, so report it as a failed send.
        if ( $emailContentType === '' )
        {
            $emailResult = array( 'send_result' => false,
                                  'send_error' => ezpI18n::tr( 'cjw_newsletter/send', 'The edition has no content to send (neither HTML nor text). Check the main siteaccess of the list: it must render this edition.' ),
                                  'empty_body' => true,
                                  'email_sender' => $emailSender,
                                  'email_receiver' => $emailReceiver,
                                  'email_subject' => $emailSubject,
                                  'email_content_type' => '',
                                  'email_charset' => $emailCharset,
                                  'transport_method' => $transportMethod );
            CjwNewsletterLog::writeError( 'email not sent: the body is empty', 'CjwNewsletterMail', 'sendEmail',
                                          array( 'email_subject' => $emailSubject, 'transport_method' => $transportMethod ) );
            return $emailResult;
        }


        // http://ezcomponents.org/docs/api/latest/introduction_Mail.html#mta-qmail
        // HeaderLineEnding=auto
        // CRLF - windows - \r\n
        // CR - mac - \r
        // LF - UNIX-MACOSX - \n
        // default LF
        //ezcMailTools::setLineBreak( "\n" );
        // The line break is a global setting of zetacomponents/mail: it is put back after the send, so that
        // later mails of the same process (the kernel's own, over SMTP as well) are not built with it.
        // CjwNewsletterTransport sends SMTP with CRLF whatever is set here.
        $previousLineBreak = ezcMailTools::lineBreak();
        ezcMailTools::setLineBreak( $this->HeaderLineEnding );
        try
        {
            // set 'x-cjwnl-' mailheader
            foreach( $this->ExtraEmailHeaderItemArray as $key => $value )
            {
                $mail->setHeader( $key, CjwNewsletterTransport::cleanHeaderText( $value ), $mail->charset );
            }

            $mail->build();
            $transport = new CjwNewsletterTransport( $transportMethod );
            $gate = null;
            if ( !$isPreview && $this->MailCategory !== null && class_exists( 'CjwNewsletterMailPreferences' ) )
                $gate = CjwNewsletterMailPreferences::sendThroughGate( $mail, $transport, $this->MailCategory );
            if ( is_array( $gate ) && $gate['handled'] )
                $sendResult = $gate['result'];
            else
                $sendResult = $transport->send( $mail );
        }
        finally
        {
            ezcMailTools::setLineBreak( $previousLineBreak );
        }

        if ( is_array( $gate ) && $gate['blocked'] )
        {
            // the person's e-mail preferences refuse it: nothing was sent, which is neither a success nor a bounce
            $emailResult = array( 'send_result' => false,
                                  'blocked' => true,
                                  'blocked_reasons' => $gate['reasons'],
                                  'email_sender' => $emailSender,
                                  'email_receiver' => $emailReceiver,
                                  'email_subject' => $emailSubject,
                                  'email_content_type' => '',
                                  'email_charset' => $emailCharset,
                                  'transport_method' => $transportMethod );
            CjwNewsletterLog::writeInfo( 'email not sent: refused by the e-mail preferences (' . implode( ',', $gate['reasons'] ) . ')',
                                         'CjwNewsletterMail', 'sendEmail', array( 'transport_method' => $transportMethod ) );
            return $emailResult;
        }

        $emailResult = array('send_result' => $sendResult,
                             'email_sender' => $emailSender,
                             'email_receiver' => $emailReceiver,
                             'email_subject' => $emailSubject,
                             'email_content_type' => $emailContentType,
                             'email_charset' => $emailCharset,
                             'transport_method' => $transportMethod );
        // ok
        if ( $sendResult === true )
        {
            CjwNewsletterLog::writeInfo( 'email send ok', 'CjwNewsletterMail', 'sendEmail', $emailResult );
        }
        else
        {
            // An error occured while sending or receiving mail. RCPT TO failed with error: 450 4.1.2
            // <xxxr@domain.de>: Recipient address rejected: Domain not found
            // is string ' 450 ' included in emailResult
            // 4.2.0: the kind of the refusal (a 4xx reply is temporary, only a permanent failure of the address is a
            // hard bounce); the queue runner retries or bounces the item (CjwNewsletterBounce::sendFailed())
            $addErrorMessage = '';
            $sendResultText = $sendResult instanceof Exception ? $sendResult->getMessage() : (string)$sendResult;
            $emailResult['send_error'] = $sendResultText;
            if ( class_exists( 'CjwNewsletterBounce' ) )
            {
                $emailResult['bounce_kind'] = CjwNewsletterBounce::kindOfCode( $sendResultText );
                if ( $emailResult['bounce_kind'] !== CjwNewsletterBounce::NONE )
                    $addErrorMessage = ' - ' . strtoupper( $emailResult['bounce_kind'] ) . ' (' . CjwNewsletterBounce::statusOf( $sendResultText ) . ')';
            }
            CjwNewsletterLog::writeError( 'email send failed to ' . $emailReceiver . $addErrorMessage , 'CjwNewsletterMail', 'sendEmail', $emailResult );

        }
        // $LogFile->write( $message, $logName, $logFolder );
        return $emailResult;
    }

    /**
     * The body of a system mail of the newsletter (subscription confirmation and information, the unsubscribe links):
     * the text of its template as the text part and, with Exponential 6.0.15 or later, the same text in the kernel's
     * mail layout (design:mail/layout.tpl) as the HTML part, so these mails look like the other mails of the site. The
     * first address on a line of its own becomes the button. The newsletters themselves keep their own skins.
     *
     * @param string $text
     * @param string $subject
     * @return array text, and html ('' with an older kernel): the body array of sendEmail()
     */
    static function systemMailBody( $text, $subject )
    {
        $body = array( 'text' => $text, 'html' => '' );
        if ( class_exists( 'expMailTemplateBody' ) && method_exists( 'expMailTemplateBody', 'textLayout' ) )
        {
            $body['html'] = expMailTemplateBody::textLayout( $text, array(
                'title' => trim( preg_replace( '/^\[[^\]]*\]\s*/', '', (string)$subject ) ),
                'button' => ezpI18n::tr( 'design/standard/mail', 'Open the page' ) ) );
        }
        return $body;
    }

    /**
     *
     * @param unknown_type $emailSender
     * @param unknown_type $emailReciever
     * @param unknown_type $emailSubject
     * @param unknown_type $emailBody
     * @param string $emailContentType
     * @param string $emailCharset
     * @return array
     */
    function sendEmailWithEz( $emailSender, $emailReciever, $emailSubject, $emailBody, $emailContentType = 'text/html', $emailCharset = 'utf-8' )
    {
        if ( !CjwNewsletterTransport::isValidAddress( trim( (string)$emailReciever ) ) || !CjwNewsletterTransport::isValidAddress( trim( (string)$emailSender ) ) )
        {
            return array( 'email_result' => false, 'send_result' => false, 'email_sender' => $emailSender, 'email_reciever' => $emailReciever, 'email_subject' => $emailSubject, 'email_content_type' => $emailContentType, 'email_charset' => $emailCharset );
        }
        $mail = new eZMail();
        $redirectURL = false;
        $mail->setReceiver( trim( $emailReciever ) );
        $mail->setSender( trim( $emailSender )  );
        $mail->setSubject( CjwNewsletterTransport::cleanHeaderText( $emailSubject ) );
        $mail->setBody( $emailBody );

        // $mail->setContentType( $type = 'text/html', $charset = false, $transferEncoding = false, $disposition = false, $boundary = false);
        $mail->setContentType( $emailContentType, $emailCharset, $transferEncoding = false, $disposition = false, $boundary = false);
        $emailResultArray = array();

        $emailResult = eZMailTransport::send( $mail );
        $emailResult = array('email_result' => $emailResult, 'email_sender' => $emailSender, 'email_reciever' => $emailReciever, 'email_subject' => $emailSubject, 'email_content_type' => $emailContentType, 'email_charset' => $emailCharset );

        // eZMailTransport::send() answers true or false
        $emailResult['send_result'] = $emailResult['email_result'] === true;
        return $emailResult;
    }

    /**
     * Read ini and set transport
     *
     * @return unknown_type
     */
    function setTransportMethodPreviewFromIni()
    {
        $cjwNewsletterINI = eZINI::instance( 'cjw_newsletter.ini' );
        $transportMethodPreview = $cjwNewsletterINI->variable( 'NewsletterMailSettings', 'TransportMethodPreview' );
        $this->transportMethod = $transportMethodPreview;

        return $this->transportMethod;
    }

     /**
     * Read ini and set transport
     *
     * @return unknown_type
     */
    function setTransportMethodDirectlyFromIni()
    {
        $cjwNewsletterINI = eZINI::instance( 'cjw_newsletter.ini' );
        $transportMethodDirectly = $cjwNewsletterINI->variable( 'NewsletterMailSettings', 'TransportMethodDirectly' );
        $this->transportMethod = $transportMethodDirectly;

        return $this->transportMethod;
    }


    /**
    * Read ini and set $contentTransferEncoding
    *
    * @return unknown_type
    */
    function setContentTransferEncodingFromIni()
    {
        $cjwNewsletterINI = eZINI::instance( 'cjw_newsletter.ini' );
        $contentTransferEncoding = $cjwNewsletterINI->variable( 'NewsletterMailSettings', 'ContentTransferEncoding' );

        switch ( $contentTransferEncoding )
        {

            case '8bit':
                $this->ContentTransferEncoding = ezcMail::EIGHT_BIT;
                break;

            case 'quoted-printable':
                $this->ContentTransferEncoding = ezcMail::QUOTED_PRINTABLE;
                break;

            case '7bit':
                $this->ContentTransferEncoding = ezcMail::SEVEN_BIT;
                break;

            case 'base64':
                $this->ContentTransferEncoding = ezcMail::BASE64;
                break;

            case 'binary':
                $this->ContentTransferEncoding = ezcMail::BINARY;
                break;

            // default contentEncoding is 8bit
            default:
                $this->ContentTransferEncoding = ezcMail::EIGHT_BIT;
            break;
        }

        return $this->ContentTransferEncoding;
    }



     /**
     * Read ini and set transport
     *
     * @return unknown_type
     */
    function setTransportMethodCronjobFromIni()
    {
        $cjwNewsletterINI = eZINI::instance( 'cjw_newsletter.ini' );
        $transportMethodCronjob = $cjwNewsletterINI->variable( 'NewsletterMailSettings', 'TransportMethodCronjob' );
        $this->transportMethod = $transportMethodCronjob;
        return $this->transportMethod;
    }

    /**
     * read header line ending settings from cjw_newsletter.ini
     *     *
     * http://ezcomponents.org/docs/api/latest/introduction_Mail.html#mta-qmail
     * @return string headerlineending
     */
    private function setHeaderLineEndingFromIni()
    {
        $cjwNewsletterINI = eZINI::instance( 'cjw_newsletter.ini' );
        $headerLineEndingIni = $cjwNewsletterINI->variable( 'NewsletterMailSettings', 'HeaderLineEnding' );

        switch ( $headerLineEndingIni )
        {
            case 'CRLF':
                $this->HeaderLineEnding = self::HEADER_LINE_ENDING_CRLF;
            break;

            case 'CR':
                $this->HeaderLineEnding = self::HEADER_LINE_ENDING_CR;
            break;

            case 'LF':
                $this->HeaderLineEnding = self::HEADER_LINE_ENDING_LF;
            break;

            // TODO choose automatically the right settings
            case 'auto':
                $this->HeaderLineEnding = self::HEADER_LINE_ENDING_LF;
            break;

            // default line ending \n
            default:
                $this->HeaderLineEnding = self::HEADER_LINE_ENDING_LF;
            break;
        }

        return $this->HeaderLineEnding;
    }

    /**
     * reset  $this->extraEmailHeaderItemArray and set version number
     */
    public function resetExtraMailHeaders()
    {
        $this->ExtraEmailHeaderItemArray = array();
        //$this->setExtraMailHeader( 'version', '1.0.0alpha' );
        $this->setExtraMailHeader( 'version', cjw_newsletterInfo::SOFTWARE_VERSION );
    }

    /**
     * used by Newletter edition preview and newsletter cronjob process
     *
     * @param CjwNewsletterUser $newsletterUser
     * @return boolean
     */
    public function setExtraMailHeadersByNewsletterUser( $newsletterUser )
    {
        if( $newsletterUser instanceof CjwNewsletterUser )
        {
            $this->setExtraMailHeader( 'receiver', $newsletterUser->attribute('email') );
            $this->setExtraMailHeader( 'user', $newsletterUser->attribute('hash') );
        }
        else
        {
            return false;
        }
    }

    /**
     * used by newsletter cronjob process
     *
     * @param CjwNewsletterUser $newsletterUser
     * @return boolean
     */
    public function setExtraMailHeadersByNewsletterSendItem( $newsletterEditionSendItem )
    {
        if( $newsletterEditionSendItem instanceof CjwNewsletterEditionSendItem )
        {
            // nl user header setzen
            $this->setExtraMailHeadersByNewsletterUser( $newsletterEditionSendItem->attribute( 'newsletter_user_object' ) );
            $this->setExtraMailHeader( 'senditem', $newsletterEditionSendItem->attribute( 'hash' ) );

            // unsubscribe hash
            $subscriptionObject = $newsletterEditionSendItem->attribute( 'newsletter_subscription_object' );
            $this->setExtraMailHeader( 'subscription', $subscriptionObject->attribute( 'hash' ) );
        }
        else
        {
            return false;
        }
    }

    /**
     * Set a new extra mailheader item
     *
     * setExtraMailHeader( 'Version', '1.0.0' ) will add the following mail header item
     *
     * X-CJWNl-Version : 1.0.0
     *
     * @param string $name
     * @param string $value
     * @return boolean
     */
    public function setExtraMailHeader( $name, $value )
    {
        $this->ExtraEmailHeaderItemArray[ 'x-cjwnl-'. $name ] = (string) $value;
        return true;
    }



}

?>
