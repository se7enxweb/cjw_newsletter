<?php
/**
 * File containing the CjwNewsletterSendReport class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage statistics
 */

/**
 * The report mail of a finished send: the settings, the choice of the sends whose report is due, the claim that
 * makes a send reported only once (a unique marker first, the timestamp second), and the run that mails the report to the editors.
 *
 * @package cjw_newsletter
 * @subpackage statistics
 */
class CjwNewsletterSendReport
{
    /** At most this many reports are made in one run; the rest of a long list is left to later runs. */
    const RUN_LIMIT = 20;

    /** @var CjwNewsletterSegmentDb|null Test seam: the database the due sends are read from. */
    public static $db = null;
    /** @var int|null Test seam: the time of the run. */
    public static $now = null;
    /** @var array|null Test seam: normalized settings replacing the INI. */
    public static $settings = null;
    /** @var callable|null Test seam: function ( int $sendId, int $now ): bool, the claim. */
    public static $claim = null;
    /** @var callable|null Test seam: function ( int $sendId ): ?array with report, url and creator_id; null when the send is gone. */
    public static $reportOf = null;
    /** @var callable|null Test seam: function ( array $settings, int $creatorId ): int[], the recipients. */
    public static $recipients = null;
    /** @var callable|null Test seam: function ( int[] $userIds, string $subject, string $text ): int, the mail. */
    public static $mailer = null;
    /** @var callable|null Test seam: the translator given to text(). */
    public static $translator = null;
    /** @var callable|null Test seam: function ( string $line ), the log. */
    public static $logger = null;

    /** Puts every test seam back to its production value. */
    static function resetSeams()
    {
        self::$db = self::$now = self::$settings = self::$claim = self::$reportOf = null;
        self::$recipients = self::$mailer = self::$translator = self::$logger = null;
    }

    /**
     * The settings of [SendReportSettings] of cjw_newsletter.ini; the defaults when the kernel is not loaded.
     *
     * @return array report, delay_hours, window_hours, user_ids, group_ids, include_creator, top_links
     */
    static function settings()
    {
        $raw = array();
        if ( class_exists( 'eZINI' ) )
        {
            $ini = eZINI::instance( 'cjw_newsletter.ini' );
            if ( $ini->hasGroup( 'SendReportSettings' ) )
                $raw = $ini->group( 'SendReportSettings' );
        }
        return self::normalizeSettings( $raw );
    }

    /**
     * @param array $raw the values of the INI block as read; a value that is missing or out of range gets its default
     * @return array report, delay_hours, window_hours, user_ids, group_ids, include_creator, top_links
     */
    static function normalizeSettings( array $raw )
    {
        $ids = function ( $value ) {
            $result = array();
            foreach ( (array)$value as $id )
            {
                if ( is_scalar( $id ) && preg_match( '/^\s*\d+\s*$/', (string)$id ) && (int)$id > 0 )
                    $result[(int)$id] = (int)$id;
            }
            return array_values( $result );
        };
        return array(
            'report' => isset( $raw['Report'] ) && $raw['Report'] === 'enabled',
            'delay_hours' => self::intInRange( $raw, 'DelayHours', 1, 720, 24 ),
            'window_hours' => self::intInRange( $raw, 'WindowHours', 1, 720, 48 ),
            'user_ids' => $ids( isset( $raw['RecipientUserIds'] ) ? $raw['RecipientUserIds'] : array() ),
            'group_ids' => $ids( isset( $raw['RecipientGroupIds'] ) ? $raw['RecipientGroupIds'] : array() ),
            'include_creator' => !isset( $raw['IncludeCreator'] ) || $raw['IncludeCreator'] === 'enabled',
            'top_links' => self::intInRange( $raw, 'TopLinks', 0, 20, 5 ),
        );
    }

    private static function intInRange( array $raw, $key, $min, $max, $default )
    {
        if ( !isset( $raw[$key] ) || !is_scalar( $raw[$key] ) || !preg_match( '/^\s*\d+\s*$/', (string)$raw[$key] ) )
            return $default;
        $value = (int)$raw[$key];
        return $value >= $min && $value <= $max ? $value : $default;
    }

