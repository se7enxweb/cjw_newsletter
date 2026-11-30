<?php
/**
 * The newsletter's event kinds for the GraphQL event journal (graphql.ini [GraphQLSettings] SchemaExtensionList[]):
 * newsletter.subscription.confirmed and newsletter.unsubscribed, which CjwNewsletterGraphQLHooks notes.
 *
 * The kernel reads event kinds from the schema extensions that also implement expGraphQLEventExtension. That interface
 * is newer than the GraphQL API, so this file declares CjwNewsletterGraphQLEventKinds with it only where the kernel has
 * it; elsewhere the name is an alias of CjwNewsletterGraphQLEventKindsBase, a schema extension that adds nothing, and
 * the hook writes the kernel's "mutation" event instead. The file loads on every kernel with the GraphQL API.
 *
 * The extension is available where CjwNewsletterGraphQLExtension is (a list is public in the siteaccess), so the
 * kinds are known exactly there.
 *
 * @copyright Copyright CJW Network and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 * @subpackage graphql
 */

class CjwNewsletterGraphQLEventKindsBase implements expGraphQLSchemaExtension
{
    /** @var int[]|null null: cjw_newsletter.ini [GraphQLSettings] PublicListList[] */
    protected $publicListIds;

    /**
     * @param int[]|null $publicListIds
     */
    public function __construct( $publicListIds = null )
    {
        $this->publicListIds = $publicListIds === null ? null : array_map( 'intval', (array)$publicListIds );
    }

    public function isAvailable()
    {
        return class_exists( 'CjwNewsletterList' ) && count( ( new CjwNewsletterGraphQLExtension( null, $this->publicListIds ) )->configuredListIds() ) > 0;
    }

    public function name()
    {
        return 'cjw_newsletter/events/1';
    }

    /**
     * The kinds (expGraphQLEventExtension::eventKinds()): bound to the list's content object, fields listId and
     * status, never anything of the person.
     *
     * @return array
     */
    public function eventKinds()
    {
        return CjwNewsletterGraphQLHooks::eventKinds();
    }

    public function queryFields( expGraphQLTypes $types )
    {
        return array();
    }

    public function locationFields( expGraphQLTypes $types )
    {
        return array();
    }

    public function datatypes()
    {
        return array();
    }

    public function fieldMapping( array $attribute, expGraphQLTypes $types )
    {
        return null;
    }
}

if ( interface_exists( 'expGraphQLEventExtension' ) )
{
    class CjwNewsletterGraphQLEventKinds extends CjwNewsletterGraphQLEventKindsBase implements expGraphQLEventExtension
    {
    }
}
else
{
    class_alias( 'CjwNewsletterGraphQLEventKindsBase', 'CjwNewsletterGraphQLEventKinds' );
}

?>
