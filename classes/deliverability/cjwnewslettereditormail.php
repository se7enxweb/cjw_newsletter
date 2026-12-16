<?php
/**
 * File containing the CjwNewsletterEditorMail class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage deliverability
 */

/**
 * Sends a short system mail to editors, one mail per user, directly through the transport of the newsletter
 * settings.
 *
 * @package cjw_newsletter
 * @subpackage deliverability
 */
class CjwNewsletterEditorMail
{
    /**
     * Test seam: when set, called as sender( string $address, string $subject, string $text ) instead of the
     * transport; a truthy return counts as sent.
     *
     * @var callable|null
     */
    public static $sender = null;

    /**
     * Test seam: when set, called as addressLookup( int $userId ) and returns the e-mail address of the user
     * ('' for none) instead of fetching the user.
     *
     * @var callable|null
     */
    public static $addressLookup = null;

    /**
     * @param int[] $userIds
     * @param string $subject
     * @param string $text plain text
     * @return int how many mails went out; users without an e-mail address are skipped
     */
    public static function send( array $userIds, $subject, $text )
    {
        $sent = 0;
        foreach ( $userIds as $userId )
        {
            $address = self::addressOf( (int)$userId );
            if ( $address === '' )
                continue;
            try
            {
                if ( self::$sender !== null )
                    $ok = (bool)call_user_func( self::$sender, $address, (string)$subject, (string)$text );
                else
                    $ok = self::transport( $address, (string)$subject, (string)$text );
            }
            catch ( Throwable $e )
            {
                $ok = false;
                if ( class_exists( 'CjwNewsletterLog' ) )
                    CjwNewsletterLog::writeError( 'editor mail failed for user ' . (int)$userId . ': ' . get_class( $e ) . ': ' . $e->getMessage(),
                                                  'CjwNewsletterEditorMail', 'send' );
            }
            if ( $ok )
                ++$sent;
        }
        return $sent;
    }

    private static function addressOf( $userId )
    {
        if ( self::$addressLookup !== null )
            return trim( (string)call_user_func( self::$addressLookup, $userId ) );
        $user = eZUser::fetch( $userId );
        return $user instanceof eZUser ? trim( (string)$user->attribute( 'email' ) ) : '';
    }

    private static function transport( $address, $subject, $text )
    {
        $ini = eZINI::instance( 'cjw_newsletter.ini' );
        $mail = new CjwNewsletterMail();
        $mail->setTransportMethodDirectlyFromIni();
        $result = $mail->sendEmail( $ini->variable( 'NewsletterMailSettings', 'EmailSender' ), $ini->variable( 'NewsletterMailSettings', 'EmailSenderName' ),
                                    $address, '', $subject, CjwNewsletterMail::systemMailBody( $text, $subject ), false, 'utf-8',
                                    $ini->variable( 'NewsletterMailSettings', 'EmailReplyTo' ), $ini->variable( 'NewsletterMailSettings', 'EmailReturnPath' ) );
        return is_array( $result ) && !empty( $result['send_result'] );
    }
}
