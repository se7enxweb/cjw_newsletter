<?php
/**
 * File containing the CjwNewsletterApprovalMode class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage editorial
 */

/**
 * Decides from the approval mode of a list whether an edition may be sent.
 *
 * Kernel-free: plain values in, plain array out. The translator is used
 * only when it exists.
 *
 * @package cjw_newsletter
 * @subpackage editorial
 */
class CjwNewsletterApprovalMode
{
    const NONE = 0;
    const SINGLE = 1;
    const WORKFLOW = 2;

    /**
     * Reads a stored mode. An unknown value is read as single-step,
     * so it never weakens the approval.
     *
     * @param mixed $value
     * @return int
     */
    public static function normalize( $value )
    {
        $mode = -1;
        if ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^[012]$/', $value ) ) )
        {
            $mode = (int)$value;
        }
        if ( $mode === self::NONE || $mode === self::SINGLE || $mode === self::WORKFLOW )
        {
            return $mode;
        }
        return self::SINGLE;
    }

    /**
     * @param int $mode a mode as stored, normalized here
     * @param string $singleState none, pending, approved, rejected or approved_workflow
     * @param array $workflowState key state: none, running, approved, closed, cancelled, unavailable or error
     * @return array may_send (bool), state (identifier the pill shows), reason (key for message())
     */
    public static function decide( $mode, $singleState, array $workflowState )
    {
        $mode = self::normalize( $mode );
        $singleState = (string)$singleState;
        $flow = isset( $workflowState['state'] ) ? (string)$workflowState['state'] : 'error';

        if ( $mode === self::NONE )
        {
            return array( 'may_send' => true, 'state' => 'none', 'reason' => '' );
        }

        if ( $singleState === 'approved_workflow' )
        {
            return array( 'may_send' => true, 'state' => 'approved_workflow', 'reason' => '' );
        }

        if ( $mode === self::SINGLE )
        {
            if ( $singleState === 'approved' )
            {
                return array( 'may_send' => true, 'state' => 'approved', 'reason' => '' );
            }
            $reasons = array( 'pending' => 'pending', 'rejected' => 'rejected' );
            return array(
                'may_send' => false,
                'state' => $singleState,
                'reason' => isset( $reasons[$singleState] ) ? $reasons[$singleState] : 'not_asked',
            );
        }

        // Workflow mode: a single-step approval does not count here.
        if ( $flow === 'approved' )
        {
            return array( 'may_send' => true, 'state' => 'approved', 'reason' => '' );
        }
        $known = array( 'running', 'closed', 'cancelled', 'none', 'unavailable', 'error' );
        if ( !in_array( $flow, $known, true ) )
        {
            $flow = 'error';
        }
        return array( 'may_send' => false, 'state' => 'workflow_' . $flow, 'reason' => 'workflow_' . $flow );
    }

    /**
     * @param string $reason a reason of decide()
     * @param array $workflowState keys workflow and stage name the instance
     * @return string translated text, empty for no reason
     */
    public static function message( $reason, array $workflowState = array() )
    {
        $texts = array(
            'pending' => 'This edition waits for its approval. It can be sent when it is approved.',
            'rejected' => 'This edition was rejected. Change it and ask for the approval again.',
            'not_asked' => 'The list needs an approval before an edition is sent. Ask for the approval first.',
            'workflow_running' => 'The workflow "%workflow" holds this version in the stage "%stage". It can be sent when the workflow has approved it.',
            'workflow_closed' => 'The workflow closed this version without approving it.',
            'workflow_cancelled' => 'The workflow of this version was cancelled, so it is not approved.',
            'workflow_none' => 'No workflow approved this version. Bind a workflow to the edition class or subtree.',
            'workflow_unavailable' => 'Workflow approval is not available in this siteaccess: the workflow extension is not active.',
            'workflow_error' => 'The workflow state of this version could not be read, so it is not approved.',
        );
        if ( !isset( $texts[$reason] ) )
        {
            return '';
        }

        $arguments = array(
            '%workflow' => isset( $workflowState['workflow'] ) ? (string)$workflowState['workflow'] : '',
            '%stage' => isset( $workflowState['stage'] ) ? (string)$workflowState['stage'] : '',
        );
        if ( class_exists( 'ezpI18n' ) )
        {
            return ezpI18n::tr( 'cjw_newsletter/editorial', $texts[$reason], null, $arguments );
        }
        return strtr( $texts[$reason], $arguments );
    }
}
