<?php
/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 */

namespace Exponential\Command\Extension\CjwNewsletter
{

/**
 * ext:cjw_newsletter:dbschema - the newsletter tables on every engine: the schema files, the update files, the
 * schema check and the upgrade check (CjwNewsletterDbSchema).
 */
class Dbschema extends \Exponential\Runnable\Command
{
    public function run()
    {
        $this->script( array( 'description' => "The newsletter tables on every engine (SQLite, PostgreSQL, MariaDB/MySQL, Oracle, SQL Server, MongoDB)\n" .
                                               "\n" .
                                               "--write-files        writes sql/oracle/schema.sql, sql/sqlserver/schema.sql and sql/mongodb/schema.json\n" .
                                               "                     from share/db_schema.dba with the kernel's schema handlers (no database needed)\n" .
                                               "--check-files        fails when one of those files differs from what --write-files writes\n" .
                                               "--print=<engine> --table=<t> [--column=<c>]\n" .
                                               "                     the SQL (MongoDB: JSON) of a table or a column, the start of a new update file\n" .
                                               "--install            creates the newsletter tables the database lacks (as exp:upgrade:database does)\n" .
                                               "--check              compares the newsletter tables of the siteaccess's database with share/db_schema.dba\n" .
                                               "--update --from=<v>  lists the update files the database runs from release <v> on; --apply runs them\n" .
                                               "--baseline           prints the engine and the oldest release its update files start from\n" .
                                               "--upgrade-check --from=<v> --from-schema=<dba> --upgrade-db=<name> --fresh-db=<name>\n" .
                                               "                     creates the schema of release <v> in the database <upgrade-db>, runs the update\n" .
                                               "                     files, creates the current schema in <fresh-db> and compares the two. Both\n" .
                                               "                     databases are on the site's server and engine; their newsletter tables are dropped\n" .
                                               "                     first. On Oracle the names are users, with the password CJWNL_SCRATCH_DB_PASSWORD\n" .
                                               "                     of the environment (as on every engine when it is set)\n" .
                                               "Guide: extension/cjw_newsletter/doc/databases.md",
                              'use-session' => false, 'use-modules' => false, 'use-extensions' => true ) );
        $options = $this->startup( '[write-files][check-files][print:][table:][column:][check][level:][update][from:][to:][apply][upgrade-check][from-schema:][upgrade-db:][fresh-db:][baseline][install][from-sql:]', '', array(
            'write-files' => 'Write the generated schema files of Oracle, SQL Server and MongoDB',
            'check-files' => 'Fail when a generated schema file is not current',
            'print' => 'Print the SQL of --table (and --column) for an engine: mysql, postgresql, sqlite, oracle, sqlserver, mongodb',
            'table' => 'The table for --print',
            'column' => 'The column for --print (an ALTER TABLE ... ADD)',
            'check' => 'Compare the newsletter tables of the database with share/db_schema.dba',
            'level' => 'What fails --check and --upgrade-check: tables, columns or definitions (default: types, defaults, NOT NULL and indexes too)',
            'update' => 'List (with --apply: run) the update files from --from on',
            'from' => 'The release the database is at',
            'to' => 'The last release to update to (default: the newest)',
            'apply' => 'Run the update files (--update)',
            'upgrade-check' => 'Upgrade check in two databases of the site\'s server',
            'from-schema' => 'share/db_schema.dba of the release --from (e.g. git show <from>:share/db_schema.dba)',
            'from-sql' => 'The schema file of the release --from for this engine (sql/<engine>/schema.sql of that release): how its sites were installed; without it the old schema comes from --from-schema',
            'upgrade-db' => 'The database (Oracle: user) that gets the old schema and the update files',
            'fresh-db' => 'The database (Oracle: user) that gets the current schema',
            'install' => 'Create the newsletter tables the database lacks, from share/db_schema.dba (none dropped or changed)',
            'baseline' => 'Print the engine of the database and the oldest release its update files start from',
        ) );
        $level = $options['level'] ? $options['level'] : 'definitions';
        if ( !in_array( $level, array( 'tables', 'columns', 'definitions' ), true ) )
            return $this->done( 2, "FAIL --level is tables, columns or definitions" );
        try
        {
            if ( $options['write-files'] || $options['check-files'] )
                return $this->files( (bool)$options['write-files'] );
            if ( $options['print'] )
                return $this->printSql( \CjwNewsletterDbSchema::engineName( $options['print'] ), (string)$options['table'], $options['column'] ? (string)$options['column'] : null );
            if ( $options['check'] )
                return $this->check( $level );
            if ( $options['install'] )
            {
                $db = \eZDB::instance();
                \CjwNewsletterDbSchema::install( $db, \CjwNewsletterDbSchema::schema() );
                return $this->done( 0, 'PASS every table of share/db_schema.dba exists (' . \CjwNewsletterDbSchema::engine( $db ) . ')' );
            }
            if ( $options['update'] )
                return $this->update( (string)$options['from'], $options['to'] ? (string)$options['to'] : null, (bool)$options['apply'] );
            if ( $options['baseline'] )
            {
                $engine = \CjwNewsletterDbSchema::engine( \eZDB::instance() );
                return $this->done( 0, $engine . ' ' . \CjwNewsletterDbSchema::baseline( $engine ) );
            }
            if ( $options['upgrade-check'] )
                return $this->upgradeCheck( (string)$options['from'], (string)$options['from-schema'], (string)$options['upgrade-db'], (string)$options['fresh-db'], $level, (string)$options['from-sql'] );
        }
        catch ( \Exception $e )
        {
            return $this->done( 1, 'FAIL ' . $e->getMessage() );
        }
        return $this->done( 2, 'Nothing to do: --write-files, --check-files, --print, --check, --update or --upgrade-check (--help)' );
    }

