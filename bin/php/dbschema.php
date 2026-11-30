#!/usr/bin/env php
<?php
/**
 * The newsletter tables on every engine: the generated schema files, the update files, the schema check and the
 * upgrade check
 *
 * Usage:
 *   php extension/cjw_newsletter/bin/php/dbschema.php [options]   (or ./console ext:cjw_newsletter:dbschema)
 *   --help shows the options; doc/databases.md is the guide.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 */

require_once dirname( __FILE__ ) . '/../../../../autoload.php';

// The code is in extension/cjw_newsletter/classes/runnable/commands/php_dbschema.php; this file is the entry point.
\Exponential\Command\Extension\CjwNewsletter\Dbschema::main( __FILE__ );
