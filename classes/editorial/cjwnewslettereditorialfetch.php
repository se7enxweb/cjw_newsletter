<?php
/**
 * File containing the CjwNewsletterEditorialFetch class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage editorial
 */

/**
 * The template fetch functions of the area Editorial (modules/newsletter/function_definition.php):
 *
 *   fetch( 'newsletter', 'approval_state', hash( 'edition_contentobject_id', $id, 'version', $v ) )
 *       hash: required (the list wants an approval), mode (0 none, 1 single-step, 2 workflow), state (the identifier the
 *       approval pill shows), reason and message (why a send is held, empty when it may go), may_send, workflow
 *       (workflow, stage of a workflow version), approval, version;
 *       false when the current user may not read the edition
 *   fetch( 'newsletter', 'edition_articles', hash( 'edition_contentobject_id', $id ) )
 *       the CjwNewsletterEditionArticle rows of the edition, in their order, only those whose article the current
 *       user may read (none when he may not read the edition)
 *   fetch( 'newsletter', 'list_article_pool', hash( 'list_contentobject_id', $id ) )   the pool a list uses
 *   fetch( 'newsletter', 'article_pool_list', hash() )                                  every stored pool
 *   fetch( 'newsletter', 'workflow_approval_available', hash() )                        whether the workflow approval mode can be used here
 *   fetch( 'newsletter', 'schedule_list', hash( 'list_contentobject_id', $id ) )        the recurring sends (of a list)
 *
 * @package cjw_newsletter
 * @subpackage editorial
 */
class CjwNewsletterEditorialFetch
{
    /** @return eZContentObject|null the object when the current user may read it */
    protected static function readable( $objectId )
    {
        $object = eZContentObject::fetch( (int)$objectId );
        return ( $object instanceof eZContentObject && $object->canRead() ) ? $object : null;
    }

    static function fetchApprovalState( $editionContentobjectId, $version = 0 )
    {
        $object = self::readable( $editionContentobjectId );
        if ( !$object )
            return array( 'result' => false );
        $version = (int)$version > 0 ? (int)$version : (int)$object->attribute( 'current_version' );
        $listId = CjwNewsletterApprovalFlow::listOfEdition( $object->attribute( 'id' ) );
        $mode = CjwNewsletterApprovalFlow::mode( $listId );
        $decision = CjwNewsletterApprovalFlow::decision( $object->attribute( 'id' ), $version, $listId );
        $approval = CjwNewsletterApprovalFlow::current( $object->attribute( 'id' ), $version );
        return array( 'result' => self::approvalStateResult( $mode, $decision, $approval, $version ) );
    }

    /**
     * @param int $mode approval mode of the list
     * @param array $decision CjwNewsletterApprovalFlow::decision()
     * @param CjwNewsletterApproval|null $approval the current request or record of the version
     * @param int $version
     * @return array the hash of the fetch function approval_state
     */
    static function approvalStateResult( $mode, array $decision, $approval, $version )
    {
        $workflow = isset( $decision['workflow'] ) ? $decision['workflow'] : array();
        return array( 'required' => $mode !== CjwNewsletterApprovalMode::NONE,
                      'mode' => $mode,
                      'state' => $decision['state'],
                      'reason' => $decision['reason'],
                      'message' => CjwNewsletterApprovalMode::message( $decision['reason'], $workflow ),
                      'may_send' => $decision['may_send'],
                      'workflow' => $workflow,
                      'approval' => $approval,
                      'version' => $version );
    }

    static function fetchEditionArticles( $editionContentobjectId )
    {
        if ( !self::readable( $editionContentobjectId ) )
            return array( 'result' => array() );
        $rows = array();
        foreach ( CjwNewsletterEditionArticle::fetchByEdition( (int)$editionContentobjectId ) as $row )
            if ( self::readable( $row->attribute( 'contentobject_id' ) ) )
                $rows[] = $row;
        return array( 'result' => $rows );
    }

    static function fetchListArticlePool( $listContentobjectId )
    {
        return array( 'result' => CjwNewsletterArticlePool::forList( (int)$listContentobjectId ) );
    }

    static function fetchArticlePoolList()
    {
        return array( 'result' => CjwNewsletterArticlePool::fetchList( null, 0, 0, array( 'name' => 'asc' ) ) );
    }

    static function fetchWorkflowApprovalAvailable()
    {
        return array( 'result' => CjwNewsletterWorkflowApproval::available() );
    }

    static function fetchScheduleList( $listContentobjectId = 0 )
    {
        return array( 'result' => CjwNewsletterSchedule::fetchVisible( (int)$listContentobjectId ) );
    }
}
