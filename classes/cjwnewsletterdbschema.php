<?php
/**
 * File containing the CjwNewsletterDbSchema class
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 */

/**
 * The newsletter's tables on every engine: the schema files, the update files and the checks.
 *
 * share/db_schema.dba is the one definition. A new installation gets the tables from it through the kernel's schema
 * handler of its engine (the installer, or exp:upgrade:database for an extension switched on later). The files
 * sql/oracle/schema.sql, sql/sqlserver/schema.sql and sql/mongodb/schema.json are written from it by the same
 * handlers (bin/php/dbschema.php --write-files), so they cannot drift; sql/{mysql,postgresql,sqlite}/schema.sql are
 * older hand-written files of the same schema.
 *
 * An existing database is brought to a newer release by the update files of its engine:
 * update/database/<engine>/<x.y>/dbupdate-<from>-to-<to>.sql (.json for MongoDB), MariaDB with MySQL's files. A
 * file covers every release from <from> up to <to>; a database at any version below <to> runs it, in the order of
 * the targets. Each engine's files start at its baseline: the oldest release from which they carry a database to
 * the current schema (the new engines start at 4.3.3; a site on them older than that installs fresh).
 *
 * The static helpers up to splitStatements() need no kernel (the package tests use them); the rest work on eZDB
 * connections with the kernel's schema handlers.
 */
class CjwNewsletterDbSchema
{
    const ENGINES = array( 'mysql', 'postgresql', 'sqlite', 'oracle', 'sqlserver', 'mongodb' );

    /** The engines whose schema file is written from share/db_schema.dba. */
    const GENERATED = array( 'oracle', 'sqlserver', 'mongodb' );

    /** In every generated file; a file without it is not rewritten. */
    const GENERATED_MARK = 'Generated from share/db_schema.dba by bin/php/dbschema.php --write-files';

    /** The oldest release each engine's update files start from. */
    const BASELINES = array( 'mysql' => '4.1.20', 'postgresql' => '4.1.20', 'sqlite' => '4.1.20',
                             'oracle' => '4.3.3', 'sqlserver' => '4.3.3', 'mongodb' => '4.3.3' );

    /** What a MongoDB update file may hold. */
    const MONGO_UPDATE_KEYS = array( 'from', 'to', 'comment', 'collections', 'fields', 'drop_fields', 'drop_indexes', 'drop_collections' );

    public static function baseDir()
    {
        return dirname( __DIR__ );
    }

    /**
     * The tables of a .dba file, without its _info.
     *
     * @param string $file
     * @return array table => definition
     */
    public static function readDba( $file )
    {
        if ( !is_readable( $file ) )
            return array();
        $schema = ( static function ( $__file ) { $schema = false; include $__file; return $schema; } )( $file );
        if ( isset( $schema['schema'] ) && is_array( $schema['schema'] ) )
            $schema = $schema['schema'];
        if ( !is_array( $schema ) )
            return array();
        unset( $schema['_info'] );
        return $schema;
    }

    /**
     * The engine name of a driver: mysql (MariaDB too), postgresql, sqlite, oracle, sqlserver, mongodb, or the
     * driver's own name in lower case.
     *
     * @param string $name eZDBInterface::databaseName() or a DatabaseImplementation
     * @return string
     */
    public static function engineName( $name )
    {
        $name = strtolower( trim( (string)$name ) );
        if ( strpos( $name, 'mongo' ) === 0 )
            return 'mongodb';
        $map = array( 'mysqli' => 'mysql', 'ezmysqli' => 'mysql', 'ezmysql' => 'mysql', 'mariadb' => 'mysql',
                      'pgsql' => 'postgresql', 'ezpostgresql' => 'postgresql',
                      'sqlite3' => 'sqlite', 'ezsqlite3' => 'sqlite',
                      'ezoracle' => 'oracle',
                      'mssql' => 'sqlserver', 'sqlsrv' => 'sqlserver', 'pdo_sqlsrv' => 'sqlserver' );
        return isset( $map[$name] ) ? $map[$name] : $name;
    }