    protected function done( $code, $text = false )
    {
        if ( $text !== false )
            $code ? $this->error( $text ) : $this->output( $text );
        $this->shutdown( $code );
        return $code;
    }

    protected function files( $write )
    {
        $base = \CjwNewsletterDbSchema::baseDir();
        $stale = array();
        foreach ( \CjwNewsletterDbSchema::GENERATED as $engine )
        {
            $file = \CjwNewsletterDbSchema::schemaFile( $engine );
            $text = \CjwNewsletterDbSchema::generatedFile( $engine );
            if ( $text === false )
                return $this->done( 1, "FAIL no schema handler wrote SQL for $engine (oracle needs the extension ezoracle)" );
            $current = is_file( "$base/$file" ) ? file_get_contents( "$base/$file" ) : null;
            if ( $current === $text )
            {
                $this->output( "PASS $file is current" );
                continue;
            }
            if ( !$write )
            {
                $stale[] = $file;
                $this->error( "FAIL $file is not what share/db_schema.dba gives (run --write-files)" );
                continue;
            }
            if ( $current !== null && strpos( $current, \CjwNewsletterDbSchema::GENERATED_MARK ) === false )
                return $this->done( 1, "FAIL $file was not generated; not overwritten" );
            if ( !is_dir( dirname( "$base/$file" ) ) )
                mkdir( dirname( "$base/$file" ), 0755, true );
            file_put_contents( "$base/$file", $text );
            $this->output( "PASS wrote $file" );
        }
        return $this->done( $stale ? 1 : 0 );
    }

    protected function printSql( $engine, $table, $column )
    {
        if ( $table === '' )
            return $this->done( 2, 'FAIL --print needs --table' );
        $text = \CjwNewsletterDbSchema::printSql( $engine, $table, $column );
        if ( $text === false || trim( $text ) === '' )
            return $this->done( 1, "FAIL nothing for $engine, $table" . ( $column ? ".$column" : '' ) . ' (not in share/db_schema.dba, or no schema handler)' );
        $this->output( rtrim( $text ) );
        return $this->done( 0 );
    }

    protected function report( array $differences, $level, $what )
    {
        $failed = 0;
        foreach ( $differences as $difference )
        {
            $fails = \CjwNewsletterDbSchema::fails( $difference, $level );
            $failed += $fails ? 1 : 0;
            $this->output( ( $fails ? 'DIFF ' : 'NOTE ' ) . $difference[1] );
        }
        if ( $failed )
            return $this->done( 1, "FAIL $what: $failed difference(s) at the level $level" );
        return $this->done( 0, "PASS $what" . ( $differences ? ' (' . count( $differences ) . ' note(s) below the level ' . $level . ')' : '' ) );
    }

    protected function check( $level )
    {
        $db = \eZDB::instance();
        $engine = \CjwNewsletterDbSchema::engine( $db );
        $schema = \CjwNewsletterDbSchema::schema();
        $this->output( "database engine: $engine; tables in share/db_schema.dba: " . count( $schema ) );
        $differences = \CjwNewsletterDbSchema::compare( $db, \CjwNewsletterDbSchema::live( $db, array_keys( $schema ) ), \CjwNewsletterDbSchema::expected( $db, $schema ), true );
        return $this->report( $differences, $level, "the newsletter tables of the database equal share/db_schema.dba ($engine)" );
    }

