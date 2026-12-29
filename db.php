<?php
/**
 * db.php - Persistent PHP PDO Connector for MySQL
 *
 * Uses PDO (PHP Data Objects) with:
 * - ATTR_PERSISTENT: Reuses the MySQL connection across requests on localhost.
 * - ATTR_ERRMODE (EXCEPTION): Throws PDOException so API can return clean JSON errors.
 * - ATTR_DEFAULT_FETCH_MODE (ASSOC): Fetches rows as column-name associative arrays.
 * - ATTR_EMULATE_PREPARES (false): Uses native MySQL prepared statements.
 */

$host = '127.0.0.1';
$dbname = 'college_case_study';
$username = 'root';
$password = ''; // Default XAMPP MySQL password is blank

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_PERSISTENT => true,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    // Log detailed error server-side instead of exposing credentials/stack info to clients
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed. Please make sure MySQL is running and db.php settings are correct.',
        'data' => null,
        'meta' => [
            'action' => 'connect',
            'status' => 500,
            'sql' => null,
            'params' => [],
            'affected_rows' => 0,
            'duration_ms' => 0
        ]
    ]);
    exit;
}
