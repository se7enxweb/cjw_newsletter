<?php
/**
 * File containing the CjwNewsletterAiNullClient class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage aiassist
 */

/**
 * The client of a site without an AI service (expai not active, or the AI assist switched off): never available,
 * every request is refused.
 *
 * @package cjw_newsletter
 * @subpackage aiassist
 */
class CjwNewsletterAiNullClient implements CjwNewsletterAiClient
{
    const REASON = 'The AI service is not available.';

    public function available()
    {
        return false;
    }

    public function unavailableReason()
    {
        return CjwNewsletterAi::tr( self::REASON );
    }

    public function complete( $system, $user, array $context )
    {
        throw new CjwNewsletterAiException( $this->unavailableReason() );
    }

    public function toneGuide()
    {
        return '';
    }
}

?>
