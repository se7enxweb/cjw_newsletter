<?php
/**
 * File containing the CjwNewsletterAiClient interface
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage aiassist
 */

/**
 * The one way the newsletter talks to an AI service. CjwNewsletterAi::client() gives the implementation: the expai
 * client when the extension expai is active, else a client that is never available.
 *
 * @package cjw_newsletter
 * @subpackage aiassist
 */
interface CjwNewsletterAiClient
{
    /**
     * @return bool the AI parts may be offered to the current user
     */
    public function available();

    /**
     * @return string why the AI parts are not offered ('' when they are), for the editor
     */
    public function unavailableReason();

    /**
     * Sends one request and returns the text of the answer.
     *
     * @param string $system the instructions
     * @param string $user the content of the request (edition content only, never subscriber data)
     * @param array $context command (subjects|review), object_id (the edition object), version, language
     * @return string
     * @throws CjwNewsletterAiException with a message for the editor
     */
    public function complete( $system, $user, array $context );

    /**
     * @return string the site's newsletter tone guide ('' when there is none)
     */
    public function toneGuide();
}

?>
