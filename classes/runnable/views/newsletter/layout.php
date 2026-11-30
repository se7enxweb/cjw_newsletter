<?php
/**
 * An edition composed of blocks (layout edition): newsletter/layout/<action>/<edition object id>
 *
 *   compose  (POST ComposeButton) the edition gets a mail layout (or keeps the one it has); the layout editor opens
 *   open     the layout editor on the edition's layout
 *   detach   (POST DetachButton) the edition is a classic one again; refused once it was sent
 *   check    the mail check: what will not work in mail programs
 *
 * Needs the function newsletter/editorial and content/edit of the edition; editing the layout itself needs what any
 * layout needs in the layout editor.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 */

namespace Exponential\View\Extension\CjwNewsletter\Newsletter
{

class Layout extends \Exponential\Runnable\ModuleView
{
    public function run( array $scope )
    {
        foreach ( array_keys( $scope ) as $__name )
            if ( $__name !== 'this' && $__name !== 'scope' )
                ${$__name} = &$scope[$__name];
        unset( $__name );

        $module = $Params['Module'];
        $http = \eZHTTPTool::instance();
        $tr = 'cjw_newsletter/layout';
        $action = isset( $Params['Action'] ) ? (string)$Params['Action'] : '';
        $objectId = isset( $Params['EditionContentObjectId'] ) ? (int)$Params['EditionContentObjectId'] : 0;
        $edition = $objectId > 0 ? \eZContentObject::fetch( $objectId ) : null;
        if ( !in_array( $action, array( 'compose', 'open', 'detach', 'check' ), true )
             || !$edition instanceof \eZContentObject || $edition->attribute( 'class_identifier' ) !== 'cjw_newsletter_edition' )
            return $this->viewResult( null, $module->handleError( \eZError::KERNEL_NOT_AVAILABLE, 'kernel' ) );
        if ( !\CjwNewsletterLayoutOutput::available() )
            return $this->viewResult( null, $module->handleError( \eZError::KERNEL_NOT_AVAILABLE, 'kernel' ) );
        if ( !\CjwNewsletterLayoutEditions::canEdit( $edition ) )
            return $this->viewResult( null, $module->handleError( \eZError::KERNEL_ACCESS_DENIED, 'kernel' ) );

        $nodeId = (int)$edition->attribute( 'main_node_id' );
        $editionPath = '/content/view/full/' . $nodeId;
        $returnPath = $editionPath;
        \eZURI::transformURI( $returnPath );
        $row = \CjwNewsletterLayoutOutput::layoutOf( $objectId );

        switch ( $action )
        {
            case 'compose':
                if ( !$http->hasPostVariable( 'ComposeButton' ) )
                    return $this->viewResult( null, $module->redirectTo( $editionPath ) );
                $row = \CjwNewsletterLayoutEditions::compose( $edition, (int)\eZUser::currentUserID() );
                if ( !$row )
                {
                    \CjwNewsletterUI::notice( 'error', \ezpI18n::tr( $tr, 'The layout of the edition could not be made.' ) );
                    return $this->viewResult( null, $module->redirectTo( $editionPath ) );
                }
                return $this->viewResult( null, $module->redirectTo( \CjwNewsletterLayoutEditions::editorPath( $row->editorLayoutId(), $returnPath ) ) );

            case 'open':
                if ( !$row || $row->editorLayoutId() <= 0 )
                {
                    \CjwNewsletterUI::notice( 'warning', \ezpI18n::tr( $tr, 'This edition has no layout. Choose "Compose with blocks" first.' ) );
                    return $this->viewResult( null, $module->redirectTo( $editionPath ) );
                }
                return $this->viewResult( null, $module->redirectTo( \CjwNewsletterLayoutEditions::editorPath( $row->editorLayoutId(), $returnPath ) ) );

            case 'detach':
                if ( $http->hasPostVariable( 'DetachButton' ) )
                {
                    $result = \CjwNewsletterLayoutEditions::detach( $objectId );
                    if ( $result === true )
                        \CjwNewsletterUI::notice( 'feedback', \ezpI18n::tr( $tr, 'The edition is rendered by its skin again. Its layout is kept as an unused mail layout.' ) );
                    else
                        \CjwNewsletterUI::notice( 'error', $result );
                }
                return $this->viewResult( null, $module->redirectTo( $editionPath ) );
        }

        // check
        $check = \CjwNewsletterLayoutHooks::fetchCheck( $nodeId );
        $tpl = \eZTemplate::factory();
        $tpl->setVariable( 'edition', $edition );
        $tpl->setVariable( 'check', $check['result'] );
        $tpl->setVariable( 'editor_url', $row && $row->editorLayoutId() > 0 ? \CjwNewsletterLayoutEditions::editorPath( $row->editorLayoutId(), $returnPath ) : '' );
        $tpl->setVariable( 'notices', \CjwNewsletterUI::takeNotices() );
        $Result = array();
        $Result['content'] = $tpl->fetch( 'design:newsletter/layout/check.tpl' );
        $Result['path'] = \CjwNewsletterEditorialUI::path( array( $nodeId > 0 ? 'content/view/full/' . $nodeId : 0 => $edition->attribute( 'name' ),
                                                                  \ezpI18n::tr( $tr, 'Mail check' ) ) );
        return $this->viewResult( $Result, null );
    }
}

}
