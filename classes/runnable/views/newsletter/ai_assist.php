<?php
/**
 * The AI requests of the send page as JSON (POST Command=subjects|review, NodeID, Language): subject proposals for
 * the A/B test and the AI review of the edition's text. The work is CjwNewsletterAiAssistEndpoint::handle().
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 */

namespace Exponential\View\Extension\CjwNewsletter\Newsletter
{

class AiAssist extends \Exponential\Runnable\ModuleView
{
    public function run( array $scope )
    {
        $method = isset( $_SERVER['REQUEST_METHOD'] ) ? (string)$_SERVER['REQUEST_METHOD'] : 'GET';
        $answer = \CjwNewsletterAiAssistEndpoint::handle( $method, $method === 'POST' ? $_POST : array() );

        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Cache-Control: no-store' );
        if ( $answer['status'] !== 200 )
            http_response_code( $answer['status'] );
        if ( $answer['status'] === 405 )
            header( 'Allow: POST' );
        echo json_encode( $answer['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        \eZExecution::cleanExit();
    }
}

}
