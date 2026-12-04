<?php
/**
 * File containing the CjwNewsletterEditionSend class
 *
 * @copyright Copyright (C) 2007-2012 CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur. All rights reserved.
 * @license http://ez.no/licenses/gnu_gpl GNU GPL v2
 * @version //autogentag//
 * @package cjw_newsletter
 * @filesource
 */
/**
 * Class description here
 *
 * @version //autogentag//
 * @package cjw_newsletter
 */
class CjwNewsletterEditionSend extends eZPersistentObject
{
    const STATUS_WAIT_FOR_SCHEDULE = 4;
    const STATUS_WAIT_FOR_PROCESS = 0;
    const STATUS_MAILQUEUE_CREATED = 1;
    const STATUS_MAILQUEUE_PROCESS_STARTED = 2;
    const STATUS_MAILQUEUE_PROCESS_FINISHED = 3;
    const STATUS_ABORT = 9;

    /**
     *
     * @param unknown_type $row
     * @return void
     */
    function CjwNewsletterEditionSend( $row )
    {
        $this->eZPersistentObject( $row );
    }

    /**
     * @return void
     */
    static function definition()
    {
        return array( 'fields' => array( 'id' => array( 'name' => 'Id',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => true ),

                                         'edition_contentobject_id' => array( 'name' => 'EditionContentObjectId',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => true ),
                                         'edition_contentobject_version' => array( 'name' => 'EditionContentObjectVersion',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => true ),
                                         'list_contentobject_id' => array( 'name' => 'ListContentObjectId',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => true ),
                                         'list_contentobject_version' => array( 'name' => 'ListContentObjectVersion',
                                                                'datatype' => 'integer',
                                                                'default' => 0,
                                                                'required' => true ),
                                         'list_is_virtual' => array( 'name' => 'ListIsVirtual',
                                                                        'datatype' => 'Integer',
                                                                        'default' => 0,
                                                                        'required' => true ),
                                         'siteaccess' => array( 'name' => 'SiteAccess',
                                                        'datatype' => 'string',
                                                        'default' => '',
                                                        'required' => true ),
                                         'output_format_array_string' => array( 'name' => 'OutputFormatArrayString',
                                                        'datatype' => 'string',
                                                        'default' => '',
                                                        'required' => true ),
                                         'creator_id' => array( 'name' => 'CreatorId',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => true ),
                                         'created' => array( 'name' => 'Created',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => true ),
                                         'mailqueue_created' => array( 'name' => 'MailQueueCreated',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => false ),
                                         'mailqueue_process_scheduled' => array( 'name' => 'MailQueueProcessScheduled',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => false ),
                                         'mailqueue_process_started' => array( 'name' => 'MailQueueProcessStarted',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => false ),
                                         'mailqueue_process_finished' => array( 'name' => 'MailQueueProcessFinished',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => false ),
                                         'mailqueue_process_aborted' => array( 'name' => 'MailQueueProcessAborted',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => false ),
                                         'status' => array( 'name' => 'Status',
                                                        'datatype' => 'integer',
                                                        'default' => 0,
                                                        'required' => true ),
                                         'output_xml' => array( 'name' => 'OutputXml',
                                                        'datatype' => 'string',
                                                        'default' => '',
                                                        'required' => true ),
                                         'hash' => array( 'name' => 'Hash',
                                                                'datatype' => 'string',
                                                                'default' => '',
                                                                'required' => true ),
                                         'email_sender' => array( 'name' => 'EmailSender',
                                                        'datatype' => 'string',
                                                        'default' => '',
                                                        'required' => true ),
                                         'email_sender_name' => array( 'name' => 'EmailSenderName',
                                                        'datatype' => 'string',
                                                        'default' => '',
                                                        'required' => true ),
                                         'email_reply_to' => array( 'name' => 'EmailReplyTo',
                                                                   'datatype' => 'string',
                                                                   'default' => '',
                                                                   'required' => true ),
                                         'email_return_path' => array( 'name' => 'EmailReturnPath',
                                                                   'datatype' => 'string',
                                                                   'default' => '',
                                                                   'required' => true ),
                                         'personalize_content' => array( 'name' => 'PersonalizeContent',
                                                                                        'datatype' => 'Integer',
                                                                                        'default' => 0,
                                                                                        'required' => false ),
                                         // cjw_newsletter 4.2.0 (doc/schema-4.2.md)
                                         'skin_name' => array( 'name' => 'SkinName', 'datatype' => 'string', 'default' => '', 'required' => false ), // N3
                                         'channel' => array( 'name' => 'Channel', 'datatype' => 'string', 'default' => 'email', 'required' => false ), // N5
                                         'schedule_id' => array( 'name' => 'ScheduleId', 'datatype' => 'integer', 'default' => 0, 'required' => false ), // N2
                                         'tracking_mode' => array( 'name' => 'TrackingMode', 'datatype' => 'integer', 'default' => 0, 'required' => false ), // N4
                                         'ab_test_id' => array( 'name' => 'AbTestId', 'datatype' => 'integer', 'default' => 0, 'required' => false ), // N4
                                         'test_group_id' => array( 'name' => 'TestGroupId', 'datatype' => 'integer', 'default' => 0, 'required' => false ), // N1
                                         'throttle_transport' => array( 'name' => 'ThrottleTransport', 'datatype' => 'string', 'default' => '', 'required' => false ), // N1
                                         // cjw_newsletter 4.3.0
                                         'segment_id' => array( 'name' => 'SegmentId', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                                         'series_step_id' => array( 'name' => 'SeriesStepId', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                                         // cjw_newsletter 5.3.0
                                         'report_sent' => array( 'name' => 'ReportSent', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                                                                                           ),


                      'keys' => array( 'id' ),
                      'increment_key' => 'id',
                      'function_attributes' => array( 'send_items_statistic' => 'getSendItemsStatistic',
                                                      'output_format_array' => 'getOutputFormatArray',
                                                      'queue_state' => 'getQueueState' ),
                      'class_name' => 'CjwNewsletterEditionSend',
                      'name' => 'cjwnl_edition_send' );
    }

    /**
     * Create new CjwNewsletterEditionSend object
     *
     * @param CjwNewsletterEdition $editionObject
     * @return object
     */
    static function create( CjwNewsletterEdition $editionObject, $schedule = null )
    {

        $editionContentObjectId = $editionObject->attribute('contentobject_id');
        $editionContentObjectVersion = $editionObject->attribute('contentobject_attribute_version');

        $user = eZUser::currentUser();
        $creatorId = $user->attribute( 'contentobject_id' );

        // $outputXml = '<xml>hali hallo</xml>';

        $outputXml = $editionObject->createOutputXml();

        $listAttributeContent = $editionObject->attribute( 'list_attribute_content' );
        $listContentObjectId = $listAttributeContent->attribute( 'contentobject_id' );
        $listContentObjectVersion = $listAttributeContent->attribute( 'contentobject_attribute_version' );
        $listIsVirtual = $listAttributeContent->attribute( 'is_virtual' );

        $outputFormatArrayString = $listAttributeContent->attribute( 'output_format_array_string' );

        $mainSiteAccess = $listAttributeContent->attribute( 'main_siteaccess' );

        $emailSender = $listAttributeContent->attribute( 'email_sender' );
        $emailSenderName = $listAttributeContent->attribute( 'email_sender_name' );
        $emailReplyTo = $listAttributeContent->attribute( 'email_reply_to' );
        $emailReturnPath = $listAttributeContent->attribute( 'email_return_path' );


        $personalizeContent = $listAttributeContent->attribute( 'personalize_content' );

        $rows = array(
                            'list_contentobject_id' => $listContentObjectId,
                            'list_contentobject_version' => $listContentObjectVersion,
                            'list_is_virtual' => $listIsVirtual,
                            'edition_contentobject_id' => $editionContentObjectId,
                            'edition_contentobject_version' => $editionContentObjectVersion,
                            'siteaccess' => $mainSiteAccess,
                            'output_format_array_string' => $outputFormatArrayString,
                            'created' => time(),
                            'creator_id' => $creatorId,
                            'status' => CjwNewsletterEditionSend::STATUS_WAIT_FOR_SCHEDULE,
                            'mailqueue_process_scheduled' => is_null($schedule) ? time() : $schedule,
                            'output_xml' => $outputXml,
                            'hash' => CjwNewsletterUtils::generateUniqueMd5Hash( $listContentObjectId. $editionContentObjectId. $editionContentObjectVersion ),
                            'email_sender' => $emailSender,
                            'email_sender_name' => $emailSenderName,
                            'email_reply_to' => $emailReplyTo,
                            'email_return_path' => $emailReturnPath,
                            'personalize_content' => $personalizeContent
                            );

        $object = new CjwNewsletterEditionSend( $rows );
        return $object;
    }

    /**
     * (non-PHPdoc)
     * @see kernel/classes/eZPersistentObject#setAttribute($attr, $val)
     */
    function setAttribute( $attr, $value )
    {

        switch ( $attr )
        {
            case 'status':
            {
                if ( $value === CjwNewsletterEditionSend::STATUS_MAILQUEUE_CREATED )
                {
                    $this->setAttribute('mailqueue_created', time() );

                }
                elseif ( $value === CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_STARTED )
                {
                    $this->setAttribute('mailqueue_process_started', time() );
                }
                elseif ( $value === CjwNewsletterEditionSend::STATUS_MAILQUEUE_PROCESS_FINISHED )
                {
                    $this->setAttribute('mailqueue_process_finished', time() );
                }
                elseif ( $value === CjwNewsletterEditionSend::STATUS_ABORT )
                {
                    $this->setAttribute('mailqueue_process_aborted', time() );
                }
                return eZPersistentObject::setAttribute( $attr, $value );
            } break;
            default:
                return eZPersistentObject::setAttribute( $attr, $value );
        }

    }

    /**
     * Set modified Date of the edtion object, so you can sort by in the admin interface
     *
     * @return void
     */
    function setEditionObjectModified()
    {
        $object = eZContentObject::fetch( $this->attribute('edition_contentobject_id') );
        if ( is_object( $object ) )
        {
            $object->setAttribute( 'modified', time() );
            $object->store();
        }
    }

    /**
     * reimplementation
     * update edtionObject modified date, so you can sort_by in admin interface
     *
     * @param unknown_type $fieldFilters
     * @return void
     */
    function store( $fieldFilters = null )
    {
        $this->setEditionObjectModified();
        parent::storeObject( $this, $fieldFilters );
    }


    // fetch funktionen
    // ######################################

    /**
     * Fetch all send_objects for a editionid and editionversionid
     *
     * @param unknown_type $editionContentobjectId
     * @param unknown_type $editionContentOjbectVersion
     * @param boolean $asObject
     * @return array
     */
    static function fetchByEditionContentObjectIdVersion( $editionContentobjectId, $editionContentOjbectVersion, $asObject = true  )
    {
        $objectList = eZPersistentObject::fetchObjectList(
                        CjwNewsletterEditionSend::definition(),
                        null,
                        array( 'edition_contentobject_id' => $editionContentobjectId,
                               'edition_contentobject_version' => $editionContentOjbectVersion  ),
                        null,
                        null,
                        $asObject
                        );

        return $objectList;
    }

    /**
     * Fetch a send object by hash
     *
     * @param array $editionSendHash
     * @param boolean $asObject
     * @return array
     */
    static function fetchByHash( $editionSendHash, $asObject = true )
    {
        $objectList = eZPersistentObject::fetchObjectList(
                        CjwNewsletterEditionSend::definition(),
                        null,
                        array( 'hash' => $editionSendHash ),
                        null,
                        null,
                        $asObject
                        );

        if ( count( $objectList ) > 0 )
            return $objectList[0];
    }

    /**
     * Fetch all send_objects for a editionid
     *
     * @param unknown_type $editionContentobjectId
     * @param boolean $asObject
     * @return array
     */
    static function fetchByEditionContentObjectId( $editionContentobjectId, $asObject = true )
    {
        $objectList = eZPersistentObject::fetchObjectList(
                        CjwNewsletterEditionSend::definition(),
                        null,
                        array( 'edition_contentobject_id' => $editionContentobjectId ),
                        null,
                        null,
                        $asObject
                        );

        return $objectList;
    }

    /**
     * Fetch all send_objects for an  editionContentOjbectId with send_status
     * ignore version
     *
     * @param unknown_type $editionContentobjectId
     * @param array $sendStatusArray
     * @param boolean $asObject
     * @return array
     */
    static function fetchByEditionContentObjectIdAndStatus( $editionContentobjectId, $sendStatusArray, $asObject = true  )
    {
        $objectList = eZPersistentObject::fetchObjectList(
                        CjwNewsletterEditionSend::definition(),
                        null,
                        array( 'edition_contentobject_id' => $editionContentobjectId,
                               'status' => array( $sendStatusArray ) ), // array( array( s1, s3 ) ) =>  status in ( s1, s2 ) )
                        null,
                        null,
                        $asObject
                        );

        return $objectList;
    }

    /**
     * Fetch all send_objects for an  editionContentOjbectId + version with send_status
     *
     * @param integer $editionContentobjectId
     * @param unknown_type $editionContentOjbectVersion
     * @param array $sendStatusArray
     * @param boolean $asObject
     * @return array
     */
    static function fetchByEditionContentObjectIdVersionAndStatus( $editionContentobjectId, $editionContentOjbectVersion, $sendStatusArray, $asObject = true  )
    {
        $objectList = eZPersistentObject::fetchObjectList(
                        CjwNewsletterEditionSend::definition(),
                        null,
                        array( 'edition_contentobject_id' => $editionContentobjectId,
                               'edition_contentobject_version' => $editionContentOjbectVersion,
                               'status' => array( $sendStatusArray ) ), // array( array( s1, s3 ) ) =>  status in ( s1, s2 ) )
                        null,
                        null,
                        $asObject
                        );

        return $objectList;
    }

    /**
     * Fetch all newsletter send objects whith status
     *
     * @param array $status
     * @param bool $asObject
     * @return array
     */
    public static function fetchEditionSendListByStatus( array $sendStatusArray, $asObject = true )
    {
         $objectList = eZPersistentObject::fetchObjectList(
                        CjwNewsletterEditionSend::definition(),
                        null,
                        array( 'status' =>array( $sendStatusArray ) ), // array( array( s1, s3 ) ) =>  status in ( s1, s2 ) )
                        null,
                        null,
                        $asObject
                        );

        return $objectList;
    }

    /**
     * Statistic data about sending process
     *
     * @return array
     */
    function getSendItemsStatistic()
    {
        $editionSendId = $this->attribute('id');
        $itemsCount = CjwNewsletterEditionSendItem::fetchListBySendIdAndStatusCount( $editionSendId, false );
        $itemsNotSend = CjwNewsletterEditionSendItem::fetchListBySendIdAndStatusCount( $editionSendId, CjwNewsletterEditionSendItem::STATUS_NEW );
        $itemsSend = CjwNewsletterEditionSendItem::fetchListBySendIdAndStatusCount( $editionSendId, CjwNewsletterEditionSendItem::STATUS_SEND  );
        $itemsSending = CjwNewsletterEditionSendItem::fetchListBySendIdAndStatusCount( $editionSendId, CjwNewsletterEditionSendItem::STATUS_SENDING );
        $itemsUnknown = CjwNewsletterEditionSendItem::fetchListBySendIdAndStatusCount( $editionSendId, CjwNewsletterEditionSendItem::STATUS_UNKNOWN );
        $itemsBounced = CjwNewsletterEditionSendItem::fetchBounceCountByEditionSendId ( $editionSendId );

        return self::statisticFrom( $itemsCount, $itemsNotSend, $itemsSend, $itemsSending, $itemsUnknown, $itemsBounced );
    }

    /**
     * The figures of a send from its item counts. Items being sent (claimed by a batch) and items of unknown outcome
     * are counted on their own; everything else that is neither new nor sent is aborted.
     *
     * @return array items_count, items_not_send, items_send, items_abort, items_send_in_percent, items_bounced,
     *         items_sending, items_unknown
     */
    static function statisticFrom( $count, $new, $sent, $sending, $unknown, $bounced )
    {
        $count = (int)$count;
        $sent = (int)$sent;
        return array( 'items_count' => $count,
                      'items_not_send' => (int)$new,
                      'items_send' => $sent,
                      'items_abort' => $count - (int)$new - $sent - (int)$sending - (int)$unknown,
                      // catch division by zero
                      'items_send_in_percent' => $count > 0 ? round( $sent / $count * 100, 1 ) : 0,
                      'items_bounced' => (int)$bounced,
                      'items_sending' => (int)$sending,
                      'items_unknown' => (int)$unknown );
    }

    /**
     * @param array $statistic statisticFrom()
     * @return bool no item is new or being sent: every item is sent, aborted or of unknown outcome
     */
    static function completeFrom( array $statistic )
    {
        return $statistic['items_count'] == $statistic['items_send'] + $statistic['items_abort'] + $statistic['items_unknown'];
    }

    /**
     * @return bool the send has nothing left to send (see completeFrom())
     */
    function isComplete()
    {
        return self::completeFrom( $this->getSendItemsStatistic() );
    }

    /**
     * @return array the queue state of the send for the statistic templates (CjwNewsletterQueueDelivery::sendState())
     */
    function getQueueState()
    {
        return CjwNewsletterQueueDelivery::sendState( $this );
    }

    /**
     * Returns available outputformats
     * array( id => name )
     * zb. array['0'] = 'html'
     *
     * @return array
     */
    function getOutputFormatArray()
    {
        $availableOutputFormatArray = CjwNewsletterList::getAvailableOutputFormatArray();

        $outputFormatArray = CjwNewsletterList::stringToArray( eZPersistentObject::attribute( 'output_format_array_string' ) );

        $newOutputFormatArrayWithNames = array();
        foreach ( $outputFormatArray as $outputFormatId )
        {
            if ( array_key_exists( $outputFormatId, $availableOutputFormatArray ) )
                $newOutputFormatArrayWithNames[ $outputFormatId ] = $availableOutputFormatArray[ $outputFormatId ];
        }

        return $newOutputFormatArrayWithNames;
    }

    /**
     * Return an array  arr['text']=emailtext
     *                  arr['html']=htmlpart
     *
     * extrakt from outputXml
     *
     * @return array
     */
    function getParsedOutputXml( $mode = 'anonymous' )
    {
        $resultArray = self::parseOutputXmlString( $this->attribute( 'output_xml' ) );
        // 4.2.0: the parts of the "newsletter condition" tag. The runner's renderer (CjwNewsletterRenderingHooks)
        // resolves them per subscriber from the raw output; everyone else (the web archive) gets them resolved
        // without a subscriber
        if ( $mode !== 'raw' && class_exists( 'CjwNewsletterRendering' ) )
        {
            $context = array( 'mode' => $mode === 'all' ? 'all' : 'anonymous', 'list_id' => (int)$this->attribute( 'list_contentobject_id' ),
                              'language' => CjwNewsletterRendering::mainLanguage( CjwNewsletterRendering::listOfSend( $this ) ) );
            foreach ( $resultArray as $id => $format )
            {
                $format['contentobject_id'] = (int)$this->attribute( 'edition_contentobject_id' );
                $resolved = CjwNewsletterRendering::resolveOutputArray( $format, $context );
                unset( $resolved['contentobject_id'] );
                $resultArray[$id] = $resolved;
            }
        }
        return $resultArray;
    }

    /**
     * Whether the rendered edition of this send has content in any output format. A list whose main siteaccess
     * renders nothing (one that reads another database) gives a send without content.
     *
     * @return bool
     */
    function hasContent()
    {
        foreach ( self::parseOutputXmlString( $this->attribute( 'output_xml' ) ) as $format )
        {
            if ( isset( $format['body'] ) && ( trim( (string)$format['body']['html'] ) !== '' || trim( (string)$format['body']['text'] ) !== '' ) )
                return true;
        }
        return false;
    }

    /**
     * The output formats of an output XML (output_xml of a send, or of an output in another language).
     *
     * @param string $xmlString
     * @return array output format id => hash( subject, ez_root, ez_url, html_mail_image_include, body: hash( html, text ) )
     */
    static function parseOutputXmlString( $xmlString )
    {

        $resultArray = array();

        $subject = 'subject';
        $html = 'html';
        $text = 'text';

        $doc = new DOMDocument();
        // an empty or damaged output_xml has no output formats
        if ( trim( (string)$xmlString ) === '' || !@$doc->loadXML( $xmlString ) )
        {
            return $resultArray;
        }

        // first to create a list of categories
        $outputFormatArray = array();
        $xmlOutputFormats = $doc->getElementsByTagName( 'output_formats' )->item(0);
        if ( !$xmlOutputFormats )
        {
            return $resultArray;
        }

        foreach ( $xmlOutputFormats->getElementsByTagName( 'output_format' ) as $outputFormatNode )
        {
            // notice how we get attributes
            $outputFormatId = $outputFormatNode->getAttribute( 'id' );
            $contentType = $outputFormatNode->getAttribute( 'content_type' );
            $subject = $outputFormatNode->getAttribute( 'subject' );

            // TODO check if ez_root and ez_url exists;
            $ezRoot = $outputFormatNode->getAttribute( 'ez_root' );
            $ezUrl = $outputFormatNode->getAttribute( 'ez_url' );

            // TODO check if html_mail_image_include include in xml
            $htmlMailImageInclude = 0;
            $htmlMailImageInclude = (int) $outputFormatNode->getAttribute( 'html_mail_image_include' );

            $html = '';
            $text = '';

            // <main_template>
            $mainTemplateNode = $outputFormatNode->getElementsByTagName( 'main_template' )->item(0);

            // <type name="html"> <type name="text">
            foreach ( $mainTemplateNode ? $mainTemplateNode->getElementsByTagName( 'type' ) : array() as $typeNode )
            {
                $typeName = $typeNode->getAttribute( 'name' );
                switch ( $typeName )
                {
                    case 'html':
                        $html = $typeNode->nodeValue;
                        break;
                    case 'text':
                        $text = $typeNode->nodeValue;
                        break;
                }
            }

            $resultArray[ $outputFormatId ]['subject'] = $subject;
            $resultArray[ $outputFormatId ]['ez_root'] = $ezRoot;
            $resultArray[ $outputFormatId ]['ez_url'] = $ezUrl;
            $resultArray[ $outputFormatId ]['html_mail_image_include'] = $htmlMailImageInclude;


            $resultArray[ $outputFormatId ]['body'] = array( 'html' => $html,
                                                             'text' => $text );
        }
        return $resultArray;
    }

    /**
     * Return userobject by id
     *
     * @param integer $id
     * @return object
     */
    static function fetch( $id )
    {
        $object = eZPersistentObject::fetchObject(
                            CjwNewsletterEditionSend::definition(),
                            null,
                            array( 'id' => $id ),
                            true
                            );

        return $object;
    }

    /**
     * Set status for editionsend and all editionsenditems on ABORT(9), so these will
     * ignore by the cronjob
     *
     * @return SQL Command
     */
    function abortAllSendItems()
    {
        // all sendObject Items auf 9 setzen
        $editionSendId = $this->attribute('id');

        $db = eZDB::instance();
        $editionSendItemStatusAbort = CjwNewsletterEditionSendItem::STATUS_ABORT;
        // plain identifiers and no trailing semicolon: backticks are MySQL's
        // alone and Oracle refuses a statement ending in ";"
        $editionSendItemStatusAbort = (int) $editionSendItemStatusAbort;
        $editionSendId = (int) $editionSendId;
        $query = "UPDATE cjwnl_edition_send_item SET status = $editionSendItemStatusAbort
                  WHERE edition_send_id = $editionSendId
                  AND status = 0";

        $updateResult = $db->query( $query );

        // sendObject->set status on 9
        $this->setAttribute( 'status', CjwNewsletterEditionSend::STATUS_ABORT );
        $this->store();

        return $updateResult;
    }


    /**
    * @see in cronjob create
    *
    * should handle the correct fetch of subscripers static + virtual
    *
    */
    function getSubscriptionObjectArray( $subscriptionStatus = CjwNewsletterSubscription::STATUS_APPROVED,
                                         $limit = 0,
                                         $offset = 0 )
    {
        $listContentObjectId = $this->attribute( 'list_contentobject_id' );
        $listContentObjectVersion = $this->attribute( 'list_contentobject_version' );
        $listIsVirtual = $this->attribute( 'list_is_virtual' );

        $subscriptionObjectList = false;

        // static list (CjwNewsletterList) or virtual (CjwNewsletterListVirtual)
        $listObject = CjwNewsletterList::fetchByListObjectVersion( $listContentObjectId, $listContentObjectVersion );

        if ( is_object( $listObject ) )
        {
            $subscriptionObjectList = $listObject->getSubscriptionObjectArray( $subscriptionStatus, $limit, $offset );
            // handlers may narrow the recipients; applied after limit and offset, so callers that page get a short page
            $subscriptionObjectList = CjwNewsletterExtensionPoints::filter( 'sendRecipients', $subscriptionObjectList, array( $this ) );
        }

        return $subscriptionObjectList;

    }

}

?>