    /**
     * The sends whose report is due: finished e-mail sends (an empty channel is an old row, so e-mail) that are
     * not a test send and not a step of a welcome series, not yet reported, and ended between now - delay - window (exclusive) and
     * now - delay (inclusive). Oldest first; the rest of a long list is left to later runs.
     *
     * @param CjwNewsletterSegmentDb $db
     * @param int $now
     * @param int $delayHours
     * @param int $windowHours
     * @param int $limit
     * @return int[] ids of cjwnl_edition_send
     */
    static function dueSendIds( CjwNewsletterSegmentDb $db, $now, $delayHours, $windowHours, $limit = 20 )
    {
        $latest = (int)$now - (int)$delayHours * 3600;
        $earliest = $latest - (int)$windowHours * 3600;
        $sql = 'SELECT id FROM cjwnl_edition_send'
            . ' WHERE status = 3'
            . " AND ( channel = '" . $db->quote( 'email' ) . "' OR channel = '' )"
            . ' AND series_step_id = 0 AND test_group_id = 0 AND report_sent = 0'
            . ' AND mailqueue_process_finished <= ' . $latest
            . ' AND mailqueue_process_finished > ' . $earliest
            . ' ORDER BY mailqueue_process_finished ASC, id ASC';
        $ids = array();
        foreach ( $db->rows( $sql, 0, max( 1, (int)$limit ) ) as $row )
            $ids[] = (int)$row['id'];
        return $ids;
    }

    /**
     * The keys of [SendReportSettings] whose value is present but unusable, so that the default is used instead.
     *
     * @param array $raw the values of the INI block as read
     * @return string[] INI keys
     */
    static function invalidKeys( array $raw )
    {
        $bad = array();
        $ranges = array( 'DelayHours' => array( 1, 720 ), 'WindowHours' => array( 1, 720 ), 'TopLinks' => array( 0, 20 ) );
        foreach ( $ranges as $key => $range )
        {
            if ( !isset( $raw[$key] ) || $raw[$key] === '' )
                continue;
            if ( !is_scalar( $raw[$key] ) || !preg_match( '/^\s*\d+\s*$/', (string)$raw[$key] ) || (int)$raw[$key] < $range[0] || (int)$raw[$key] > $range[1] )
                $bad[] = $key;
        }
        foreach ( array( 'Report', 'IncludeCreator' ) as $key )
            if ( isset( $raw[$key] ) && $raw[$key] !== 'enabled' && $raw[$key] !== 'disabled' )
                $bad[] = $key;
        foreach ( array( 'RecipientUserIds', 'RecipientGroupIds' ) as $key )
        {
            foreach ( isset( $raw[$key] ) ? (array)$raw[$key] : array() as $id )
            {
                if ( $id === '' )
                    continue;
                if ( !is_scalar( $id ) || !preg_match( '/^\s*\d+\s*$/', (string)$id ) || (int)$id <= 0 )
                {
                    $bad[] = $key;
                    break;
                }
            }
        }
        return $bad;
    }

    /**
     * Claims a send for its report in two steps. First a unique negative marker is written while the column is 0
     * and read back: only the run whose marker is stored goes on (a timestamp would not do, two runs in the same
     * second write the same value). Then the marker is replaced by the timestamp. A marker is never 0, so a
     * claimed send is not due again. A claim is never released, so a report is never mailed twice; a run that
     * dies between the two steps leaves the send claimed and it is not retried.
     *
     * @param int $sendId
     * @param int $now
     * @return bool this run holds the claim
     */
    static function claim( $sendId, $now )
    {
        if ( self::$claim !== null )
            return (bool)call_user_func( self::$claim, (int)$sendId, (int)$now );
        $db = eZDB::instance();
        $marker = -random_int( 1, 2147483647 );
        $db->query( 'UPDATE cjwnl_edition_send SET report_sent = ' . $marker . ' WHERE id = ' . (int)$sendId . ' AND report_sent = 0' );
        $rows = $db->arrayQuery( 'SELECT report_sent FROM cjwnl_edition_send WHERE id = ' . (int)$sendId );
        if ( !isset( $rows[0]['report_sent'] ) || (int)$rows[0]['report_sent'] !== $marker )
            return false;
        $db->query( 'UPDATE cjwnl_edition_send SET report_sent = ' . (int)$now . ' WHERE id = ' . (int)$sendId . ' AND report_sent = ' . $marker );
        return true;
    }

