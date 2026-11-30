#!/usr/bin/env php
<?php
/**
 * For the engine CI: imports the newsletter classes, builds the newsletter tree (root, system, one list) where it
 * is missing and prints the object id of a newsletter list as "CJWNL_TEST_LIST_OBJECT_ID=<id>".
 *
 *   php extension/cjw_newsletter/tests/ci/newsletter-list.php -s admin
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once dirname( __FILE__ ) . '/../../../../autoload.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array( 'description' => 'Newsletter classes, tree and list for the engine CI',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$script->getOptions();
$script->initialize();

$admin = eZUser::fetchByName( 'admin' );
if ( $admin )
    eZUser::setCurrentlyLoggedInUser( $admin, $admin->attribute( 'contentobject_id' ) );

foreach ( CjwNewsletterClassInstaller::install() as $identifier => $state )
    $cli->output( "class $identifier: $state" );
$report = array();
$rootID = CjwNewsletterClassInstaller::installTree( null, $report );
foreach ( $report as $key => $state )
    $cli->output( "tree $key: $state" );

$listID = 0;
$class = eZContentClass::fetchByIdentifier( 'cjw_newsletter_list' );
if ( $class )
{
    $objects = eZContentObject::fetchSameClassList( $class->attribute( 'id' ), true, 0, 1 );
    if ( $objects )
        $listID = (int)$objects[0]->attribute( 'id' );
}
if ( !$rootID || !$listID )
{
    $cli->error( 'FAIL no newsletter list' );
    $script->shutdown( 1 );
}
$cli->output( "CJWNL_TEST_LIST_OBJECT_ID=$listID" );
$script->shutdown( 0 );