    protected function update( $from, $to, $apply )
    {
        if ( $from === '' )
            return $this->done( 2, 'FAIL --update needs --from=<the release the database is at>' );
        $db = \eZDB::instance();
        $engine = \CjwNewsletterDbSchema::engine( $db );
        $baseline = \CjwNewsletterDbSchema::baseline( $engine );
        if ( $baseline === '' )
            return $this->done( 1, "FAIL the package has no update files for $engine" );
        if ( version_compare( $from, $baseline, '<' ) )
            return $this->done( 1, "FAIL the update files of $engine start at $baseline; a database at $from cannot be updated by them" );
        $files = \CjwNewsletterDbSchema::updateFiles( $engine, $from, $to );
        $this->output( "database engine: $engine; " . count( $files ) . " update file(s) from $from" . ( $to ? " to $to" : '' ) );
        foreach ( $files as $file )
        {
            $relative = substr( $file['path'], strlen( \CjwNewsletterDbSchema::baseDir() ) + 1 );
            if ( !$apply )
            {
                $this->output( "  $relative" );
                continue;
            }
            $this->output( "  $relative: " . \CjwNewsletterDbSchema::applyUpdateFile( $db, $file['path'] ) );
        }
        return $this->done( 0, $apply ? 'PASS updated' : ( $files ? '(dry run: --apply runs them)' : 'PASS nothing to update' ) );
    }

    protected function upgradeCheck( $from, $fromSchema, $upgradeDb, $freshDb, $level, $fromSql = '' )
    {
        if ( $from === '' || $fromSchema === '' || $upgradeDb === '' || $freshDb === '' || $upgradeDb === $freshDb )
            return $this->done( 2, 'FAIL --upgrade-check needs --from, --from-schema, --upgrade-db and --fresh-db (two different databases)' );
        $old = \CjwNewsletterDbSchema::readDba( $fromSchema );
        if ( !$old )
            return $this->done( 1, "FAIL $fromSchema holds no tables" );
        $engine = \CjwNewsletterDbSchema::engine( \eZDB::instance() );
        $baseline = \CjwNewsletterDbSchema::baseline( $engine );
        if ( $baseline === '' || version_compare( $from, $baseline, '<' ) )
            return $this->done( 1, "FAIL the update files of $engine start at " . ( $baseline ?: '(none)' ) . "; no upgrade check from $from" );
        $schema = \CjwNewsletterDbSchema::schema();
        $password = getenv( 'CJWNL_SCRATCH_DB_PASSWORD' );
        $password = $password === false ? null : $password;
        $all = array_unique( array_merge( array_keys( $old ), array_keys( $schema ) ) );

        $upgrade = \CjwNewsletterDbSchema::connect( $upgradeDb, $password );
        \CjwNewsletterDbSchema::drop( $upgrade, $all );
        if ( $fromSql !== '' )
        {
            if ( !is_readable( $fromSql ) )
                return $this->done( 1, "FAIL $fromSql cannot be read" );
            $n = \CjwNewsletterDbSchema::run( $upgrade, \CjwNewsletterDbSchema::splitStatements( file_get_contents( $fromSql ), $engine ) );
            $this->output( "$upgradeDb: the schema file of $from ($n statements)" );
        }
        else
        {
            \CjwNewsletterDbSchema::install( $upgrade, $old );
            $this->output( "$upgradeDb: the schema of $from from its share/db_schema.dba (" . count( $old ) . " tables)" );
        }
        $files = \CjwNewsletterDbSchema::updateFiles( $engine, $from );
        foreach ( $files as $file )
            $this->output( "$upgradeDb: " . basename( dirname( $file['path'] ) ) . '/' . basename( $file['path'] ) . ': ' . \CjwNewsletterDbSchema::applyUpdateFile( $upgrade, $file['path'] ) );
        if ( !$files )
            $this->output( "$upgradeDb: no update file after $from" );

        $fresh = \CjwNewsletterDbSchema::connect( $freshDb, $password );
        \CjwNewsletterDbSchema::drop( $fresh, $all );
        \CjwNewsletterDbSchema::install( $fresh, $schema );
        $this->output( "$freshDb: the current schema (" . count( $schema ) . " tables)" );

        $differences = \CjwNewsletterDbSchema::compare( $upgrade, \CjwNewsletterDbSchema::live( $upgrade, $all ), \CjwNewsletterDbSchema::live( $fresh, $all ) );
        // and the fresh one has the tables and columns of share/db_schema.dba, so the comparison is not between two
        // wrong databases (the definitions against the .dba are --check's part: here they are notes)
        foreach ( \CjwNewsletterDbSchema::compare( $fresh, \CjwNewsletterDbSchema::live( $fresh, $all ), \CjwNewsletterDbSchema::expected( $fresh, $schema ), true ) as $difference )
            $differences[] = array( $difference[0] === 'definitions' ? 'note' : $difference[0], "$freshDb against share/db_schema.dba: " . $difference[1] );
        return $this->report( $differences, $level, "$from + " . count( $files ) . " update file(s) equals a new installation of this checkout ($engine)" );
    }
}

}
