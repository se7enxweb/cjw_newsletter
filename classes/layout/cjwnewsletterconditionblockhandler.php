<?php
/**
 * File containing the CjwNewsletterConditionBlockHandler class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage layout
 */

/**
 * The block newsletter_condition of mail layouts: a container whose blocks only subscribers who match its condition
 * get. The condition has the settings of the "newsletter condition" rich text tag (CjwNewsletterConditions); the mail
 * templates write its markers around the rendered blocks, in the HTML and in the text part, and the markers are
 * resolved per subscriber at send time as those of the tag.
 *
 * @package cjw_newsletter
 * @subpackage layout
 */
class CjwNewsletterConditionBlockHandler implements expLayoutsBlockHandlerInterface
{
    public function getParameters()
    {
        $fields = array( '' => '-' );
        foreach ( CjwNewsletterConditions::fields() as $field )
            $fields[$field] = $field;
        $operators = array( '' => '-' );
        foreach ( CjwNewsletterConditions::operators() as $operator )
            $operators[$operator] = $operator;
        return array(
            'field' => array( 'name' => 'Subscriber field', 'type' => 'select', 'options' => $fields, 'default' => '' ),
            'operator' => array( 'name' => 'Comparison', 'type' => 'select', 'options' => $operators, 'default' => '' ),
            'value' => array( 'name' => 'Value (for "in": separated by commas)', 'type' => 'string', 'default' => '' ),
            'list' => array( 'name' => 'Lists (object ids, separated by commas)', 'type' => 'string', 'default' => '' ),
            'language' => array( 'name' => 'Languages (ger-DE,eng-GB)', 'type' => 'string', 'default' => '' ),
            'interest' => array( 'name' => 'Interests (identifiers or tag ids, separated by commas)', 'type' => 'string', 'default' => '' ),
            'negate' => array( 'name' => 'The opposite', 'type' => 'checkbox', 'default' => '' ),
        );
    }

    /**
     * @param array $block
     * @return array( 'settings' => the normalized condition, 'description' => a short description of it )
     */
    public function getValues( $block )
    {
        $params = is_array( $block ) && isset( $block['parameters'] ) && is_array( $block['parameters'] ) ? $block['parameters'] : array();
        $settings = CjwNewsletterConditions::normalize( $params );
        return array( 'settings' => $settings, 'description' => CjwNewsletterConditions::describe( $settings ) );
    }

    /**
     * The rendered blocks of the container inside the condition's markers (nothing but the content when the markers
     * are switched off, outside the output command).
     *
     * @param array $settings
     * @param string $content
     * @return string
     */
    public function wrap( array $settings, $content )
    {
        if ( (string)$content === '' )
            return '';
        return CjwNewsletterConditions::wrap( $settings, (string)$content );
    }
}
