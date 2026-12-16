<?php
/**
 * File containing the CjwNewsletterNotificationTexts class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage notifications
 */

/**
 * The texts of the five newsletter notifications, free of kernel and database. The translator is a callable
 * `( string $source, array $params ): string`, as for CjwNewsletterSendReport::text(); the context of every string
 * is "cjw_newsletter/notifications".
 *
 * internal() is for the bell, the browser notice and the e-mail and may name edition, list and requester, which the
 * caller looks up when the entry is shown. outward() is for channels outside the site (chat, SMS): it takes no
 * names at all, so a title, a comment or an address cannot reach it, and it prints numbers and the admin link only.
 *
 * @package cjw_newsletter
 * @subpackage notifications
 */
class CjwNewsletterNotificationTexts
{
    const TYPE_FINISHED = 'newsletter.send_finished';
    const TYPE_REPORT = 'newsletter.send_report';
    const TYPE_PAUSED = 'newsletter.send_paused';
    const TYPE_RESUMED = 'newsletter.send_resumed';
    const TYPE_APPROVAL = 'newsletter.approval_needed';

    /**
     * @param string $type one of the five type names
     * @param array $data the ids and numbers stored with the notification
     * @param array $names edition, list, requester: names looked up by the caller. A null edition or a true
     *        `deleted` marks the content as deleted.
     * @param callable $tr translator
     * @return array title, text, link (admin path or ''), deleted (bool)
     */
    static function internal( $type, array $data, array $names, $tr )
    {
        if ( !self::known( $type ) )
        {
            return array( 'title' => self::tr( $tr, 'Newsletter notification' ), 'text' => '', 'link' => '', 'deleted' => false );
        }

        $deleted = !empty( $names['deleted'] ) || ( array_key_exists( 'edition', $names ) && $names['edition'] === null );
        if ( $deleted )
        {
            return array(
                'title' => self::tr( $tr, self::titleSource( $type ), array( '%edition' => self::tr( $tr, 'deleted' ) ) ),
                'text' => self::tr( $tr, 'The newsletter content of this notification was deleted.' ),
                'link' => '',
                'deleted' => true,
            );
        }

        $edition = self::label( isset( $names['edition'] ) ? $names['edition'] : '', self::int( $data, 'edition_id' ) );
        $list = self::label( isset( $names['list'] ) ? $names['list'] : '', self::int( $data, 'list_id' ) );
        $params = array(
            '%edition' => $edition,
            '%list' => $list,
            '%id' => self::int( $data, 'send_id' ),
            '%sent' => self::num( self::int( $data, 'sent' ) ),
            '%failed' => self::num( self::int( $data, 'failed' ) ),
            '%delivered' => self::num( self::int( $data, 'delivered' ) ),
            '%bounced' => self::num( self::int( $data, 'bounced' ) ),
            '%opens' => self::num( self::int( $data, 'unique_opens' ) ),
            '%clicks' => self::num( self::int( $data, 'unique_clicks' ) ),
            '%unsubscribes' => self::num( self::int( $data, 'unsubscribes' ) ),
            '%kind' => self::kindLabel( $tr, self::kind( $data ) ),
            '%rate' => self::rate( $data, 'rate' ),
            '%threshold' => self::rate( $data, 'threshold' ),
            '%events' => self::num( self::int( $data, 'events' ) ),
            '%version' => self::int( $data, 'version' ),
        );

        switch ( $type )
        {
            case self::TYPE_FINISHED:
                $text = self::tr( $tr, 'Sent to %list: %sent sent, %failed failed.', $params );
                break;
            case self::TYPE_REPORT:
                $text = self::tr( $tr, 'Report for %list: %sent sent, %delivered delivered, %bounced bounced, %unsubscribes unsubscribes.', $params );
                if ( self::int( $data, 'tracking_mode' ) === 2 )
                    $text .= ' ' . self::tr( $tr, '%opens unique opens, %clicks unique clicks.', $params );
                break;
            case self::TYPE_PAUSED:
                $text = self::tr( $tr, 'The send to %list was paused: %kind %rate% is above the threshold of %threshold% after %sent mails (%events events).', $params );
                break;
            case self::TYPE_RESUMED:
                $text = empty( $data['by_console'] )
                    ? self::tr( $tr, 'The send to %list was resumed.', $params )
                    : self::tr( $tr, 'The send to %list was resumed from the console.', $params );
                break;
            default:
                $requester = isset( $names['requester'] ) ? trim( (string)$names['requester'] ) : '';
                if ( $requester !== '' )
                {
                    $params['%requester'] = $requester;
                    $text = self::tr( $tr, 'Version %version of %edition for %list waits for approval, requested by %requester.', $params );
                }
                else
                {
                    $text = self::tr( $tr, 'Version %version of %edition for %list waits for approval.', $params );
                }
        }

        return array(
            'title' => self::tr( $tr, self::titleSource( $type ), $params ),
            'text' => $text,
            'link' => self::path( $type, $data ),
            'deleted' => false,
        );
    }