    /** sql/<engine>/schema.sql, sql/mongodb/schema.json */
    public static function schemaFile( $engine )
    {
        return 'sql/' . $engine . '/schema.' . ( $engine === 'mongodb' ? 'json' : 'sql' );
    }

    public static function updateExtension( $engine )
    {
        return $engine === 'mongodb' ? 'json' : 'sql';
    }

    public static function baseline( $engine )
    {
        $baselines = self::BASELINES;
        return isset( $baselines[$engine] ) ? $baselines[$engine] : '';
    }

    /**
     * Every update file of an engine (unstable/ directories left out), ordered by target, then origin.
     *
     * @param string $engine
     * @param string|null $base the package directory
     * @return array list of array( path, from, to )
     */
    public static function allUpdateFiles( $engine, $base = null )
    {
        $base = $base === null ? self::baseDir() : rtrim( $base, '/' );
        $ext = self::updateExtension( $engine );
        $files = array();
        foreach ( (array)glob( "$base/update/database/$engine/*/dbupdate-*.$ext" ) as $path )
        {
            if ( !preg_match( '/^dbupdate-(\d[\w.]*?)-(?:to-)?(\d[\w.]*)\.' . $ext . '$/', basename( $path ), $m ) )
                continue;
            $files[] = array( 'path' => $path, 'from' => $m[1], 'to' => $m[2] );
        }
        usort( $files, function ( $a, $b ) {
            return version_compare( $a['to'], $b['to'] ) ?: version_compare( $a['from'], $b['from'] );
        } );
        return $files;
    }

    /**
     * The update files a database at version $from runs to reach $to (null: the newest): each file whose target is
     * newer than the version reached so far, in the order of the targets.
     *
     * @param string $engine
     * @param string $from
     * @param string|null $to
     * @param string|null $base
     * @return array list of array( path, from, to )
     */
    public static function updateFiles( $engine, $from, $to = null, $base = null )
    {
        $out = array();
        $current = (string)$from;
        foreach ( self::allUpdateFiles( $engine, $base ) as $file )
        {
            if ( version_compare( $file['to'], $current, '<=' ) )
                continue;
            if ( $to !== null && version_compare( $file['to'], $to, '>' ) )
                break;
            $out[] = $file;
            $current = $file['to'];
        }
        return $out;
    }

    /**
     * The collections and indexes MongoDB gets for a schema, as expMongoSchema creates them: an index per DBA index,
     * unique for a primary or unique one.
     *
     * @param array $schema table => definition
     * @return array list of array( name, indexes => list of array( keys, options ) )
     */
    public static function mongoCollections( array $schema )
    {
        ksort( $schema );
        $collections = array();
        foreach ( $schema as $table => $def )
        {
            if ( $table === '_info' || !is_array( $def ) )
                continue;
            $indexes = array();
            foreach ( isset( $def['indexes'] ) ? (array)$def['indexes'] : array() as $name => $index )
            {
                $keys = array();
                foreach ( (array)$index['fields'] as $field )
                    $keys[is_array( $field ) ? $field['name'] : $field] = 1;
                $options = array( 'name' => (string)$name );
                if ( isset( $index['type'] ) && ( $index['type'] === 'primary' || $index['type'] === 'unique' ) )
                    $options['unique'] = true;
                $indexes[] = array( 'keys' => $keys, 'options' => $options );
            }
            $collections[] = array( 'name' => (string)$table, 'indexes' => $indexes );
        }
        return $collections;
    }

