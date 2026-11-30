<?php
/**
 * File containing the CjwNewsletterEditionLayout class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage layout
 */

/**
 * The mail layout an edition is composed of (a layout edition). One row per edition object, not per version: the
 * layout has draft and published states of its own and is not versioned with the edition.
 *
 * Table cjwnl_edition_layout (cjw_newsletter 5.2.0, doc/layout-editions.md). The layout is found by its identifier:
 * the id of a layout's published row can change when a draft is published, its identifier never does. layout_id
 * records the row the layout started with and is kept current when it is read.
 *
 * @package cjw_newsletter
 * @subpackage layout
 */
class CjwNewsletterEditionLayout extends eZPersistentObject
{
    /** the layout status of a draft and of the published state (explayouts) */
    const STATUS_DRAFT = 1;
    const STATUS_PUBLISHED = 2;

    static function definition()
    {
        return array(
            'fields' => array(
                'contentobject_id' => array( 'name' => 'ContentobjectId', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'layout_id' => array( 'name' => 'LayoutId', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'created' => array( 'name' => 'Created', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'creator_id' => array( 'name' => 'CreatorId', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
            ),
            'keys' => array( 'contentobject_id' ),
            'function_attributes' => array( 'layout_identifier' => 'layoutIdentifier',
                                            'published_layout' => 'publishedLayout',
                                            'draft_layout' => 'draftLayout',
                                            'is_published' => 'isPublished',
                                            'has_newer_draft' => 'hasNewerDraft',
                                            'editor_layout_id' => 'editorLayoutId' ),
            'class_name' => 'CjwNewsletterEditionLayout',
            'name' => 'cjwnl_edition_layout' );
    }

    /**
     * @param int $objectId the edition object
     * @return CjwNewsletterEditionLayout|null
     */
    static function fetchByEdition( $objectId )
    {
        if ( (int)$objectId <= 0 )
            return null;
        $row = eZPersistentObject::fetchObject( self::definition(), null, array( 'contentobject_id' => (int)$objectId ), true );
        return $row ? $row : null;
    }

    /**
     * Stores the row of an edition.
     *
     * @param int $objectId
     * @param int $layoutId
     * @param int $userId
     * @return CjwNewsletterEditionLayout
     */
    static function create( $objectId, $layoutId, $userId )
    {
        $row = new CjwNewsletterEditionLayout( array( 'contentobject_id' => (int)$objectId, 'layout_id' => (int)$layoutId,
                                                      'created' => time(), 'creator_id' => (int)$userId ) );
        $row->store();
        return $row;
    }

    /** Removes the row of an edition (the layout stays). */
    static function removeByEdition( $objectId )
    {
        eZPersistentObject::removeObject( self::definition(), array( 'contentobject_id' => (int)$objectId ) );
    }

    /** @return string the identifier a new layout of the edition gets */
    static function identifierFor( $objectId )
    {
        return 'cjwnl_edition_' . (int)$objectId;
    }

    /** @return string the identifier of the edition's layout */
    function layoutIdentifier()
    {
        if ( class_exists( 'expLayoutsLayout' ) )
        {
            $layout = expLayoutsLayout::fetch( (int)$this->attribute( 'layout_id' ) );
            if ( $layout )
                return (string)$layout->attribute( 'identifier' );
        }
        return self::identifierFor( $this->attribute( 'contentobject_id' ) );
    }

    /** @return expLayoutsLayout|false the published state of the layout */
    function publishedLayout()
    {
        return $this->layoutInState( self::STATUS_PUBLISHED );
    }

    /** @return expLayoutsLayout|false the draft of the layout */
    function draftLayout()
    {
        return $this->layoutInState( self::STATUS_DRAFT );
    }

    /** @return bool the layout has a published state */
    function isPublished()
    {
        return (bool)$this->publishedLayout();
    }

    /** @return bool the layout has a draft changed after its published state (or only a draft) */
    function hasNewerDraft()
    {
        $draft = $this->draftLayout();
        if ( !$draft )
            return false;
        $published = $this->publishedLayout();
        return !$published || (int)$draft->attribute( 'modified' ) > (int)$published->attribute( 'modified' );
    }

    /** @return int the layout the editor opens: the published one, else the draft, 0 when it is gone */
    function editorLayoutId()
    {
        $layout = $this->publishedLayout();
        if ( !$layout )
            $layout = $this->draftLayout();
        return $layout ? (int)$layout->attribute( 'id' ) : 0;
    }

    /**
     * @param int $status
     * @return expLayoutsLayout|false
     */
    protected function layoutInState( $status )
    {
        if ( !class_exists( 'expLayoutsLayout' ) )
            return false;
        $layout = expLayoutsLayout::fetchByIdentifier( $this->layoutIdentifier(), (int)$status );
        if ( $layout && $status === self::STATUS_PUBLISHED && (int)$layout->attribute( 'id' ) !== (int)$this->attribute( 'layout_id' ) )
        {
            // the published row got a new id: the row follows it
            $this->setAttribute( 'layout_id', (int)$layout->attribute( 'id' ) );
            $this->store();
        }
        return $layout ? $layout : false;
    }
}
