<?php
/**
 * Who may run a newsletter mutation of the GraphQL API (newsletterSubscribe, newsletterConfirm,
 * newsletterUnsubscribe): the rules of every mutation of the kernel (expGraphQLMutations::refusal()), in the same
 * order, with the same codes and messages, except one: an anonymous caller is let through without
 * AnonymousMutations, which would open every content mutation to the role Anonymous. The newsletter mutations change
 * no content, work only on the lists a site offers publicly, are limited per caller and address and answer the same
 * for every address. Then the caller needs the policy of the page the mutation replaces (newsletter/subscribe,
 * newsletter/configure, newsletter/unsubscribe).
 *
 * A refusal is recorded in the audit as system.cjw_newsletter.graphql.mutation.failed with its reason, never with the
 * address.
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage graphql
 */
class CjwNewsletterGraphQLGuard
{
    const AUDIT = 'system.cjw_newsletter.graphql.mutation';
    const AUDIT_FAILED = 'system.cjw_newsletter.graphql.mutation.failed';

    /** @var callable|null function( eZUser|null $user, string $function ): bool, replaces the policy check (tests) */
    public static $policyChecker = null;

    /**
     * Why the request may not run a newsletter mutation, or null.
     *
     * @param expGraphQLContext $ctx
     * @param string|null $policyFunction the function of the module newsletter the caller needs; null: none
     * @param string $mutation the mutation, for the audit
     * @return array|null array( message, code )
     */
    public static function refusal( $ctx, $policyFunction = null, $mutation = '' )
    {
        $refusal = null;
        $reason = '';
        if ( !expGraphQLMutations::enabled() )
        {
            $refusal = array( expGraphQLMessage::tr( 'Mutations are switched off in this siteaccess (graphql.ini [GraphQLSettings] MutationsEnabled).' ), expGraphQLError::DISABLED );
            $reason = 'disabled';
        }
        else if ( $ctx->httpMethod === 'GET' )
        {
            $refusal = array( expGraphQLMessage::tr( 'Send a mutation with POST.' ), expGraphQLError::BAD_USER_INPUT );
            $reason = 'get';
        }
        else if ( $ctx->authMode === expGraphQLContext::AUTH_API_KEY && !in_array( expGraphQLMutations::WRITE_SCOPE, (array)$ctx->apiKeyScopes, true ) )
        {
            $refusal = array( expGraphQLMessage::tr( 'The API key has no scope %scope.', array( '%scope' => expGraphQLMutations::WRITE_SCOPE ) ), expGraphQLError::FORBIDDEN );
            $reason = 'scope';
        }
        else if ( $ctx->authMode === expGraphQLContext::AUTH_SESSION && !$ctx->formTokenChecked )
        {
            $refusal = array( expGraphQLMessage::tr( 'A mutation with a session needs the form token of the session (header X-CSRF-Token).' ), expGraphQLError::FORBIDDEN );
            $reason = 'form_token';
        }
        else if ( $policyFunction !== null && !self::hasPolicy( $ctx->user, $policyFunction ) )
        {
            $refusal = array( ezpI18n::tr( 'cjw_newsletter/graphql', 'You may not use the newsletter function %function.', null, array( '%function' => $policyFunction ) ),
                              expGraphQLError::FORBIDDEN );
            $reason = 'policy';
        }
        if ( $refusal !== null && $reason !== 'disabled' )
            $ctx->audit( 'event', self::AUDIT_FAILED, array( 'object' => array( 'type' => 'graphql', 'id' => 'mutation' ), 'result' => 'refused',
                                                             'reason' => $reason, 'after' => self::auditExtra( $ctx, $mutation ) ) );
        return $refusal;
    }

    /**
     * @param eZUser|null $user null: the current user
     * @param string $function
     * @return bool the user holds newsletter/<function>
     */
    public static function hasPolicy( $user, $function )
    {
        if ( self::$policyChecker !== null )
            return (bool)call_user_func( self::$policyChecker, $user, $function );
        $user = $user instanceof eZUser ? $user : eZUser::currentUser();
        if ( !$user instanceof eZUser )
            return false;
        $access = $user->hasAccessTo( 'newsletter', $function );
        return isset( $access['accessWord'] ) && $access['accessWord'] !== 'no';
    }

    /**
     * @param expGraphQLContext $ctx
     * @param string $mutation
     * @return array what the audit records of the request: the mutation, how it was signed in, the request
     */
    public static function auditExtra( $ctx, $mutation )
    {
        $extra = array( 'mutation' => (string)$mutation, 'signed_in_by' => $ctx->authMode, 'request_id' => $ctx->requestId );
        if ( $ctx->apiKeyId )
            $extra['api_key'] = (int)$ctx->apiKeyId;
        return $extra;
    }
}

?>
