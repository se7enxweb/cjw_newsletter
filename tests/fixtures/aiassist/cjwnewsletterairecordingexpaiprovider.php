<?php
/**
 * A provider of expai for the live tests of the AI assist: records every request, answers from a list, sends nothing.
 * Required inside a test, once the kernel (and expai) is loaded.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */
if ( interface_exists( 'expAiProvider' ) && !class_exists( 'cjwNewsletterAiRecordingExpaiProvider', false ) )
{
    /**
     * A provider of expai ([Provider_<id>] Type=custom, Class=cjwNewsletterAiRecordingExpaiProvider) that records every
     * request and answers from $answers; nothing leaves the process.
     */
    class cjwNewsletterAiRecordingExpaiProvider implements expAiProvider
    {
        public static $requests = array();
        public static $answers = array();
        private $settings;

        public function __construct( array $settings = array() )
        {
            $this->settings = $settings;
        }

        public function send( array $request )
        {
            self::$requests[] = $request;
            $text = self::$answers ? array_shift( self::$answers ) : '';
            return array( 'content' => array( array( 'type' => 'text', 'text' => $text ) ), 'stop_reason' => 'end_turn',
                          'usage' => array( 'input_tokens' => 10, 'output_tokens' => 5 ) );
        }

        public function modelName()
        {
            return 'nltest-fake';
        }

        public function providerId()
        {
            return 'nltestfake';
        }
    }
}