    /**
     * What is wrong with a MongoDB update file (empty when nothing).
     *
     * @param array $update the decoded JSON
     * @return string[]
     */
    public static function mongoUpdateErrors( array $update )
    {
        $errors = array();
        foreach ( array_diff( array_keys( $update ), self::MONGO_UPDATE_KEYS ) as $key )
            $errors[] = "unknown key $key";
        foreach ( isset( $update['collections'] ) ? (array)$update['collections'] : array() as $i => $collection )
        {
            if ( empty( $collection['name'] ) )
                $errors[] = "collections[$i]: no name";
            foreach ( isset( $collection['indexes'] ) ? (array)$collection['indexes'] : array() as $j => $index )
                if ( empty( $index['keys'] ) || empty( $index['options']['name'] ) )
                    $errors[] = "collections[$i].indexes[$j]: keys and options.name are required";
        }
        foreach ( array( 'fields', 'drop_fields' ) as $key )
            foreach ( isset( $update[$key] ) ? (array)$update[$key] : array() as $i => $field )
                if ( empty( $field['collection'] ) || empty( $field['field'] ) || ( $key === 'fields' && !array_key_exists( 'default', $field ) ) )
                    $errors[] = "{$key}[$i]: collection and field" . ( $key === 'fields' ? ' and default' : '' ) . ' are required';
        foreach ( isset( $update['drop_indexes'] ) ? (array)$update['drop_indexes'] : array() as $i => $index )
            if ( empty( $index['collection'] ) || empty( $index['name'] ) )
                $errors[] = "drop_indexes[$i]: collection and name are required";
        return $errors;
    }

    /**
     * The statements of an SQL file: split at ";" at the end of a statement outside quotes and comments; on Oracle
     * a PL/SQL block (BEGIN, DECLARE, CREATE OR REPLACE TRIGGER ...) runs up to a line "/" and keeps its "END;"; on
     * SQL Server a line "GO" ends a batch as well.
     *
     * @param string $text
     * @param string $engine
     * @return string[]
     */
    public static function splitStatements( $text, $engine )
    {
        $text = str_replace( "\r\n", "\n", (string)$text );
        if ( $engine === 'oracle' )
        {
            $out = array();
            $plain = '';
            $block = null;
            foreach ( explode( "\n", $text ) as $line )
            {
                if ( $block !== null )
                {
                    if ( trim( $line ) === '/' )
                    {
                        $out[] = rtrim( $block );
                        $block = null;
                    }
                    else
                        $block .= $line . "\n";
                    continue;
                }
                // comment lines before a block (the header of an update file) are no statement of their own
                if ( trim( preg_replace( '/^\s*--.*$/m', '', $plain ) ) === '' && preg_match( '/^\s*(BEGIN|DECLARE|CREATE\s+OR\s+REPLACE\s+(TRIGGER|PROCEDURE|FUNCTION|PACKAGE))\b/i', $line ) )
                {
                    $plain = '';
                    $block = $line . "\n";
                    continue;
                }
                if ( trim( $line ) === '/' )
                    continue;
                $plain .= $line . "\n";
                if ( preg_match( '/;\s*$/', $line ) )
                {
                    foreach ( self::splitPlain( $plain, false ) as $statement )
                        $out[] = $statement;
                    $plain = '';
                }
            }
            if ( $block !== null && trim( $block ) !== '' )
                $out[] = rtrim( $block );
            foreach ( self::splitPlain( $plain, false ) as $statement )
                $out[] = $statement;
            return $out;
        }
        if ( $engine === 'sqlserver' )
            $text = preg_replace( '/^[ \t]*GO[ \t]*$/mi', ';', $text );
        return self::splitPlain( $text, $engine === 'mysql' );
    }

    /**
     * @param string $text
     * @param bool $backslashEscapes MySQL's \' in strings
     * @return string[]
     */
    protected static function splitPlain( $text, $backslashEscapes )
    {
        $out = array();
        $buf = '';
        $len = strlen( $text );
        $quote = null;
        for ( $i = 0; $i < $len; $i++ )
        {
            $c = $text[$i];
            $next = $i + 1 < $len ? $text[$i + 1] : '';
            if ( $quote === null )
            {
                if ( $c === '-' && $next === '-' )
                {
                    $end = strpos( $text, "\n", $i );
                    $i = $end === false ? $len : $end;
                    $buf .= "\n";
                    continue;
                }
                if ( $c === '/' && $next === '*' )
                {
                    $end = strpos( $text, '*/', $i + 2 );
                    $i = $end === false ? $len : $end + 1;
                    continue;
                }
                if ( $c === "'" || $c === '"' || $c === '`' )
                    $quote = $c;
                else if ( $c === '$' && preg_match( '/\G\$([A-Za-z_]*)\$/', $text, $m, 0, $i ) )
                {
                    $end = strpos( $text, $m[0], $i + strlen( $m[0] ) );
                    $end = $end === false ? $len : $end + strlen( $m[0] );
                    $buf .= substr( $text, $i, $end - $i );
                    $i = $end - 1;
                    continue;
                }
                else if ( $c === ';' )
                {
                    if ( trim( $buf ) !== '' )
                        $out[] = trim( $buf );
                    $buf = '';
                    continue;
                }
            }
            else if ( $c === $quote )
            {
                if ( $next === $quote )
                {
                    $buf .= $c . $c;
                    $i++;
                    continue;
                }
                $quote = null;
            }
            else if ( $backslashEscapes && $c === '\\' && $quote !== '`' )
            {
                $buf .= $c . $next;
                $i++;
                continue;
            }
            $buf .= $c;
        }
        if ( trim( $buf ) !== '' )
            $out[] = trim( $buf );
        return $out;
    }

