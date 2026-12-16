<?php
/**
 * File containing the CjwNewsletterEditorialHooks class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage editorial
 */

/**
 * The extension point handler of the area Editorial (registered in cjw_newsletter.ini [ExtensionPointSettings]
 * Handlers[]): the recurring sends run at the start of the queue-create part, an edition of a list with approval is
 * sent only when it is approved, the list attribute keeps its approval and pool settings, and the dashboard shows the
 * schedules and the waiting approvals.
 *
 * @package cjw_newsletter
 * @subpackage editorial
 */
class CjwNewsletterEditorialHooks
{
    /**
     * The due recurring sends make their sends, which the same queue-create run then queues.
     */
    static function queueCreateBefore( $cli )
    {
        if ( !CjwNewsletterScheduleRunner::enabled() )
            return;
        $totals = CjwNewsletterScheduleRunner::runDue( $cli, 'cron', false );
        if ( $cli && $totals['locked'] )
            $cli->output( 'Recurring sends: another run is active.' );
        else if ( $cli && $totals['due'] )
            $cli->output( 'Recurring sends: ' . $totals['sent'] . ' sent, ' . $totals['skipped'] . ' skipped, ' . $totals['failed'] . ' failed.' );
    }

    /**
     * A send of a list with approval waits until its edition version is approved (by the mode of the list).
     */
    static function sendProcessAllowed( $sendObject )
    {
        return CjwNewsletterApprovalFlow::maySend( (int)$sendObject->attribute( 'edition_contentobject_id' ),
                                                   (int)$sendObject->attribute( 'edition_contentobject_version' ),
                                                   (int)$sendObject->attribute( 'list_contentobject_id' ) );
    }

    /**
     * The send form refuses an edition of a list with approval that is not approved.
     *
     * @return string[]
     */
    static function sendFormValidate( $http, $objectVersion )
    {
        if ( !$objectVersion instanceof eZContentObjectVersion )
            return array();
        $editionId = (int)$objectVersion->attribute( 'contentobject_id' );
        $decision = CjwNewsletterApprovalFlow::decision( $editionId, (int)$objectVersion->attribute( 'version' ) );
        if ( $decision['may_send'] )
            return array();
        $message = CjwNewsletterApprovalMode::message( $decision['reason'], $decision['workflow'] );
        return array( $message !== '' ? $message : CjwNewsletterApprovalMode::message( 'not_asked' ) );
    }

    /**
     * The approval and the pool of the list (the form part newsletter/editorial/list_edit_part.tpl).
     *
     * @return string[]
     */
    static function listAttributeInput( $list, $http, $prefix, $postfix, $contentObjectAttribute )
    {
        // The datatype passes the full name parts (<base>_CjwNewsletterList_ and _<attribute id>), as the template writes them.
        $base = (string)$prefix;
        $id = (string)$postfix;
        if ( !$http->hasPostVariable( $base . 'EditorialPart' . $id ) )
            return array();
        $mode = CjwNewsletterApprovalMode::normalize( $http->hasPostVariable( $base . 'ApprovalRequired' . $id ) ? $http->postVariable( $base . 'ApprovalRequired' . $id ) : 0 );
        $errors = array();
        if ( $mode === CjwNewsletterApprovalMode::WORKFLOW && !CjwNewsletterWorkflowApproval::available() )
        {
            // The stored mode stays: a list is never switched to a mode that cannot approve here.
            $errors[] = ezpI18n::tr( 'cjw_newsletter/editorial', 'Workflow approval needs the workflow extension in this siteaccess.' );
        }
        else
        {
            $list->setAttribute( 'approval_required', $mode );
        }
        $poolId = $http->hasPostVariable( $base . 'ArticlePoolId' . $id ) ? (int)$http->postVariable( $base . 'ArticlePoolId' . $id ) : 0;
        if ( $poolId > 0 && !CjwNewsletterArticlePool::fetch( $poolId ) )
        {
            $errors[] = ezpI18n::tr( 'cjw_newsletter/editorial', 'The chosen article pool does not exist.' );
            return $errors;
        }
        $list->setAttribute( 'article_pool_id', max( 0, $poolId ) );
        return $errors;
    }

