<?php
/**
 * File containing the CjwNewsletterBrakeConsole class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage deliverability
 */

/**
 * The logic behind the console actions "brakes" and "resume-send" of ext:cjw_newsletter:deliverability: parsing
 * the arguments and building the output text. The command file only prints what this class returns.
 *
 * @package cjw_newsletter
 * @subpackage deliverability
 */
class CjwNewsletterBrakeConsole
{
    /**
     * Test seam: when set, called as openPauses() and returns the open pauses as arrays (the columns of
     * cjwnl_send_brake) instead of reading the table.
     *
     * @var callable|null
     */
    public static $openPauses = null;

    /**
     * Test seam: when set, called as resumer( int $sendId, string $note ) and returns true when a pause was
     * resumed, instead of calling CjwNewsletterBrake::resume().
     *
     * @var callable|null
     */
    public static $resumer = null;

    /**
     * @param string $action brakes or resume-send
     * @param array $options as returned by the console startup: send, note, dry-run, json
     * @return array action, send (int), note (string), dry (bool), json (bool)
     * @throws InvalidArgumentException when resume-send has no valid --send
     */
    public static function parse( $action, array $options )
    {
        $send = isset( $options['send'] ) ? trim( (string)$options['send'] ) : '';
        if ( $action === 'resume-send' && ( !ctype_digit( $send ) || (int)$send < 1 ) )
            throw new InvalidArgumentException( 'resume-send needs --send with the id of a paused send' );
        return array(
            'action' => $action,
            'send' => $send !== '' && ctype_digit( $send ) ? (int)$send : 0,
            'note' => isset( $options['note'] ) ? trim( (string)$options['note'] ) : '',
            'dry' => !empty( $options['dry-run'] ),
            'json' => !empty( $options['json'] ) );
    }

    /**
     * The paused sends, counts and rates only.
     *
     * @param bool $json
     * @return string
     */
    public static function brakes( $json )
    {
        $rows = self::pauses();
        if ( $json )
        {
            $list = array();
            foreach ( $rows as $row )
                $list[] = array(
                    'send' => (int)$row['edition_send_id'], 'kind' => (string)$row['kind'],
                    'rate' => (string)$row['rate_text'], 'threshold' => (string)$row['threshold_text'],
                    'sent' => (int)$row['sent_count'], 'events' => (int)$row['event_count'],
                    'tripped' => (int)$row['tripped'] );
            return json_encode( $list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        }
        if ( !$rows )
            return 'No send is paused by the brake.';
        $lines = array();
        foreach ( $rows as $row )
            $lines[] = sprintf( 'Send %d: %s %s %% (threshold %s %%), %d of %d mails, paused %s',
                (int)$row['edition_send_id'], (string)$row['kind'], (string)$row['rate_text'],
                (string)$row['threshold_text'], (int)$row['event_count'], (int)$row['sent_count'],
                date( 'Y-m-d H:i', (int)$row['tripped'] ) );
        return implode( "\n", $lines );
    }

    /**
     * Resumes a paused send, or only says so in a dry run.
     *
     * @param int $sendId
     * @param string $note
     * @param bool $dry
     * @return string
     * @throws RuntimeException when the send has no open pause
     */
    public static function resumeSend( $sendId, $note, $dry )
    {
        $open = false;
        foreach ( self::pauses() as $row )
            if ( (int)$row['edition_send_id'] === (int)$sendId )
                $open = true;
        if ( !$open )
            throw new RuntimeException( 'send ' . (int)$sendId . ' is not paused by the brake' );
        if ( $dry )
            return 'Would resume send ' . (int)$sendId . '.';
        $note = trim( 'console ' . $note );
        $done = self::$resumer !== null
            ? call_user_func( self::$resumer, (int)$sendId, $note )
            : CjwNewsletterBrake::resume( (int)$sendId, 0, $note );
        if ( !$done )
            throw new RuntimeException( 'send ' . (int)$sendId . ' is not paused by the brake' );
        return 'Resumed send ' . (int)$sendId . '.';
    }

    /**
     * @return array[]
     */
    protected static function pauses()
    {
        if ( self::$openPauses !== null )
            return call_user_func( self::$openPauses );
        $rows = array();
        foreach ( CjwNewsletterSendBrake::fetchOpenList() as $pause )
            $rows[] = array(
                'edition_send_id' => $pause->attribute( 'edition_send_id' ), 'kind' => $pause->attribute( 'kind' ),
                'rate_text' => $pause->attribute( 'rate_text' ), 'threshold_text' => $pause->attribute( 'threshold_text' ),
                'sent_count' => $pause->attribute( 'sent_count' ), 'event_count' => $pause->attribute( 'event_count' ),
                'tripped' => $pause->attribute( 'tripped' ) );
        return $rows;
    }
}
