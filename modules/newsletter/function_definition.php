<?php
/**
 * File function_definition.php
 *
 * @copyright Copyright (C) 2007-2012 CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur. All rights reserved.
 * @license http://ez.no/licenses/gnu_gpl GNU GPL v2
 * @version //autogentag//
 * @package cjw_newsletter
 * @subpackage modules
 * @filesource
 */

$FunctionList = array();

// {fetch('modul1','list', hash('as_object', true()))|attribute(show)}
$FunctionList['subscription_list'] = array( 'name' => 'subscription_list',
                               'operation_types' => array( 'read' ),
                               'call_method' => array('include_file' =>'extension/cjw_newsletter/modules/newsletter/cjwnewsletterfunctioncollection.php',
                                                      'class' => 'CjwNewsletterFunctionCollection',
                                                      'method' => 'fetchSubscriptionList' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'list_contentobject_id',
                                                             'type' => 'integer',
                                                             'required' => true ),
                                                      array( 'name' => 'list_contentobject_version',
                                                             'type' => 'integer',
                                                             'default' => 0,
                                                             'required' => false ),
                                                      array( 'name' => 'status',
                                                             'type' => 'string',
                                                             'required' => true ),
                                                      array( 'name' => 'limit',
                                                             'type' => 'integer',
                                                             'default' => 50,
                                                             'required' => false ),
                                                      array( 'name' => 'offset',
                                                             'type' => 'integer',
                                                             'default' => 0,
                                                             'required' => false ),
                                                      array( 'name' => 'as_object',
                                                             'type' => 'integer',
                                                             'default' => true,
                                                             'required' => false ) )
                        );

//{fetch('modul1','count', hash())}
$FunctionList['subscription_list_count'] = array( 'name' => 'subscription_list_count',
                                'operation_types' => array( 'read' ),
                                'call_method' => array( 'include_file' => 'extension/cjw_newsletter/modules/newsletter/cjwnewsletterfunctioncollection.php',
                                                        'class' => 'CjwNewsletterFunctionCollection',
                                                        'method' => 'fetchSubscriptionListCount' ),
                                'parameter_type' => 'standard',
                                'parameters' => array(
                                                      array( 'name' => 'list_contentobject_id',
                                                             'type' => 'integer',
                                                             'required' => true ),
                                                      array( 'name' => 'list_contentobject_version',
                                                             'type' => 'integer',
                                                             'default' => 0,
                                                             'required' => false ),
                                                      array( 'name' => 'status',
                                                             'type' => 'string',
                                                             'required' => true ),

                                                      )
                        );

// {fetch('modul1','list', hash('as_object', true()))|attribute(show)}
$FunctionList['import_subscription_list'] = array( 'name' => 'import_subscription_list',
                               'operation_types' => array( 'read' ),
                               'call_method' => array('include_file' =>'extension/cjw_newsletter/modules/newsletter/cjwnewsletterfunctioncollection.php',
                                                      'class' => 'CjwNewsletterFunctionCollection',
                                                      'method' => 'fetchImportSubscriptionList' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'import_id',
                                                             'type' => 'integer',
                                                             'required' => true ),
                                                      array( 'name' => 'limit',
                                                             'type' => 'integer',
                                                             'default' => 50,
                                                             'required' => false ),
                                                      array( 'name' => 'offset',
                                                             'type' => 'integer',
                                                             'default' => 0,
                                                             'required' => false ),
                                                      array( 'name' => 'as_object',
                                                             'type' => 'integer',
                                                             'default' => true,
                                                             'required' => false ) )
                        );


$FunctionList['import_subscription_list_count'] = array( 'name' => 'import_subscription_list_count',
                                'operation_types' => array( 'read' ),
                                'call_method' => array( 'include_file' => 'extension/cjw_newsletter/modules/newsletter/cjwnewsletterfunctioncollection.php',
                                                        'class' => 'CjwNewsletterFunctionCollection',
                                                        'method' => 'fetchImportSubscriptionListCount' ),
                                'parameter_type' => 'standard',
                                'parameters' => array(
                                                      array( 'name' => 'import_id',
                                                             'type' => 'integer',
                                                             'required' => true )
                                                     )

                        );


