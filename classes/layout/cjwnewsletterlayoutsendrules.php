<?php
/**
 * File containing the CjwNewsletterLayoutSendRules class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage layout
 */

/**
 * What stops the send of a layout edition: a skin that cannot frame it, and a layout without a published state (a
 * send renders the published state only). The warnings of the mail check never stop a send. Kernel-free.
 *
 * @package cjw_newsletter
 * @subpackage layout
 */
class CjwNewsletterLayoutSendRules
{
    const CONTEXT = 'cjw_newsletter/layout';

    /**
     * @param bool $layoutEdition the edition has a layout
     * @param bool $skinHasFrame the skin of the send has layout_html.tpl and layout_text.tpl
     * @param bool $hasPublished the layout has a published state
     * @param string $skin the skin of the send (for the message)
     * @param callable|null $tr function ( string $text, array $values ): string; null: ezpI18n in the context of the layout
     * @return string[] errors, empty when the send can be made
     */
    static function errors( $layoutEdition, $skinHasFrame, $hasPublished, $skin = '', $tr = null )
    {
        if ( !$layoutEdition )
            return array();
        if ( $tr === null )
            $tr = function ( $text, array $values = array() ) { return ezpI18n::tr( self::CONTEXT, $text, null, $values ); };
        $errors = array();
        if ( !$skinHasFrame )
            $errors[] = $tr( 'The skin %skin cannot frame a layout edition. Choose another skin.', array( '%skin' => (string)$skin ) );
        if ( !$hasPublished )
            $errors[] = $tr( 'The layout of this edition was never published. Publish it in the layout editor first.' );
        return $errors;
    }
}