    /**
     * One short line with ids, counts, rates and the admin link, nothing else.
     *
     * @param string $type
     * @param array $data
     * @param string $adminUrl absolute URL of the admin siteaccess; '' leaves the link out
     * @param callable $tr
     * @return string '' for an unknown type
     */
    static function outward( $type, array $data, $adminUrl, $tr )
    {
        if ( !self::known( $type ) )
            return '';

        $params = array(
            '%id' => self::int( $data, 'send_id' ),
            '%sent' => self::num( self::int( $data, 'sent' ) ),
            '%failed' => self::num( self::int( $data, 'failed' ) ),
            '%delivered' => self::num( self::int( $data, 'delivered' ) ),
            '%bounced' => self::num( self::int( $data, 'bounced' ) ),
            '%unsubscribes' => self::num( self::int( $data, 'unsubscribes' ) ),
            '%kind' => self::kind( $data ),
            '%rate' => self::rate( $data, 'rate' ),
            '%threshold' => self::rate( $data, 'threshold' ),
            '%approval' => self::int( $data, 'approval_id' ),
            '%edition' => self::int( $data, 'edition_id' ),
            '%version' => self::int( $data, 'version' ),
        );

        switch ( $type )
        {
            case self::TYPE_FINISHED:
                $line = self::tr( $tr, 'Newsletter send %id finished: %sent sent, %failed failed.', $params );
                break;
            case self::TYPE_REPORT:
                $line = self::tr( $tr, 'Newsletter send %id report: %sent sent, %delivered delivered, %bounced bounced, %unsubscribes unsubscribes.', $params );
                break;
            case self::TYPE_PAUSED:
                $line = self::tr( $tr, 'Newsletter send %id paused: %kind rate %rate% (threshold %threshold%), %sent sent.', $params );
                break;
            case self::TYPE_RESUMED:
                $line = self::tr( $tr, 'Newsletter send %id resumed.', $params );
                break;
            default:
                $line = self::tr( $tr, 'Newsletter approval %approval needed for edition %edition, version %version.', $params );
        }

        $path = self::path( $type, $data );
        $adminUrl = rtrim( trim( (string)$adminUrl ), '/' );
        if ( $adminUrl !== '' && $path !== '' )
            $line .= ' ' . $adminUrl . $path;
        return $line;
    }

    private static function known( $type )
    {
        return in_array( $type, array( self::TYPE_FINISHED, self::TYPE_REPORT, self::TYPE_PAUSED, self::TYPE_RESUMED,
            self::TYPE_APPROVAL ), true );
    }

    private static function titleSource( $type )
    {
        switch ( $type )
        {
            case self::TYPE_FINISHED: return 'Newsletter send finished: %edition';
            case self::TYPE_REPORT: return 'Send report: %edition';
            case self::TYPE_PAUSED: return 'Newsletter send paused: %edition';
            case self::TYPE_RESUMED: return 'Newsletter send resumed: %edition';
        }
        return 'Approval needed: %edition';
    }

    /** Admin path of the notification, starting with "/" (the feed keeps only such local links), '' when it has none. */
    private static function path( $type, array $data )
    {
        switch ( $type )
        {
            case self::TYPE_FINISHED:
                return ( isset( $data['report_link'] ) && $data['report_link'] === true ) ? '/newsletter/report/' . self::int( $data, 'send_id' ) : '';
            case self::TYPE_REPORT:
                return '/newsletter/report/' . self::int( $data, 'send_id' );
            case self::TYPE_PAUSED:
            case self::TYPE_RESUMED:
                return '/newsletter/throttle';
        }
        return '/newsletter/approval/' . self::int( $data, 'edition_id' ) . '/' . self::int( $data, 'version' );
    }

    private static function tr( $tr, $source, array $params = array() )
    {
        return call_user_func( $tr, $source, $params );
    }

    private static function int( array $data, $key )
    {
        return isset( $data[$key] ) && is_numeric( $data[$key] ) ? (int)$data[$key] : 0;
    }

    /** Plain integers and a fixed decimal point: the text must not depend on the process locale. */
    private static function num( $value )
    {
        return (string)(int)$value;
    }

    private static function rate( array $data, $key )
    {
        $value = isset( $data[$key] ) && is_numeric( $data[$key] ) ? (float)$data[$key] : 0.0;
        return number_format( $value, 1, '.', '' );
    }

    /** The kind of a pause is exactly "hard" or "complaint"; anything else prints as nothing. */
    private static function kind( array $data )
    {
        $kind = isset( $data['kind'] ) && is_scalar( $data['kind'] ) ? (string)$data['kind'] : '';
        return in_array( $kind, array( 'hard', 'complaint' ), true ) ? $kind : '';
    }

    private static function kindLabel( $tr, $kind )
    {
        if ( $kind === 'hard' )
            return self::tr( $tr, 'hard bounce rate' );
        if ( $kind === 'complaint' )
            return self::tr( $tr, 'complaint rate' );
        return self::tr( $tr, 'rate' );
    }

    private static function label( $name, $id )
    {
        $name = trim( (string)$name );
        return $name !== '' ? $name : '#' . $id;
    }
}