// {fetch('newsletter','user_list', hash('as_object', true()))|attribute(show)}
$FunctionList['user_list'] = array( 'name' => 'user_list',
                               'operation_types' => array( 'read' ),
                               'call_method' => array('include_file' =>'extension/cjw_newsletter/modules/newsletter/cjwnewsletterfunctioncollection.php',
                                                      'class' => 'CjwNewsletterFunctionCollection',
                                                      'method' => 'fetchUserList' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'limit',
                                                             'type' => 'integer',
                                                             'default' => 50,
                                                             'required' => false ),
                                                      array( 'name' => 'offset',
                                                             'type' => 'integer',
                                                             'default' => 0,
                                                             'required' => false ),
                                                      array( 'name' => 'email_search',
                                                             'type' => 'string',
                                                             'default' => '',
                                                             'required' => false ),
                                                      array( 'name' => 'sort_by',
                                                             'type' => 'array',
                                                             'default' => array( 'created' => 'desc'),
                                                             'required' => false ),
                                                      array( 'name' => 'as_object',
                                                             'type' => 'integer',
                                                             'default' => true,
                                                             'required' => false ) )
                        );
// {fetch('newsletter','user_list_count', hash()))|attribute(show)}
$FunctionList['user_list_count'] = array( 'name' => 'user_list_count',
                               'operation_types' => array( 'read' ),
                               'call_method' => array('include_file' =>'extension/cjw_newsletter/modules/newsletter/cjwnewsletterfunctioncollection.php',
                                                      'class' => 'CjwNewsletterFunctionCollection',
                                                      'method' => 'fetchUserListCount' ),
                               'parameter_type' => 'standard',
                               'parameters' => array(
                                                      array( 'name' => 'email_search',
                                                             'type' => 'string',
                                                             'default' => '',
                                                             'required' => false )
                                                     )
                        );

// {fetch('newsletter','edition_send_item_list', hash('as_object', true()))|attribute(show)}
$FunctionList['edition_send_item_list'] = array( 'name' => 'edition_send_item_list',
                               'operation_types' => array( 'read' ),
                               'call_method' => array('include_file' =>'extension/cjw_newsletter/modules/newsletter/cjwnewsletterfunctioncollection.php',
                                                      'class' => 'CjwNewsletterFunctionCollection',
                                                      'method' => 'fetchEditonSendItemList' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'limit',
                                                             'type' => 'integer',
                                                             'default' => 50,
                                                             'required' => false ),
                                                      array( 'name' => 'offset',
                                                             'type' => 'integer',
                                                             'default' => 0,
                                                             'required' => false ),
                                                      array( 'name' => 'newsletter_user_id',
                                                             'type' => 'string',
                                                             'default' => '',
                                                             'required' => false ),

                                                      array( 'name' => 'as_object',
                                                             'type' => 'integer',
                                                             'default' => true,
                                                             'required' => false ) )
                        );
// {fetch('newsletter','edition_send_item_list_count', hash()))|attribute(show)}
$FunctionList['edition_send_item_list_count'] = array( 'name' => 'edition_send_item_list_count',
                               'operation_types' => array( 'read' ),
                               'call_method' => array('include_file' =>'extension/cjw_newsletter/modules/newsletter/cjwnewsletterfunctioncollection.php',
                                                      'class' => 'CjwNewsletterFunctionCollection',
                                                      'method' => 'fetchEditonSendItemListCount' ),
                               'parameter_type' => 'standard',
                               'parameters' => array(
                                                      array( 'name' => 'newsletter_user_id',
                                                             'type' => 'integer',
                                                             'default' => 0,
                                                             'required' => false )
                                                     )
                        );

// ---- 4.2.0 N1 Deliverability: fetch functions
// {fetch( 'newsletter', 'test_group_list', hash( 'list_contentobject_id', $id ) )} the test groups of a list and of every list
$FunctionList['test_group_list'] = array( 'name' => 'test_group_list',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterDeliverabilityFetch',
                                                       'method' => 'fetchTestGroupList' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'list_contentobject_id',
                                                             'type' => 'integer',
                                                             'default' => 0,
                                                             'required' => false ) ) );
// ---- end N1 fetch functions
// ---- 4.2.0 N4 Statistics: fetch functions
// {fetch( 'newsletter', 'article_statistics', hash( 'contentobject_id', $id ) )} the editions an article went out in, its sends and clicks
$FunctionList['article_statistics'] = array( 'name' => 'article_statistics',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterStatistics',
                                                       'method' => 'fetchArticleStatistics' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'contentobject_id',
                                                             'type' => 'integer',
                                                             'required' => true ) ) );
// {fetch( 'newsletter', 'send_statistics', hash( 'edition_send_id', $id ) )} the report of a send (totals only)
$FunctionList['send_statistics'] = array( 'name' => 'send_statistics',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterStatistics',
                                                       'method' => 'fetchSendStatistics' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'edition_send_id',
                                                             'type' => 'integer',
                                                             'required' => true ) ) );
// ---- end N4 fetch functions
// ---- 4.2.0 N2 Editorial: fetch functions
// {fetch( 'newsletter', 'approval_state', hash( 'edition_contentobject_id', $id, 'version', $v ) )} required, state, may_send, approval (false without read access)
$FunctionList['approval_state'] = array( 'name' => 'approval_state',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterEditorialFetch',
                                                       'method' => 'fetchApprovalState' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'edition_contentobject_id', 'type' => 'integer', 'required' => true ),
                                                      array( 'name' => 'version', 'type' => 'integer', 'default' => 0, 'required' => false ) ) );
