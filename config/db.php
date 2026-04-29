<?php
// ============================================================
//  AAMS — Database Configuration
//  File: config/db.php
//
//  ⚙  Edit only if your XAMPP MySQL has a password set.
//     Default XAMPP install: user=root, password=empty
// ============================================================

define('DB_HOST',    'localhost');
define('DB_NAME',    'aams_db');
define('DB_USER',    'root');
define('DB_PASS',    '');          // leave empty for default XAMPP
define('DB_CHARSET', 'utf8mb4');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: application/json');
        die(json_encode([
            'success' => false,
            'message' => 'Database connection failed. Check XAMPP MySQL is running.'
        ]));
    }
    return $pdo;
}
