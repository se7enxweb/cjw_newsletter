<?php
/**
 * File containing the CjwNewsletterArticlesBlockHandler class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage layout
 */

/**
 * The block newsletter_articles of mail layouts: the newsletter articles below the edition, in the order of the
 * edition (priority), as the bundled skins show them. Articles taken from an article pool are such articles, so the
 * block shows them too. The output command names the edition (editionNodeId) before the layout is rendered; the
 * mail templates fetch the nodes, in the language of the output.
 *
 * @package cjw_newsletter
 * @subpackage layout
 */
class CjwNewsletterArticlesBlockHandler implements expLayoutsBlockHandlerInterface
{
    /** @var int the main node of the edition being rendered (0: none, the block shows nothing) */
    static $editionNodeId = 0;

    public function getParameters()
    {
        return array(
            'limit' => array( 'name' => 'Most articles (0: all)', 'type' => 'integer', 'default' => 0 ),
            'show_intro' => array( 'name' => 'Show the intro', 'type' => 'checkbox', 'default' => '1' ),
        );
    }

    /**
     * @param array $block
     * @return array( 'node_ids' => int[] in the order of the edition, 'limit' => int, 'show_intro' => bool )
     */
    public function getValues( $block )
    {
        $params = is_array( $block ) && isset( $block['parameters'] ) && is_array( $block['parameters'] ) ? $block['parameters'] : array();
        $limit = isset( $params['limit'] ) && is_numeric( $params['limit'] ) ? max( 0, (int)$params['limit'] ) : 0;
        $showIntro = !isset( $params['show_intro'] ) || (string)$params['show_intro'] !== '0' && (string)$params['show_intro'] !== '';
        $nodeIds = array();
        if ( self::$editionNodeId > 0 && class_exists( 'eZContentObjectTreeNode' ) )
        {
            $children = eZContentObjectTreeNode::subTreeByNodeID( array( 'Depth' => 1, 'DepthOperator' => 'eq',
                'ClassFilterType' => 'include', 'ClassFilterArray' => array( 'cjw_newsletter_article' ),
                'Limitation' => array(), 'AsObject' => false ), (int)self::$editionNodeId );
            $nodeIds = self::orderByPriority( is_array( $children ) ? $children : array(), $limit );
        }
        return array( 'node_ids' => $nodeIds, 'limit' => $limit, 'show_intro' => $showIntro );
    }

    /**
     * @param array $children rows with node_id and priority
     * @param int $limit 0 = all
     * @return int[] the node ids by priority, then node id
     */
    static function orderByPriority( array $children, $limit = 0 )
    {
        usort( $children, function ( $a, $b ) {
            $p = (int)$a['priority'] <=> (int)$b['priority'];
            return $p !== 0 ? $p : (int)$a['node_id'] <=> (int)$b['node_id'];
        } );
        $ids = array_map( function ( $row ) { return (int)$row['node_id']; }, $children );
        return $limit > 0 ? array_slice( $ids, 0, (int)$limit ) : $ids;
    }
}