    /**
     * @return int the number of lists (current versions) in the approval mode workflow
     */
    static function workflowListCount()
    {
        $rows = (array)eZDB::instance()->arrayQuery( 'SELECT COUNT( DISTINCT l.contentobject_id ) AS c FROM cjwnl_list l, ezcontentobject o WHERE o.id = l.contentobject_id AND o.current_version = l.contentobject_attribute_version AND l.approval_required = 2' );
        return $rows ? (int)$rows[0]['c'] : 0;
    }

    /**
     * @param int $count lists in the approval mode workflow
     * @param bool $available whether the workflow extension can be used in this siteaccess
     * @return array|null the dashboard problem, null when there is none
     */
    static function workflowUnavailableProblem( $count, $available )
    {
        if ( $available || (int)$count < 1 )
            return null;
        return array( 'level' => 'error', 'code' => 'workflow_approval_unavailable', 'url' => 'newsletter/index',
                      'text' => ezpI18n::tr( 'cjw_newsletter/editorial', '%count lists need workflow approval, but the workflow extension is not active in this siteaccess.', null, array( '%count' => (int)$count ) ) );
    }

    /**
     * The data of the dashboard block newsletter/dashboard/editorial.tpl.
     */
    static function dashboardSummary( $summary )
    {
        $schedules = CjwNewsletterSchedule::fetchVisible();
        $active = 0;
        $next = array();
        foreach ( $schedules as $schedule )
        {
            if ( $schedule->isActive() )
            {
                ++$active;
                if ( (int)$schedule->attribute( 'next_run' ) > 0 )
                    $next[] = $schedule;
            }
        }
        usort( $next, function ( $a, $b ) { return (int)$a->attribute( 'next_run' ) - (int)$b->attribute( 'next_run' ); } );
        $pending = CjwNewsletterApprovalFlow::pending( 20 );
        $failed = CjwNewsletterScheduleLog::fetchList( array( 'result' => 'failed', 'run_at' => array( '>', time() - 7 * 86400 ) ), 5, 0, array( 'run_at' => 'desc' ) );
        $problems = array();
        if ( $active && !CjwNewsletterScheduleRunner::enabled() )
            $problems[] = array( 'level' => 'warning', 'code' => 'schedules_disabled', 'url' => 'newsletter/schedule_list',
                                 'text' => ezpI18n::tr( 'cjw_newsletter/editorial', 'There are active recurring sends, but [ScheduleSettings] Schedules is disabled: the cronjob does not run them.' ) );
        if ( $failed )
            $problems[] = array( 'level' => 'error', 'code' => 'schedule_failed', 'url' => 'newsletter/schedule_list',
                                 'text' => ezpI18n::tr( 'cjw_newsletter/editorial', '%count runs of recurring sends failed in the last 7 days.', null, array( '%count' => count( $failed ) ) ) );
        foreach ( $pending as $approval )
        {
            if ( (int)$approval->attribute( 'requested' ) < time() - 2 * 86400 )
            {
                $problems[] = array( 'level' => 'hint', 'code' => 'approval_waiting', 'url' => 'newsletter/approval/' . (int)$approval->attribute( 'edition_contentobject_id' ) . '/' . (int)$approval->attribute( 'edition_contentobject_version' ),
                                     'text' => ezpI18n::tr( 'cjw_newsletter/editorial', '"%name" has waited more than two days for its approval.', null, array( '%name' => $approval->editionName() ) ) );
            }
        }
        $workflowProblem = self::workflowUnavailableProblem( self::workflowListCount(), CjwNewsletterWorkflowApproval::available() );
        if ( $workflowProblem )
            $problems[] = $workflowProblem;
        $last = CjwNewsletterRunner::lastRun( CjwNewsletterScheduleRunner::LAST_RUN );
        return array( 'enabled' => CjwNewsletterScheduleRunner::enabled(),
                      'schedule_count' => count( $schedules ),
                      'active_count' => $active,
                      'next' => array_slice( $next, 0, 5 ),
                      'pending' => $pending,
                      'pending_count' => count( $pending ),
                      'pool_count' => CjwNewsletterArticlePool::fetchListCount(),
                      'last_run' => $last ? $last : array(),
                      'problems' => $problems );
    }
}
