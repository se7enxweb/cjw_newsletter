<?php
/**
 * File containing the CjwNewsletterWorkflowApproval class
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage editorial
 */

/**
 * The only class of this extension that names the workflow extension.
 *
 * It asks whether a workflow approved an edition version and fails closed:
 * when the workflow extension is missing or its answer cannot be read, the
 * state says so and the version is not approved.
 *
 * @package cjw_newsletter
 * @subpackage editorial
 */
class CjwNewsletterWorkflowApproval
{
    /**
     * Test seam: a bool overrides the availability check, null runs it.
     *
     * @var bool|null
     */
    public static $available = null;

    /**
     * Test seam: a callable( int $editionId, int $version ): array replaces
     * the call into the workflow extension.
     *
     * @var callable|null
     */
    public static $provider = null;

    /**
     * @return bool true when the workflow extension is active and its read API can be loaded
     */
    public static function available()
    {
        if ( self::$available !== null )
        {
            return (bool)self::$available;
        }

        if ( !class_exists( 'eZExtension' ) || !class_exists( 'expWorkflowVersionApproval' ) )
        {
            return false;
        }
        return in_array( 'expworkflow', eZExtension::activeExtensions(), true );
    }

    /**
     * @param int $editionId content object id of the edition
     * @param int $version version number of the edition
     * @return array state (none, running, approved, closed, cancelled, unavailable or error), workflow, stage, instance, message
     */
    public static function state( $editionId, $version )
    {
        $empty = array( 'workflow' => '', 'stage' => '', 'instance' => '' );

        if ( !self::available() )
        {
            return array( 'state' => 'unavailable' ) + $empty;
        }

        try
        {
            if ( self::$provider !== null )
            {
                $answer = call_user_func( self::$provider, (int)$editionId, (int)$version );
            }
            else
            {
                $answer = expWorkflowVersionApproval::forVersion( (int)$editionId, (int)$version );
            }
        }
        catch ( Throwable $e )
        {
            return self::failed( $e->getMessage(), $empty );
        }

        $known = array( 'none', 'running', 'approved', 'closed', 'cancelled' );
        if ( !is_array( $answer ) || !isset( $answer['state'] ) || !in_array( $answer['state'], $known, true ) )
        {
            return self::failed( 'unexpected answer of the workflow extension', $empty );
        }

        return array(
            'state' => $answer['state'],
            'workflow' => isset( $answer['workflow'] ) ? (string)$answer['workflow'] : '',
            'stage' => isset( $answer['stage'] ) ? (string)$answer['stage'] : '',
            'instance' => isset( $answer['instance'] ) ? (string)$answer['instance'] : '',
        );
    }

    /**
     * @param string $message
     * @param array $empty
     * @return array
     */
    protected static function failed( $message, array $empty )
    {
        if ( class_exists( 'CjwNewsletterLog' ) )
        {
            CjwNewsletterLog::writeError(
                'Workflow approval state could not be read: ' . $message,
                'CjwNewsletterWorkflowApproval::state',
                'workflow_approval'
            );
        }
        return array( 'state' => 'error', 'message' => (string)$message ) + $empty;
    }
}
