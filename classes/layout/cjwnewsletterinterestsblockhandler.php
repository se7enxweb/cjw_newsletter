<?php
/**
 * File containing the CjwNewsletterInterestsBlockHandler class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage layout
 */

/**
 * The block newsletter_interests of mail layouts: the "articles for your interests" of each subscriber. The mail
 * templates write the marker of CjwNewsletterInterestBlock, which is filled per subscriber at send time as in the
 * classic skins.
 *
 * @package cjw_newsletter
 * @subpackage layout
 */
class CjwNewsletterInterestsBlockHandler implements expLayoutsBlockHandlerInterface
{
    public function getParameters()
    {
        return array(
            'heading' => array( 'name' => 'Heading', 'type' => 'string', 'default' => '' ),
            'limit' => array( 'name' => 'Most articles (0: the setting MaxArticlesPerBlock)', 'type' => 'integer', 'default' => 0 ),
        );
    }

    /**
     * @param array $block
     * @return array( 'heading' => string, 'limit' => int 0-20 )
     */
    public function getValues( $block )
    {
        $params = is_array( $block ) && isset( $block['parameters'] ) && is_array( $block['parameters'] ) ? $block['parameters'] : array();
        $limit = isset( $params['limit'] ) && is_numeric( $params['limit'] ) ? (int)$params['limit'] : 0;
        return array( 'heading' => isset( $params['heading'] ) ? trim( (string)$params['heading'] ) : '',
                      'limit' => max( 0, min( 20, $limit ) ) );
    }

    /**
     * @param array $values getValues()
     * @param string $accent the accent colour of the skin
     * @return string the marker resolved per subscriber
     */
    static function marker( array $values, $accent )
    {
        return CjwNewsletterInterestBlock::marker( (int)$values['limit'], (string)$values['heading'], (string)$accent );
    }
}
