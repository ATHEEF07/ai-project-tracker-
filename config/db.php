<?php
/**
 * Database Configuration — Microsoft SQL Server via PDO ODBC
 *
 * Uses the built-in PHP pdo_odbc extension with ODBC Driver 17 for SQL Server
 * and Windows Authentication (Trusted_Connection=yes).
 */

define('DB_SERVER', 'localhost');
define('DB_NAME', 'AIProjectTrackerDB');
define('DB_DRIVER', 'ODBC Driver 17 for SQL Server');

function getDbConnection(): PDO
{
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    if (!extension_loaded('pdo_odbc')) {
        http_response_code(500);
        die(
            '<div style="font-family:sans-serif;max-width:720px;margin:40px auto;padding:20px;border:1px solid #f5c2c7;background:#f8d7da;color:#842029;border-radius:8px;">'
            . '<h3>PHP PDO ODBC Extension Not Enabled</h3>'
            . '<p>Please enable <code>extension=pdo_odbc</code> in <code>C:\\xampp\\php\\php.ini</code> and restart Apache in XAMPP, '
            . 'or launch PHP with: <code>C:\\xampp\\php\\php.exe -d extension=pdo_odbc -S localhost:8000</code></p>'
            . '</div>'
        );
    }

    $dsn = sprintf(
        'odbc:Driver={%s};Server=%s;Database=%s;Trusted_Connection=yes;MARS_Connection=yes;',
        DB_DRIVER,
        DB_SERVER,
        DB_NAME
    );

    try {
        $pdo = new PDO($dsn, '', '', [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        die(
            '<div style="font-family:sans-serif;max-width:720px;margin:40px auto;padding:20px;border:1px solid #f5c2c7;background:#f8d7da;color:#842029;border-radius:8px;">'
            . '<h3>SQL Server Connection Failed</h3>'
            . '<p>Could not connect to database <strong>' . htmlspecialchars(DB_NAME) . '</strong> on <strong>' . htmlspecialchars(DB_SERVER) . '</strong>.</p>'
            . '<p>Make sure you ran <code>database/schema_milestone1.sql</code> in SSMS 22 and SQL Server is running.</p>'
            . '<pre style="white-space:pre-wrap;background:#fff;padding:10px;border-radius:4px;">' . htmlspecialchars($e->getMessage()) . '</pre>'
            . '</div>'
        );
    }
}
