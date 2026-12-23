<?php
/**
 * File containing the CjwNewsletterSendBrake class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage deliverability
 */

/**
 * One pause of a send by the deliverability brake: what tripped it, the rate and the counts behind it, and whether it
 * was resumed. A send is paused while a row with resumed = 0 exists.
 *
 * Table cjwnl_send_brake (every column is described in doc/schema-4.2.md).
 * Data only: the definition and fetch helpers. The behaviour belongs to the other classes of the area.
 *
 * @package cjw_newsletter
 * @subpackage deliverability
 */
class CjwNewsletterSendBrake extends eZPersistentObject
{
    static function definition()
    {
        return array(
            'fields' => array(
                'id' => array( 'name' => 'Id', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'edition_send_id' => array( 'name' => 'EditionSendId', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'kind' => array( 'name' => 'Kind', 'datatype' => 'string', 'default' => '', 'required' => false ),
                'rate_text' => array( 'name' => 'RateText', 'datatype' => 'string', 'default' => '', 'required' => false ),
                'threshold_text' => array( 'name' => 'ThresholdText', 'datatype' => 'string', 'default' => '', 'required' => false ),
                'sent_count' => array( 'name' => 'SentCount', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'event_count' => array( 'name' => 'EventCount', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'window_start' => array( 'name' => 'WindowStart', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'tripped' => array( 'name' => 'Tripped', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'alerted' => array( 'name' => 'Alerted', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'resumed' => array( 'name' => 'Resumed', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'resumed_by' => array( 'name' => 'ResumedBy', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'note' => array( 'name' => 'Note', 'datatype' => 'string', 'default' => '', 'required' => false ),
            ),
            'keys' => array( 'id' ),
            'increment_key' => 'id',
            'function_attributes' => array(),
            'sort' => array( 'id' => 'desc' ),
            'class_name' => 'CjwNewsletterSendBrake',
            'name' => 'cjwnl_send_brake' );
    }

    /**
     * A new row, not stored yet: the defaults of the definition, overridden by $row.
     *
     * @param array $row field => value
     * @return CjwNewsletterSendBrake
     */
    static function create( array $row = array() )
    {
        $data = array();
        $definition = self::definition();
        foreach ( $definition['fields'] as $name => $field )
            $data[$name] = array_key_exists( $name, $row ) ? $row[$name] : $field['default'];
        unset( $data['id'] );
        return new CjwNewsletterSendBrake( $data );
    }

    /**
     * @param int $id
     * @return CjwNewsletterSendBrake|null
     */
    static function fetch( $id )
    {
        $object = eZPersistentObject::fetchObject( self::definition(), null, array( 'id' => (int)$id ), true );
        return $object ? $object : null;
    }

    /**
     * The newest row of a send that is still paused (resumed = 0).
     *
     * @param int $sendId
     * @return CjwNewsletterSendBrake|null
     */
    static function fetchOpen( $sendId )
    {
        $list = eZPersistentObject::fetchObjectList( self::definition(), null,
            array( 'edition_send_id' => (int)$sendId, 'resumed' => 0 ),
            array( 'id' => 'desc' ), array( 'limit' => 1, 'offset' => 0 ), true );
        return is_array( $list ) && $list ? $list[0] : null;
    }

    /**
     * Every pause that is still open, oldest first.
     *
     * @return CjwNewsletterSendBrake[]
     */
    static function fetchOpenList()
    {
        $list = eZPersistentObject::fetchObjectList( self::definition(), null, array( 'resumed' => 0 ), array( 'id' => 'asc' ), null, true );
        return is_array( $list ) ? $list : array();
    }

    /**
     * Every row of a send, newest first.
     *
     * @param int $sendId
     * @return CjwNewsletterSendBrake[]
     */
    static function fetchListBySend( $sendId )
    {
        return self::fetchList( array( 'edition_send_id' => (int)$sendId ) );
    }

    /**
     * @param array|null $conditions
     * @param int $limit 0 = all
     * @param int $offset
     * @param array|null $sorts field => asc|desc, null = newest id first
     * @return CjwNewsletterSendBrake[]
     */
    static function fetchList( $conditions = null, $limit = 0, $offset = 0, $sorts = null )
    {
        $limits = (int)$limit > 0 ? array( 'limit' => (int)$limit, 'offset' => (int)$offset ) : null;
        $list = eZPersistentObject::fetchObjectList( self::definition(), null, $conditions,
            $sorts === null ? array( 'id' => 'desc' ) : $sorts, $limits, true );
        return is_array( $list ) ? $list : array();
    }

    /**
     * @param array|null $conditions
     * @return int
     */
    static function fetchListCount( $conditions = null )
    {
        return (int)eZPersistentObject::count( self::definition(), $conditions );
    }

    /**
     * @return CjwNewsletterSendBrake[] the rows with these values (index cjwnl_send_brake__edition_send_id), newest id first
     */
    static function fetchListByEditionSendId( $editionSendId, $limit = 0, $offset = 0 )
    {
        return self::fetchList( array( 'edition_send_id' => (int)$editionSendId ), $limit, $offset );
    }
}
