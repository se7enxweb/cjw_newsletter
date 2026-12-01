<?php
/**
 * An edition row whose content is gone (attribute, version or list node removed) answers no list content instead of
 * a fatal error: the send pages and the cronjob meet such rows after content was removed. Live style; skipped
 * without an installation:
 *
 *   EXP_TEST_SITEACCESS=admin CJWNL_TEST_LIST_OBJECT_ID=<list> php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterEditionGoneContentTest.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once __DIR__ . '/fixtures/queue/cjwNewsletterQueueLiveTestCase.php';

class cjwNewsletterEditionGoneContentTest extends cjwNewsletterQueueLiveTestCase
{
    public function testAnEditionWithoutItsContentAttributeHasNoListContent()
    {
        $edition = new CjwNewsletterEdition( array( 'contentobject_attribute_id' => 2147483000, 'contentobject_attribute_version' => 1 ) );
        $this->assertNull( $edition->attribute( 'list_attribute_content' ) );
    }
}
