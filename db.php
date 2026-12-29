<?php
// db.php - Persistent PHP PDO Connector for XAMPP MySQL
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
            PDO::ATTR_PERSISTENT => true, // Reuses existing DB connection across requests
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()]);
    exit;
}
?>