    /**
     * Mails the report of every send that is due.
     *
     * @param object|null $cli console output with output( $text ), or null
     * @param bool $dryRun only count what is due: nothing is claimed or sent
     * @param int|null $now the time of the run, null for the current time
     * @return array due, sent (sends whose report went out), no_recipient, failed
     */
    static function runDue( $cli = null, $dryRun = false, $now = null )
    {
        $totals = array( 'due' => 0, 'sent' => 0, 'no_recipient' => 0, 'failed' => 0 );
        $say = function ( $line ) use ( $cli ) {
            if ( is_object( $cli ) )
                $cli->output( $line );
        };

        if ( self::$settings !== null )
        {
            $settings = self::$settings;
        }
        else
        {
            $settings = self::settings();
            if ( class_exists( 'eZINI' ) )
            {
                $ini = eZINI::instance( 'cjw_newsletter.ini' );
                $invalid = $ini->hasGroup( 'SendReportSettings' ) ? self::invalidKeys( $ini->group( 'SendReportSettings' ) ) : array();
                if ( $invalid )
                    self::log( 'send report: unusable values in [SendReportSettings] ' . implode( ', ', $invalid ) . ', the defaults are used' );
            }
        }
        if ( !$settings['report'] )
        {
            if ( $dryRun )
                $say( 'Send report: the report is off ([SendReportSettings] Report=disabled)' );
            return $totals;
        }

        $now = $now !== null ? (int)$now : ( self::$now !== null ? (int)self::$now : time() );
        $db = self::$db !== null ? self::$db : new CjwNewsletterSegmentEzDb();
        $ids = self::dueSendIds( $db, $now, $settings['delay_hours'], $settings['window_hours'], self::RUN_LIMIT );
        $totals['due'] = count( $ids );
        if ( $dryRun )
        {
            foreach ( $ids as $id )
            {
                $n = 0;
                try
                {
                    $data = self::reportData( $id );
                    if ( $data !== null )
                        $n = count( (array)self::resolveRecipients( $settings, (int)$data['creator_id'] ) );
                }
                catch ( Throwable $e )
                {
                    self::log( 'send report: dry run, send ' . $id . ' could not be read: ' . get_class( $e ) . ': ' . $e->getMessage() );
                }
                $say( 'Send report: send ' . $id . ' is due, ' . $n . ' recipient(s)' );
            }
            return $totals;
        }

        foreach ( $ids as $id )
        {
            try
            {
                if ( !self::claim( $id, $now ) )
                    continue;
                $data = self::reportData( $id );
                if ( $data === null )
                {
                    $totals['failed']++;
                    self::log( 'send report: send ' . $id . ' could not be read, no report was sent' );
                    continue;
                }
                $recipients = self::resolveRecipients( $settings, (int)$data['creator_id'] );
                if ( !$recipients )
                {
                    $totals['no_recipient']++;
                    self::log( 'send report: no recipient for send ' . $id . ', no report was sent' );
                    continue;
                }
                // The notification service takes the report when it can; the mail is the way without it.
                if ( class_exists( 'CjwNewsletterNotificationHooks' )
                    && CjwNewsletterNotificationHooks::sendReport( $id, (array)$data['report'], $recipients ) )
                {
                    $totals['sent']++;
                    $say( 'Send report: send ' . $id . ' reported by notification to ' . count( $recipients ) . ' editor(s)' );
                    continue;
                }
                $mail = self::text( $data['report'], $data['url'], self::translator(), $settings['top_links'] );
                $count = self::$mailer !== null
                    ? (int)call_user_func( self::$mailer, $recipients, $mail['subject'], $mail['text'] )
                    : (int)CjwNewsletterEditorMail::send( $recipients, $mail['subject'], $mail['text'] );
                if ( $count > 0 )
                {
                    $totals['sent']++;
                    $say( 'Send report: send ' . $id . ' reported to ' . $count . ' editor(s)' );
                }
                else
                {
                    $totals['failed']++;
                    self::log( 'send report: no mail could be sent for send ' . $id );
                }
            }
            catch ( Throwable $e )
            {
                $totals['failed']++;
                self::log( 'send report: send ' . $id . ' failed: ' . get_class( $e ) . ': ' . $e->getMessage() );
            }
        }
        return $totals;
    }

    /** @return array|null report, url and creator_id of a send; null when the send does not exist */
    protected static function reportData( $sendId )
    {
        if ( self::$reportOf !== null )
            return call_user_func( self::$reportOf, (int)$sendId );
        $send = CjwNewsletterEditionSend::fetch( (int)$sendId );
        if ( !is_object( $send ) )
            return null;
        $path = '/newsletter/report/' . (int)$sendId;
        eZURI::transformURI( $path, false, 'relative' );
        return array(
            'creator_id' => (int)$send->attribute( 'creator_id' ),
            'url' => ( class_exists( 'expMailToken' ) ? expMailToken::baseURL() : 'http://' . eZSys::hostname() ) . $path,
            'report' => CjwNewsletterStatisticsReport::send( $send ) );
    }

    protected static function resolveRecipients( array $settings, $creatorId )
    {
        if ( self::$recipients !== null )
            return call_user_func( self::$recipients, $settings, (int)$creatorId );
        return CjwNewsletterEditorRecipients::resolve( $settings['user_ids'], $settings['group_ids'],
            $settings['include_creator'] ? (int)$creatorId : 0, 'statistics' );
    }