    // ---- with the kernel ------------------------------------------------------------------------------------------

    /** The package's tables (share/db_schema.dba of this checkout). */
    public static function schema()
    {
        return self::readDba( self::baseDir() . '/share/db_schema.dba' );
    }

    /** The engine of a connection. */
    public static function engine( $db )
    {
        if ( class_exists( 'expKernelTableSchema' ) )
            return self::engineName( expKernelTableSchema::type( $db ) );
        return self::engineName( $db->databaseName() );
    }

    /**
     * The text of a generated schema file.
     *
     * @param string $engine oracle, sqlserver or mongodb
     * @param array|null $schema
     * @return string|false false when the engine's handler wrote nothing
     */
    public static function generatedFile( $engine, $schema = null )
    {
        $schema = $schema === null ? self::schema() : $schema;
        $tables = implode( ', ', array_keys( $schema ) );
        if ( $engine === 'mongodb' )
        {
            $json = array( 'database' => 'cjw_newsletter',
                           'comment' => "cjw_newsletter on MongoDB: the collections and indexes the kernel's MongoDB schema handler (expMongoSchema) creates from share/db_schema.dba. " . self::GENERATED_MARK . '.',
                           'collections' => self::mongoCollections( $schema ) );
            return json_encode( $json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
        }
        $sql = expKernelTableSchema::sql( $schema, $engine );
        if ( trim( $sql ) === '' )
            return false;
        $names = array( 'oracle' => 'Oracle (extension ezoracle)', 'sqlserver' => 'Microsoft SQL Server and Azure SQL' );
        return "-- cjw_newsletter: the newsletter tables on " . $names[$engine] . ".\n"
             . "-- " . self::GENERATED_MARK . " with the kernel's\n"
             . "-- schema handler of the engine; do not edit by hand. A new installation creates the same tables from\n"
             . "-- share/db_schema.dba; this file is for a database administrator who creates them by hand.\n"
             . "-- Tables: " . wordwrap( $tables, 110, "\n--   " ) . "\n\n"
             . rtrim( $sql ) . "\n";
    }

    /**
     * The SQL of one table (CREATE TABLE with its indexes) or of one column (ALTER TABLE ... ADD), as the engine's
     * handler writes it from share/db_schema.dba: the start of a new update file.
     *
     * @param string $engine
     * @param string $table
     * @param string|null $column
     * @return string|false
     */
    public static function printSql( $engine, $table, $column = null )
    {
        $schema = self::schema();
        if ( !isset( $schema[$table] ) )
            return false;
        if ( $engine === 'mongodb' )
        {
            if ( $column !== null )
            {
                $def = isset( $schema[$table]['fields'][$column] ) ? $schema[$table]['fields'][$column] : null;
                if ( !$def )
                    return false;
                $default = array_key_exists( 'default', $def ) ? $def['default'] : null;
                if ( $default !== null && in_array( $def['type'], array( 'int', 'tinyint', 'smallint', 'bigint', 'auto_increment' ), true ) )
                    $default = (int)$default;
                return json_encode( array( 'fields' => array( array( 'collection' => $table, 'field' => $column, 'default' => $default ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
            }
            return json_encode( array( 'collections' => self::mongoCollections( array( $table => $schema[$table] ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
        }
        if ( $column === null )
            return expKernelTableSchema::sql( array( $table => $schema[$table] ), $engine );
        if ( !isset( $schema[$table]['fields'][$column] ) )
            return false;
        $handler = eZDbSchema::instance( array( 'type' => $engine, 'instance' => expKernelTableSchema::nullDB(), 'schema' => array( $table => $schema[$table] ) ) );
        if ( !$handler )
            return false;
        $local = array( $table => $schema[$table] );
        $handler->transformSchema( $local, true );
        return rtrim( (string)$handler->generateAddFieldSql( $table, $column, $local[$table]['fields'][$column], array() ) ) . "\n";
    }

    /**
     * Opens another database of the site's engine and server: the site's connection settings with another database
     * (on Oracle another user, whose name is $name; its password is $password).
     *
     * @param string $name
     * @param string|null $password
     * @return eZDBInterface
     */
    public static function connect( $name, $password = null )
    {
        $params = array( 'database' => $name );
        $engine = self::engine( eZDB::instance() );
        if ( $engine === 'oracle' )
        {
            $params = array( 'user' => $name );
            if ( $password !== null )
                $params['password'] = $password;
        }
        else if ( $password !== null )
            $params['password'] = $password;
        $db = eZDB::instance( false, $params, true );
        if ( !$db || !$db->isConnected() )
            throw new RuntimeException( "cannot connect to the database $name" );
        return $db;
    }

    /**
     * Runs statements, stopping at the first that fails.
     *
     * @param eZDBInterface $db
     * @param string[] $statements
     * @param bool $ignoreErrors
     * @return int the number that ran
     */
    public static function run( $db, array $statements, $ignoreErrors = false )
    {
        $before = class_exists( 'expAuditIndexSchema' ) ? expAuditIndexSchema::errorHandling( $db ) : eZDB::ERROR_HANDLING_STANDARD;
        $db->setErrorHandling( eZDB::ERROR_HANDLING_EXCEPTIONS );
        $n = 0;
        try
        {
            foreach ( $statements as $statement )
            {
                try
                {
                    $ok = $db->query( $statement );
                    if ( $ok === false && !$ignoreErrors )
                        throw new RuntimeException( $db->errorMessage() );
                }
                catch ( Exception $e )
                {
                    if ( !$ignoreErrors )
                        throw new RuntimeException( 'statement ' . ( $n + 1 ) . ' failed: ' . $e->getMessage() . "\n" . $statement, 0, $e );
                }
                $n++;
            }
        }
        finally
        {
            $db->setErrorHandling( $before );
        }
        return $n;
    }

    /**
     * Applies one update file to a database.
     *
     * @param eZDBInterface $db
     * @param string $path
     * @return string what was done
     */
    public static function applyUpdateFile( $db, $path )
    {
        $engine = self::engine( $db );
        if ( $engine === 'mongodb' )
        {
            $update = json_decode( (string)file_get_contents( $path ), true );
            if ( !is_array( $update ) )
                throw new RuntimeException( basename( $path ) . ': not valid JSON' );
            $errors = self::mongoUpdateErrors( $update );
            if ( $errors )
                throw new RuntimeException( basename( $path ) . ': ' . implode( '; ', $errors ) );
            return self::applyMongoUpdate( $db, $update );
        }
        $n = self::run( $db, self::splitStatements( file_get_contents( $path ), $engine ) );
        return "$n statements";
    }

    /**
     * @param eZDBInterface $db an expMongoDB
     * @param array $update
     * @return string
     */
    public static function applyMongoUpdate( $db, array $update )
    {
        $database = $db->getClient()->selectDatabase( $db->DB );
        $done = array();
        foreach ( isset( $update['collections'] ) ? $update['collections'] : array() as $collection )
        {
            $names = iterator_to_array( $database->listCollectionNames( array( 'filter' => array( 'name' => $collection['name'] ) ) ) );
            if ( !$names )
                $database->createCollection( $collection['name'] );
            foreach ( isset( $collection['indexes'] ) ? $collection['indexes'] : array() as $index )
                $database->selectCollection( $collection['name'] )->createIndex( $index['keys'], $index['options'] );
            $done[] = 'collection ' . $collection['name'];
        }
        foreach ( isset( $update['fields'] ) ? $update['fields'] : array() as $field )
        {
            $result = $database->selectCollection( $field['collection'] )->updateMany(
                array( $field['field'] => array( '$exists' => false ) ), array( '$set' => array( $field['field'] => $field['default'] ) ) );
            $done[] = $field['collection'] . '.' . $field['field'] . ' (' . $result->getModifiedCount() . ' documents)';
        }
        foreach ( isset( $update['drop_fields'] ) ? $update['drop_fields'] : array() as $field )
        {
            $database->selectCollection( $field['collection'] )->updateMany( array(), array( '$unset' => array( $field['field'] => '' ) ) );
            $done[] = 'dropped ' . $field['collection'] . '.' . $field['field'];
        }
        foreach ( isset( $update['drop_indexes'] ) ? $update['drop_indexes'] : array() as $index )
        {
            $database->selectCollection( $index['collection'] )->dropIndex( $index['name'] );
            $done[] = 'dropped index ' . $index['name'];
        }
        foreach ( isset( $update['drop_collections'] ) ? $update['drop_collections'] : array() as $name )
        {
            $database->selectCollection( $name )->drop();
            $done[] = 'dropped collection ' . $name;
        }
        return implode( ', ', $done );
    }

    /**
     * Creates the tables of a schema in a database with the engine's handler.
     *
     * @param eZDBInterface $db
     * @param array $schema
     */
    public static function install( $db, array $schema )
    {
        $messages = array();
        expKernelTableSchema::reset();
        if ( !expKernelTableSchema::install( array_keys( $schema ), $db, $schema, $messages ) )
            throw new RuntimeException( 'the tables could not be created: ' . implode( '; ', $messages ) );
        expKernelTableSchema::reset();
    }

    /**
     * Drops the given tables (collections), where they exist.
     *
     * @param eZDBInterface $db
     * @param string[] $tables
     */
    public static function drop( $db, array $tables )
    {
        $engine = self::engine( $db );
        if ( $engine === 'mongodb' )
        {
            $database = $db->getClient()->selectDatabase( $db->DB );
            foreach ( $tables as $table )
                $database->selectCollection( $table )->drop();
            return;
        }
        $handler = eZDbSchema::instance( $db );
        $live = array_map( 'strtolower', (array)expKernelTableSchema::tables( $db ) );
        foreach ( $tables as $table )
        {
            if ( !in_array( strtolower( $table ), $live, true ) )
                continue;
            self::run( $db, self::splitStatements( $handler->generateDropTable( $table, array() ), $engine ), true );
            if ( $engine === 'oracle' )
                self::run( $db, array( 'DROP SEQUENCE se_' . $table ), true );
        }
        // sequences of PostgreSQL tables made by hand-written schema files (<table>_s before 4.2) outlive the table
        if ( $engine === 'postgresql' )
            foreach ( $tables as $table )
                self::run( $db, array( "DROP SEQUENCE IF EXISTS {$table}_id_seq", "DROP SEQUENCE IF EXISTS {$table}_s" ), true );
        expKernelTableSchema::reset();
    }

    /**
     * The package's tables of a database, in the engine's own format; for MongoDB the collections with their indexes
     * (array( name => array( indexes => name => array( keys, unique ) ) )).
     *
     * @param eZDBInterface $db
     * @param string[] $tables the tables to read (with every other cjwnl_ table the database has)
     * @return array
     */
    public static function live( $db, array $tables )
    {
        $engine = self::engine( $db );
        $wanted = function ( $name ) use ( $tables ) {
            return in_array( $name, $tables, true ) || strpos( strtolower( $name ), 'cjwnl_' ) === 0;
        };
        if ( $engine === 'mongodb' )
        {
            $database = $db->getClient()->selectDatabase( $db->DB );
            $out = array();
            foreach ( $database->listCollectionNames() as $name )
            {
                if ( !$wanted( $name ) )
                    continue;
                $indexes = array();
                foreach ( $database->selectCollection( $name )->listIndexes() as $index )
                {
                    if ( $index->getName() === '_id_' )
                        continue;
                    $indexes[$index->getName()] = array( 'keys' => array_map( 'intval', (array)$index->getKey() ), 'unique' => $index->isUnique() );
                }
                ksort( $indexes );
                $out[$name] = array( 'indexes' => $indexes );
            }
            ksort( $out );
            return $out;
        }
        $handler = eZDbSchema::instance( $db );
        $schema = $handler->schema( array( 'format' => 'local', 'force_autoincrement_rebuild' => true ) );
        $out = array();
        foreach ( (array)$schema as $name => $def )
        {
            if ( $name !== '_info' && $wanted( $name ) )
                $out[strtolower( $name )] = $def;
        }
        ksort( $out );
        return $out;
    }

    /**
     * A schema in the database's own format, as live() returns it.
     *
     * @param eZDBInterface $db
     * @param array $schema generic, as in share/db_schema.dba
     * @return array
     */
    public static function expected( $db, array $schema )
    {
        if ( self::engine( $db ) === 'mongodb' )
        {
            $out = array();
            foreach ( self::mongoCollections( $schema ) as $collection )
            {
                $indexes = array();
                foreach ( $collection['indexes'] as $index )
                    $indexes[$index['options']['name']] = array( 'keys' => $index['keys'], 'unique' => !empty( $index['options']['unique'] ) );
                ksort( $indexes );
                $out[$collection['name']] = array( 'indexes' => $indexes );
            }
            ksort( $out );
            return $out;
        }
        $handler = eZDbSchema::instance( $db );
        $handler->transformSchema( $schema, true );
        return $schema;
    }

    /**
     * A schema in the form two readings of the same tables compare equal in, whatever wrote them: no default and a
     * NULL default are the same; MySQL 8 reads integer types back without their display width; on PostgreSQL, SQL
     * Server and Oracle every integer type is one type (tinyint is created as smallint or int) and every text type is
     * text; on PostgreSQL an index is named without the "<table>__" prefix the handler gives it.
     *
     * @param string $engine
     * @param array $schema
     * @return array
     */
    public static function canonical( $engine, array $schema )
    {
        foreach ( $schema as $table => &$def )
        {
            if ( !is_array( $def ) || !isset( $def['fields'] ) )
                continue;
            foreach ( $def['fields'] as &$field )
            {
                if ( !array_key_exists( 'default', $field ) || $field['default'] === false )
                    $field['default'] = null;
                if ( empty( $field['not_null'] ) )
                    unset( $field['not_null'] );
                $integer = in_array( $field['type'], array( 'tinyint', 'smallint', 'int', 'integer', 'bigint' ), true );
                if ( $engine === 'mysql' && $integer )
                    unset( $field['length'] );
                if ( in_array( $engine, array( 'postgresql', 'sqlserver', 'oracle' ), true ) )
                {
                    if ( $integer )
                    {
                        $field['type'] = 'int';
                        unset( $field['length'] );
                    }
                    else if ( in_array( $field['type'], array( 'text', 'mediumtext', 'longtext' ), true ) )
                        $field['type'] = 'text';
                }
            }
            unset( $field );
            if ( $engine === 'postgresql' && isset( $def['indexes'] ) )
            {
                $indexes = array();
                foreach ( $def['indexes'] as $name => $index )
                {
                    if ( strpos( $name, $table . '__' ) === 0 )
                        $name = substr( $name, strlen( $table ) + 2 );
                    $indexes[$name] = $index;
                }
                $def['indexes'] = $indexes;
            }
        }
        unset( $def );
        return $schema;
    }

    /**
     * The differences between a database's tables and the expected ones, each array( level, text ): level
     * 'tables' (a table missing or extra), 'columns' (a column missing or extra) or 'definitions' (a column's type,
     * default or NOT NULL, or an index).
     *
     * @param eZDBInterface $db
     * @param array $actual as live() returns it
     * @param array $expected the same format
     * @param bool $canonical compare in canonical() form (a database against share/db_schema.dba); without it two
     *                        databases of the same engine are compared exactly
     * @return array
     */
    public static function compare( $db, array $actual, array $expected, $canonical = false )
    {
        $out = array();
        if ( self::engine( $db ) === 'mongodb' )
        {
            foreach ( $expected as $name => $def )
            {
                if ( !isset( $actual[$name] ) )
                {
                    $out[] = array( 'tables', "missing collection $name" );
                    continue;
                }
                foreach ( $def['indexes'] as $index => $idef )
                {
                    if ( !isset( $actual[$name]['indexes'][$index] ) )
                        $out[] = array( 'definitions', "$name: missing index $index" );
                    else if ( $actual[$name]['indexes'][$index] != $idef )
                        $out[] = array( 'definitions', "$name: index $index is " . json_encode( $actual[$name]['indexes'][$index] ) . ', expected ' . json_encode( $idef ) );
                }
                foreach ( array_diff_key( $actual[$name]['indexes'], $def['indexes'] ) as $index => $idef )
                    $out[] = array( 'definitions', "$name: extra index $index" );
            }
            foreach ( array_diff_key( $actual, $expected ) as $name => $def )
                $out[] = array( 'tables', "extra collection $name" );
            return $out;
        }
        $handler = eZDbSchema::instance( $db );
        if ( method_exists( $handler, 'normalizeForComparison' ) )
        {
            $actual = $handler->normalizeForComparison( $actual );
            $expected = $handler->normalizeForComparison( $expected );
        }
        if ( $canonical )
        {
            $engine = self::engine( $db );
            $actual = self::canonical( $engine, $actual );
            $expected = self::canonical( $engine, $expected );
        }
        $diff = eZDbSchemaChecker::diff( $actual, $expected );
        if ( !is_array( $diff ) )
            return array( array( 'tables', 'the database schema could not be read' ) );
        foreach ( isset( $diff['new_tables'] ) ? $diff['new_tables'] : array() as $name => $def )
            $out[] = array( 'tables', "missing table $name" );
        foreach ( isset( $diff['removed_tables'] ) ? $diff['removed_tables'] : array() as $name => $def )
            $out[] = array( 'tables', "extra table $name" );
        foreach ( isset( $diff['table_changes'] ) ? $diff['table_changes'] : array() as $table => $changes )
        {
            foreach ( isset( $changes['added_fields'] ) ? $changes['added_fields'] : array() as $name => $def )
                $out[] = array( 'columns', "$table: missing column $name" );
            foreach ( isset( $changes['removed_fields'] ) ? $changes['removed_fields'] : array() as $name => $def )
                $out[] = array( 'columns', "$table: extra column $name" );
            foreach ( isset( $changes['changed_fields'] ) ? $changes['changed_fields'] : array() as $name => $change )
            {
                $is = isset( $actual[$table]['fields'][$name] ) ? $actual[$table]['fields'][$name] : array();
                $out[] = array( 'definitions', "$table.$name: " . implode( ', ', $change['different-options'] ) . ' differ: is ' . json_encode( $is ) . ', expected ' . json_encode( $change['field-def'] ) );
            }
            foreach ( array( 'added_indexes' => 'missing index', 'removed_indexes' => 'extra index', 'changed_indexes' => 'different index' ) as $key => $what )
                foreach ( isset( $changes[$key] ) ? $changes[$key] : array() as $name => $def )
                    $out[] = array( 'definitions', "$table: $what $name" . ( $key === 'changed_indexes' ? ': is ' . json_encode( isset( $actual[$table]['indexes'][$name] ) ? $actual[$table]['indexes'][$name] : null ) . ', expected ' . json_encode( $def ) : '' ) );
        }
        return $out;
    }

    /**
     * Whether a difference fails a check of the given level (tables, columns or definitions).
     */
    public static function fails( array $difference, $level )
    {
        $rank = array( 'tables' => 1, 'columns' => 2, 'definitions' => 3, 'note' => 4 );
        return $rank[$difference[0]] <= ( isset( $rank[$level] ) ? $rank[$level] : 3 );
    }
}