// {fetch( 'newsletter', 'edition_articles', hash( 'edition_contentobject_id', $id ) )} the articles taken from pools, the readable ones, in order
$FunctionList['edition_articles'] = array( 'name' => 'edition_articles',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterEditorialFetch',
                                                       'method' => 'fetchEditionArticles' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'edition_contentobject_id', 'type' => 'integer', 'required' => true ) ) );
// {fetch( 'newsletter', 'list_article_pool', hash( 'list_contentobject_id', $id ) )} the article pool a list uses
$FunctionList['list_article_pool'] = array( 'name' => 'list_article_pool',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterEditorialFetch',
                                                       'method' => 'fetchListArticlePool' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'list_contentobject_id', 'type' => 'integer', 'default' => 0, 'required' => false ) ) );
// {fetch( 'newsletter', 'article_pool_list', hash() )} every stored article pool
$FunctionList['article_pool_list'] = array( 'name' => 'article_pool_list',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterEditorialFetch',
                                                       'method' => 'fetchArticlePoolList' ),
                               'parameter_type' => 'standard',
                               'parameters' => array() );
// {fetch( 'newsletter', 'workflow_approval_available', hash() )} true when the workflow approval mode can be used here
$FunctionList['workflow_approval_available'] = array( 'name' => 'workflow_approval_available',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterEditorialFetch',
                                                       'method' => 'fetchWorkflowApprovalAvailable' ),
                               'parameter_type' => 'standard',
                               'parameters' => array() );
// {fetch( 'newsletter', 'schedule_list', hash( 'list_contentobject_id', $id ) )} the recurring sends (0 = of every list)
$FunctionList['schedule_list'] = array( 'name' => 'schedule_list',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterEditorialFetch',
                                                       'method' => 'fetchScheduleList' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'list_contentobject_id', 'type' => 'integer', 'default' => 0, 'required' => false ) ) );
// ---- end N2 fetch functions
// ---- N7 Segments: fetch functions
// {fetch( 'newsletter', 'segment_send_options', hash( 'object_version', $object_version ) )} the valid segments of the edition's list with their size
$FunctionList['segment_send_options'] = array( 'name' => 'segment_send_options',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterSegmentHooks',
                                                       'method' => 'fetchSendOptions' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'object_version', 'type' => 'mixed', 'required' => true ) ) );
// ---- end N7 fetch functions
// ---- 5.1.0 AI assist: fetch functions
// {fetch( 'newsletter', 'copy_check', hash( 'node_id', $node_id ) )} the rule checks of the edition before it is sent
$FunctionList['copy_check'] = array( 'name' => 'copy_check',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterAiAssistHooks',
                                                       'method' => 'fetchCopyCheck' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'node_id', 'type' => 'integer', 'required' => true ) ) );
// {fetch( 'newsletter', 'ai_available', hash() )} true when the AI parts may be offered to the current user
$FunctionList['ai_available'] = array( 'name' => 'ai_available',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterAiAssistHooks',
                                                       'method' => 'fetchAiAvailable' ),
                               'parameter_type' => 'standard',
                               'parameters' => array() );
// {fetch( 'newsletter', 'ai_languages', hash( 'node_id', $node_id ) )} locale => name, the languages of an AI review
$FunctionList['ai_languages'] = array( 'name' => 'ai_languages',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterAiAssistHooks',
                                                       'method' => 'fetchAiLanguages' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'node_id', 'type' => 'integer', 'required' => true ) ) );
// ---- end AI assist fetch functions

// ---- 5.2.0 layout editions
// {fetch( 'newsletter', 'layout_edition', hash( 'node_id', $node_id ) )} the layout state of an edition (its window)
$FunctionList['layout_edition'] = array( 'name' => 'layout_edition',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterLayoutHooks',
                                                       'method' => 'fetchEdition' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'node_id', 'type' => 'integer', 'required' => true ) ) );
// {fetch( 'newsletter', 'layout_check', hash( 'node_id', $node_id ) )} the mail check of a layout edition (renders the mail)
$FunctionList['layout_check'] = array( 'name' => 'layout_check',
                               'operation_types' => array( 'read' ),
                               'call_method' => array( 'class' => 'CjwNewsletterLayoutHooks',
                                                       'method' => 'fetchCheck' ),
                               'parameter_type' => 'standard',
                               'parameters' => array( array( 'name' => 'node_id', 'type' => 'integer', 'required' => true ) ) );
// ---- end layout editions fetch functions
?>
