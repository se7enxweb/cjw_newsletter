<?php
/**
 * File containing the CjwNewsletterBrake class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage deliverability
 */

/**
 * The sending brake: decides from the counts of a send whether its hard bounces or complaints are so many that the
 * send has to stop. Pure rules and one count query; recording, alerting and the hooks live elsewhere.
 *
 * @package cjw_newsletter
 * @subpackage deliverability
 */
class CjwNewsletterBrake
{
    /** Item status of a mail that went out (CjwNewsletterEditionSendItem::STATUS_SEND). */
    const ITEM_STATUS_SEND = 1;

    /**
     * Test seam: when set, used instead of the [DeliverabilitySettings] block of cjw_newsletter.ini.
     *
     * @var array|null
     */
    public static $settings = null;

    /**
     * Test seam: the current time of resume().
     *
     * @var int|null
     */
    public static $now = null;

    /**
     * Test seam: callable( int $sendId ): object|null, the open pause row of a send, replacing the database lookup.
     *
     * @var callable|null
     */
    public static $openRow = null;

    /**
     * The brake settings, with defaults for missing or invalid values (a bad number is logged).
     *
     * @return array enabled, minSent, minEvents, hardRate, complaintRate, checkEvery, alertUserIds, alertGroupIds,
     *               alertCreator
     */
    public static function settings()
    {
        $raw = self::$settings;
        if ( $raw === null )
        {
            $raw = array();
            $ini = eZINI::instance( 'cjw_newsletter.ini' );
            foreach ( array( 'Brake', 'BrakeMinSent', 'BrakeMinEvents', 'BrakeHardBounceRate', 'BrakeComplaintRate',
                'BrakeCheckEvery', 'BrakeAlertUserIds', 'BrakeAlertGroupIds', 'BrakeAlertCreator' ) as $name )
            {
                if ( $ini->hasVariable( 'DeliverabilitySettings', $name ) )
                    $raw[$name] = $ini->variable( 'DeliverabilitySettings', $name );
            }
        }

        return array(
            'enabled' => ( isset( $raw['Brake'] ) ? $raw['Brake'] : 'disabled' ) === 'enabled',
            'minSent' => (int)self::number( $raw, 'BrakeMinSent', 200, true ),
            'minEvents' => (int)self::number( $raw, 'BrakeMinEvents', 2, true ),
            'hardRate' => self::number( $raw, 'BrakeHardBounceRate', 5, false ),
            'complaintRate' => self::number( $raw, 'BrakeComplaintRate', 0.3, false ),
            'checkEvery' => max( 1, (int)self::number( $raw, 'BrakeCheckEvery', 50, true ) ),
            'alertUserIds' => self::ids( $raw, 'BrakeAlertUserIds' ),
            'alertGroupIds' => self::ids( $raw, 'BrakeAlertGroupIds' ),
            'alertCreator' => ( isset( $raw['BrakeAlertCreator'] ) ? $raw['BrakeAlertCreator'] : 'enabled' ) !== 'disabled',
        );
    }

    /**
     * Counts the mails of a send in the window that started at $since: sent (went out, or were refused at once) and
     * how many of them bounced hard or were reported as spam.
     *
     * @param CjwNewsletterSegmentDb $db
     * @param int $sendId
     * @param int $since unix time; items processed earlier are not counted
     * @return array sent, hard, complaint (integers)
     */
    public static function counts( CjwNewsletterSegmentDb $db, $sendId, $since )
    {
        $rows = $db->rows(
            'SELECT COUNT(*) AS sent,'
            . " SUM( CASE WHEN bounce_kind = 'hard' THEN 1 ELSE 0 END ) AS hard,"
            . " SUM( CASE WHEN bounce_kind = 'complaint' THEN 1 ELSE 0 END ) AS complaint"
            . ' FROM cjwnl_edition_send_item'
            . ' WHERE edition_send_id = ' . (int)$sendId
            . ' AND processed >= ' . (int)$since
            . " AND ( status = " . self::ITEM_STATUS_SEND . " OR bounce_kind <> '' )"
        );
        $row = $rows ? $rows[0] : array();
        return array(
            'sent' => isset( $row['sent'] ) ? (int)$row['sent'] : 0,
            'hard' => isset( $row['hard'] ) ? (int)$row['hard'] : 0,
            'complaint' => isset( $row['complaint'] ) ? (int)$row['complaint'] : 0,
        );
    }

    /**
     * The start of the measuring window of a send: the time of its last resume, 0 when it was never resumed.
     *
     * @param CjwNewsletterSegmentDb $db
     * @param int $sendId
     * @return int
     */
    public static function windowStart( CjwNewsletterSegmentDb $db, $sendId )
    {
        $rows = $db->rows(
            'SELECT MAX( resumed ) AS since FROM cjwnl_send_brake WHERE edition_send_id = ' . (int)$sendId
            . ' AND resumed > 0'
        );
        return $rows && isset( $rows[0]['since'] ) ? (int)$rows[0]['since'] : 0;
    }

