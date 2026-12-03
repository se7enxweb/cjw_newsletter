<?php
/**
 * File containing the CjwNewsletterSystemMailHandler class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage queue
 */

/**
 * The job cjw_newsletter.system_mail (payload: newsletter_user_id, mail, request): a subscription mail whose first
 * attempt in the request failed for a temporary reason, sent again. The template is rendered again for the user; a
 * confirmation is only sent while the user still waits for it. A temporary failure is retried by the queue (its
 * back-off), a permanent one ends the job and bounces the user as the queue run does.
 *
 * @package cjw_newsletter
 * @subpackage queue
 */
class CjwNewsletterSystemMailHandler extends expQueueHandlerBase
{
    public function validate( array $payload )
    {
        if ( array_keys( $payload ) !== array( 'newsletter_user_id', 'mail', 'request' ) || (int)$payload['newsletter_user_id'] < 1
             || CjwNewsletterQueueDelivery::templateOfMail( (string)$payload['mail'] ) === null || !preg_match( '/^[0-9a-f]{1,32}$/', (string)$payload['request'] ) )
            return 'the payload is newsletter_user_id, mail (confirmation or information) and request';
        return null;
    }

    public function describe( expQueueJob $job )
    {
        $payload = $job->payloadArray();
        return 'Newsletter ' . ( isset( $payload['mail'] ) ? (string)$payload['mail'] : '' ) . ' mail of newsletter user '
            . ( isset( $payload['newsletter_user_id'] ) ? (int)$payload['newsletter_user_id'] : 0 );
    }

    public function run( expQueueJob $job, expQueueContext $context )
    {
        $payload = $job->payloadArray();
        $mail = isset( $payload['mail'] ) ? (string)$payload['mail'] : '';
        $template = CjwNewsletterQueueDelivery::templateOfMail( $mail );
        $user = CjwNewsletterUser::fetch( isset( $payload['newsletter_user_id'] ) ? (int)$payload['newsletter_user_id'] : 0 );
        if ( $template === null || !is_object( $user ) )
            return expQueueResult::done( array( 'sent' => false, 'reason' => 'gone' ) );
        if ( $mail === 'confirmation' && (int)$user->attribute( 'status' ) !== CjwNewsletterUser::STATUS_PENDING )
            return expQueueResult::done( array( 'sent' => false, 'reason' => 'no longer pending' ) );

        $result = $user->sendSubcriptionMail( $template, array(), false );
        $result = is_array( $result ) ? $result : array( 'send_result' => false );
        if ( isset( $result['send_result'] ) && $result['send_result'] === true )
            return expQueueResult::done( array( 'sent' => true ) );
        if ( !empty( $result['blocked'] ) )
            return expQueueResult::done( array( 'sent' => false, 'reason' => 'refused by the e-mail preferences' ) );
        $error = isset( $result['send_error'] ) ? (string)$result['send_error'] : 'the mail could not be sent';
        if ( CjwNewsletterQueueDelivery::isTemporaryFailure( $result ) )
            throw new RuntimeException( 'temporary: ' . $error );
        $user->setBounced( CjwNewsletterBounce::kindOfCode( $error ) === CjwNewsletterBounce::HARD );
        throw new expQueuePermanentException( 'permanent: ' . $error );
    }
}

?>
