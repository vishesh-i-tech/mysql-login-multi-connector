<?php
// api.php - Handles Login Verification & Storing Data into MySQL
header('Content-Type: application/json');
require_once 'db.php';

$action = $_POST['action'] ?? '';

if ($action === 'login') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Server-side input validation
    if (empty($email) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Email and password are required.']);
        exit;
    }

    // Verify if credentials exist in MySQL
    $stmt = $pdo->prepare('SELECT id, full_name, email, department FROM users WHERE email = ? AND password = ?');
    $stmt->execute([$email, $password]);
    $user = $stmt->fetch();

    if ($user) {
        echo json_encode([
            'success' => true,
            'message' => 'Login verified against MySQL database!',
            'user' => $user
        ]);
    } else {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'Validation failed: Invalid email or password.'
        ]);
    }
    exit;
}

if ($action === 'register') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $department = trim($_POST['department'] ?? '');

    if (empty($fullName) || empty($email) || empty($password) || empty($department)) {
        echo json_encode(['success' => false, 'message' => 'All fields are required.']);
        exit;
    }

    try {
        $stmt = $pdo->prepare('INSERT INTO users (full_name, email, password, department) VALUES (?, ?, ?, ?)');
        $stmt->execute([$fullName, $email, $password, $department]);
        echo json_encode([
            'success' => true,
            'message' => 'Data stored in MySQL successfully!'
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            echo json_encode(['success' => false, 'message' => 'Email already exists in database.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to store data.']);
        }
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request action.']);
?>