    /**
     * Resumes a paused send: marks its open pause as resumed by the user. Mails sent before this moment no longer
     * count for the send (see windowStart()).
     *
     * @param int $sendId
     * @param int $userId the person who resumes
     * @param string $note why the send is resumed
     * @return bool false when the send has no open pause
     */
    public static function resume( $sendId, $userId, $note )
    {
        $row = self::$openRow !== null ? call_user_func( self::$openRow, (int)$sendId ) : CjwNewsletterSendBrake::fetchOpen( (int)$sendId );
        if ( $row === null )
            return false;
        $row->setAttribute( 'resumed', self::$now !== null ? (int)self::$now : time() );
        $row->setAttribute( 'resumed_by', (int)$userId );
        $row->setAttribute( 'note', mb_substr( trim( (string)$note ), 0, 255 ) );
        $row->store();
        // Telling the editors must never undo or fail the resume.
        if ( class_exists( 'CjwNewsletterNotificationHooks' ) )
            CjwNewsletterNotificationHooks::sendResumed( (int)$sendId, (int)$userId );
        return true;
    }

    /**
     * Resumes on behalf of a request, only when the person may.
     *
     * @param int $sendId
     * @param int $userId
     * @param string $note
     * @param bool $allowed whether the person has the policy newsletter/deliverability
     * @return string denied (nothing changed), none (the send was not paused) or resumed
     */
    public static function resumeRequest( $sendId, $userId, $note, $allowed )
    {
        if ( !$allowed )
            return 'denied';
        return self::resume( $sendId, $userId, $note ) ? 'resumed' : 'none';
    }

    /**
     * The dashboard problems of the paused sends: counts and rates only.
     *
     * @param array[] $pauses rows with edition_send_id, kind, rate_text, sent_count, event_count
     * @return array[] level, code, text, url
     */
    public static function problems( array $pauses )
    {
        $problems = array();
        foreach ( $pauses as $pause )
        {
            $params = array( '%send' => (int)$pause['edition_send_id'], '%rate' => (string)$pause['rate_text'],
                '%events' => (int)$pause['event_count'], '%sent' => (int)$pause['sent_count'] );
            $complaint = $pause['kind'] === 'complaint';
            $hard = 'Send %send is paused: %events of %sent mails (%rate %) bounced hard.';
            $spam = 'Send %send is paused: %events of %sent mails (%rate %) were reported as spam.';
            if ( class_exists( 'ezpI18n', false ) )
                $text = $complaint
                    ? ezpI18n::tr( 'cjw_newsletter/deliverability', 'Send %send is paused: %events of %sent mails (%rate %) were reported as spam.', null, $params )
                    : ezpI18n::tr( 'cjw_newsletter/deliverability', 'Send %send is paused: %events of %sent mails (%rate %) bounced hard.', null, $params );
            else
                $text = strtr( $complaint ? $spam : $hard, $params );
            $problems[] = array( 'level' => 'error', 'code' => 'send_paused', 'text' => $text, 'url' => 'newsletter/throttle' );
        }
        return $problems;
    }

    /**
     * Decides whether the counts trip the brake. Hard bounces are checked before complaints.
     *
     * @param array $counts sent, hard, complaint
     * @param array $settings as returned by settings()
     * @return array|null null, or kind (hard|complaint), rate (percent, one decimal, string), threshold, sent, events
     */
    public static function evaluate( array $counts, array $settings )
    {
        if ( empty( $settings['enabled'] ) )
            return null;

        $sent = isset( $counts['sent'] ) ? (int)$counts['sent'] : 0;
        if ( $sent <= 0 || $sent < $settings['minSent'] )
            return null;

        foreach ( array( 'hard' => 'hardRate', 'complaint' => 'complaintRate' ) as $kind => $key )
        {
            $threshold = $settings[$key];
            $events = isset( $counts[$kind] ) ? (int)$counts[$kind] : 0;
            if ( $threshold <= 0 || $events < $settings['minEvents'] )
                continue;
            if ( 100 * $events / $sent > $threshold )
            {
                return array(
                    'kind' => $kind,
                    'rate' => number_format( 100 * $events / $sent, 1, '.', '' ),
                    'threshold' => $threshold,
                    'sent' => $sent,
                    'events' => $events,
                );
            }
        }
        return null;
    }

    /** A non-negative number from the raw settings, else the default (logged). */
    protected static function number( array $raw, $name, $default, $integer )
    {
        if ( !isset( $raw[$name] ) )
            return $default;
        $value = $raw[$name];
        $pattern = $integer ? '/^\d+$/' : '/^\d+(\.\d+)?$/';
        if ( is_scalar( $value ) && preg_match( $pattern, trim( (string)$value ) ) )
            return $integer ? (int)$value : (float)$value;

        $message = "CjwNewsletterBrake: invalid value for $name in [DeliverabilitySettings], using $default";
        if ( class_exists( 'eZDebug', false ) )
            eZDebug::writeWarning( $message, __METHOD__ );
        return $default;
    }

    /** A list of positive integer ids from the raw settings. */
    protected static function ids( array $raw, $name )
    {
        $ids = array();
        foreach ( isset( $raw[$name] ) ? (array)$raw[$name] : array() as $id )
        {
            if ( is_scalar( $id ) && preg_match( '/^\d+$/', trim( (string)$id ) ) && (int)$id > 0 )
                $ids[] = (int)$id;
        }
        return array_values( array_unique( $ids ) );
    }
}

?>