    protected static function translator()
    {
        if ( self::$translator !== null )
            return self::$translator;
        return function ( $source, $params ) {
            return ezpI18n::tr( 'cjw_newsletter/statistics', $source, null, $params );
        };
    }

    protected static function log( $line )
    {
        if ( self::$logger !== null )
            call_user_func( self::$logger, $line );
        elseif ( class_exists( 'CjwNewsletterLog' ) )
            CjwNewsletterLog::writeError( $line, 'CjwNewsletterSendReport', 'report' );
    }

    /**
     * The subject and the plain text of the report mail of one send. Only counts and the names of the edition
     * and the list go in, never a subscriber address or name.
     *
     * @param array $report the array of CjwNewsletterStatisticsReport::send(); its links are expected sorted by clicks, most clicked first
     * @param string $reportUrl absolute URL of the live report page
     * @param callable $tr function ( $source, $params ) returning the translated text with the %name parameters
     *        substituted; in production ezpI18n::tr( 'cjw_newsletter/statistics', $source, null, $params )
     * @param int $topLinks how many of the most clicked links to list; 0 leaves the section out
     * @return array subject, text
     */
    static function text( array $report, $reportUrl, $tr, $topLinks = 5 )
    {
        $edition = $report['edition']['name'];
        $list = $report['list']['name'];
        $rate = function ( $value ) {
            return sprintf( '%.1F', $value );
        };
        $count = function ( $source, $value, $rateValue = null ) use ( $tr, $rate ) {
            $params = array( '%count' => (int)$value );
            if ( $rateValue !== null )
                $params['%rate'] = $rate( $rateValue );
            return call_user_func( $tr, $source, $params );
        };

        $lines = array(
            call_user_func( $tr, 'Edition: %edition', array( '%edition' => $edition ) ),
            call_user_func( $tr, 'List: %list', array( '%list' => $list ) ),
            call_user_func( $tr, 'Send finished: %time', array( '%time' => date( 'Y-m-d H:i', (int)$report['finished'] ) ) ),
            call_user_func( $tr, 'These figures are as of this report and can still change. The live report page shows the current state.', array() ),
            '',
            $count( 'Sent: %count', $report['sent'] ),
            $count( 'Delivered: %count', $report['delivered'] ),
            $count( 'Bounced: %count (%rate%)', $report['bounced'], $report['bounce_rate'] ),
            $count( 'Unsubscribes since the send: %count (%rate%)', $report['unsubscribes'], $report['unsubscribe_rate'] ),
            '',
        );

        $mode = (int)$report['tracking_mode'];
        if ( $mode === 2 )
        {
            $lines[] = $count( 'Unique opens: %count (%rate%)', $report['unique_opens'], $report['open_rate'] );
            $lines[] = $count( 'Unique clicks: %count (%rate%)', $report['unique_clicks'], $report['click_rate'] );
        }
        elseif ( $mode === 1 )
        {
            $lines[] = $count( 'Opens: %count', $report['opens'] );
            $lines[] = $count( 'Clicks: %count', $report['clicks'] );
            $lines[] = call_user_func( $tr, 'Unique opens and clicks are counted only for subscribers who agreed to statistics.', array() );
        }
        else
        {
            $lines[] = call_user_func( $tr, 'Opens and clicks were not counted for this send.', array() );
        }

        $shown = array();
        if ( $mode > 0 && (int)$topLinks > 0 && !empty( $report['links'] ) )
        {
            foreach ( $report['links'] as $link )
            {
                if ( (int)$link['clicks'] <= 0 )
                    continue;
                $url = (string)$link['url'];
                if ( mb_strlen( $url ) > 100 )
                    $url = mb_substr( $url, 0, 99 ) . "\xE2\x80\xA6";
                $shown[] = call_user_func( $tr, '%url: %clicks clicks', array( '%url' => $url, '%clicks' => (int)$link['clicks'] ) );
                if ( count( $shown ) >= (int)$topLinks )
                    break;
            }
        }
        if ( $shown )
        {
            $lines[] = '';
            $lines[] = call_user_func( $tr, 'Top links', array() );
            $lines = array_merge( $lines, $shown );
        }

        $lines[] = '';
        $lines[] = call_user_func( $tr, 'Report: %url', array( '%url' => $reportUrl ) );

        return array(
            'subject' => call_user_func( $tr, 'Report: %edition (%list)', array( '%edition' => $edition, '%list' => $list ) ),
            'text' => implode( "\n", $lines ) . "\n",
        );
    }
}
