#!/usr/bin/env php
<?php
/**
 * For the engine CI: waits for the database service of the leg and creates its three databases, the site's (nl_test)
 * and the two of the upgrade check (cjwnl_upgrade, cjwnl_fresh); on Oracle the two of the upgrade check are users.
 * Runs inside the job container against the service container, with PHP's own drivers (no client tools, no docker).
 *
 *   php extension/cjw_newsletter/tests/ci/prepare-database.php <engine> <host> <password>
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

$engine = isset( $argv[1] ) ? $argv[1] : '';
$host = isset( $argv[2] ) ? $argv[2] : 'db';
$password = isset( $argv[3] ) ? $argv[3] : '';
$databases = array( 'nl_test', 'cjwnl_upgrade', 'cjwnl_fresh' );

/** Tries $connect every 5 seconds for up to $seconds; returns what it returned. */
function waitFor( $what, $seconds, $connect )
{
    $last = '';
    for ( $waited = 0; $waited <= $seconds; $waited += 5 )
    {
        try
        {
            $result = $connect();
            if ( $result )
            {
                echo "$what answers\n";
                return $result;
            }
        }
        catch ( Throwable $e )
        {
            $last = $e->getMessage();
        }
        sleep( 5 );
    }
    fwrite( STDERR, "FAIL $what did not answer within $seconds s: $last\n" );
    exit( 1 );
}

switch ( $engine )
{
    case 'sqlite':
        echo "sqlite: no server\n";
        break;

    case 'mongodb':
        waitFor( 'mongodb', 120, function () use ( $host ) {
            $manager = new MongoDB\Driver\Manager( "mongodb://$host:27017" );
            $manager->executeCommand( 'admin', new MongoDB\Driver\Command( array( 'ping' => 1 ) ) );
            return true;
        } );
        break;

    case 'postgresql':
        $pdo = waitFor( 'postgresql', 120, function () use ( $host, $password ) {
            return new PDO( "pgsql:host=$host;port=5432;dbname=postgres", 'postgres', $password, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION ) );
        } );
        foreach ( $databases as $name )
            $pdo->exec( "CREATE DATABASE $name" );
        break;

    case 'mariadb':
    case 'mysql':
        $pdo = waitFor( $engine, 180, function () use ( $host, $password ) {
            return new PDO( "mysql:host=$host;port=3306", 'root', $password, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION ) );
        } );
        foreach ( $databases as $name )
            $pdo->exec( "CREATE DATABASE $name CHARACTER SET utf8mb4" );
        break;

    case 'sqlserver':
        $pdo = waitFor( 'sqlserver', 300, function () use ( $host, $password ) {
            return new PDO( "odbc:Driver={ODBC Driver 18 for SQL Server};Server=$host,1433;Encrypt=yes;TrustServerCertificate=yes;LoginTimeout=5",
                            'sa', $password, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION ) );
        } );
        foreach ( $databases as $name )
        {
            $pdo->exec( "CREATE DATABASE $name COLLATE Latin1_General_100_CI_AS_SC_UTF8" );
            $pdo->exec( "ALTER DATABASE $name SET READ_COMMITTED_SNAPSHOT ON" );
        }
        break;

    case 'oracle':
        $connection = waitFor( 'oracle', 600, function () use ( $host, $password ) {
            $c = @oci_connect( 'system', $password, "//$host:1521/FREEPDB1", 'AL32UTF8' );
            if ( !$c )
                throw new RuntimeException( json_encode( oci_error() ) );
            return $c;
        } );
        // the site's user is the image's APP_USER; the two of the upgrade check are made here
        foreach ( array( 'cjwnl_upgrade', 'cjwnl_fresh' ) as $user )
        {
            foreach ( array( "CREATE USER $user IDENTIFIED BY \"$password\" QUOTA UNLIMITED ON USERS",
                             "GRANT CREATE SESSION, CREATE TABLE, CREATE SEQUENCE, CREATE TRIGGER, CREATE VIEW TO $user" ) as $sql )
            {
                $statement = oci_parse( $connection, $sql );
                if ( !@oci_execute( $statement ) )
                {
                    fwrite( STDERR, "FAIL $sql: " . json_encode( oci_error( $statement ) ) . "\n" );
                    exit( 1 );
                }
            }
        }
        break;

    default:
        fwrite( STDERR, "FAIL unknown engine '$engine'\n" );
        exit( 2 );
}
echo "PASS $engine prepared\n";
