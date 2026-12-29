<?php
/**
 * api.php - Full CRUD + Session Auth API (PHP PDO Connector)
 *
 * Standardized JSON response contract (ready to mirror in Python Flask / Node.js):
 * {
 *   "success": true | false,
 *   "message": "Human-readable status message",
 *   "data": { ... } | null,
 *   "meta": {
 *     "action": "login|logout|me|list|create|update|delete",
 *     "status": 200,
 *     "sql": "Parameterized SQL query executed",
 *     "params": ["masked", "parameters"],
 *     "affected_rows": 1,
 *     "duration_ms": 1.24
 *   }
 * }
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Configure secure session cookies before starting the session
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();

require_once 'db.php';

const ALLOWED_DEPARTMENTS = [
    'Computer Science',
    'Information Technology',
    'Electronics'
];

/**
 * Send a consistent JSON response and stop execution.
 */
function send_json(int $status, bool $success, string $message, $data = null, array $meta = []): void
{
    http_response_code($status);
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data,
        'meta' => array_merge([
            'action' => $_POST['action'] ?? '',
            'status' => $status,
            'sql' => null,
            'params' => [],
            'affected_rows' => 0,
            'duration_ms' => 0
        ], $meta)
    ]);
    exit;
}

/**
 * Measure elapsed milliseconds since a microtime(true) timestamp.
 */
function elapsed_ms(float $start): float
{
    return round((microtime(true) - $start) * 1000, 2);
}

/**
 * Require an active logged-in session for protected CRUD endpoints.
 */
function require_auth(): int
{
    if (empty($_SESSION['user_id'])) {
        send_json(401, false, 'Authentication required. Please log in first.');
    }
    return (int) $_SESSION['user_id'];
}

/**
 * Validate string length using multibyte support when available.
 */
function text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

/**
 * Fetch summary counts using SQL aggregates (COUNT + GROUP BY).
 */
function fetch_stats(PDO $pdo): array
{
    $total = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $rows = $pdo->query('SELECT department, COUNT(*) AS total FROM users GROUP BY department')->fetchAll();

    $byDepartment = [];
    foreach (ALLOWED_DEPARTMENTS as $dept) {
        $byDepartment[$dept] = 0;
    }
    foreach ($rows as $row) {
        $byDepartment[$row['department']] = (int) $row['total'];
    }

    return [
        'total' => $total,
        'by_department' => $byDepartment
    ];
}

/**
 * Clear the current PHP session and cookie safely.
 */
function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

// Accept only POST requests so state-changing actions stay consistent
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    send_json(405, false, 'Method not allowed. Send a POST request with an action parameter.');
}

$action = trim($_POST['action'] ?? '');

// 1. CHECK CURRENT SESSION (me)
if ($action === 'me') {
    if (empty($_SESSION['user_id'])) {
        send_json(200, true, 'No active session.', ['user' => null], [
            'sql' => '-- No active session cookie (no SQL query needed)',
            'params' => [],
            'affected_rows' => 0
        ]);
    }

    $userId = (int) $_SESSION['user_id'];
    $sql = 'SELECT id, full_name, email, department FROM users WHERE id = ?';
    $start = microtime(true);
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    $duration = elapsed_ms($start);

    if (!$user) {
        destroy_session();
        send_json(200, true, 'Session expired (user no longer exists).', ['user' => null], [
            'sql' => $sql,
            'params' => [$userId],
            'affected_rows' => 0,
            'duration_ms' => $duration
        ]);
    }

    send_json(200, true, 'Active session restored.', ['user' => $user], [
        'sql' => $sql,
        'params' => [$userId],
        'affected_rows' => 1,
        'duration_ms' => $duration
    ]);
}

// 2. LOGIN (SELECT by email + password_verify)
if ($action === 'login') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        send_json(400, false, 'Email and password are required.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        send_json(400, false, 'Please enter a valid email address.');
    }

    $sql = 'SELECT id, full_name, email, password, department FROM users WHERE email = ?';
    $start = microtime(true);
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$email]);
    $userRow = $stmt->fetch();
    $duration = elapsed_ms($start);

    // password_verify() safely compares the plain input against the stored bcrypt hash
    if (!$userRow || !password_verify($password, $userRow['password'])) {
        send_json(401, false, 'Validation failed: Invalid email or password.', null, [
            'sql' => $sql,
            'params' => [$email],
            'affected_rows' => $userRow ? 1 : 0,
            'duration_ms' => $duration
        ]);
    }

    // Regenerate session ID on login to prevent session fixation attacks
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $userRow['id'];

    // Never return the password hash to the frontend
    $safeUser = [
        'id' => (int) $userRow['id'],
        'full_name' => $userRow['full_name'],
        'email' => $userRow['email'],
        'department' => $userRow['department']
    ];

    send_json(200, true, 'Login verified with password_verify() against MySQL!', ['user' => $safeUser], [
        'sql' => $sql . ' -- then password_verify(input, hash)',
        'params' => [$email],
        'affected_rows' => 1,
        'duration_ms' => $duration
    ]);
}

// 3. LOGOUT (destroy PHP session)
if ($action === 'logout') {
    destroy_session();
    send_json(200, true, 'Logged out successfully.', null, [
        'sql' => '-- Server session cleared (no SQL query needed)',
        'params' => [],
        'affected_rows' => 0
    ]);
}

// All actions below require an authenticated session
$currentUserId = require_auth();

// 4. LIST / SEARCH / FILTER STUDENTS (SELECT + COUNT / GROUP BY)
if ($action === 'list') {
    $search = trim($_POST['search'] ?? '');
    $department = trim($_POST['department'] ?? '');

    $conditions = [];
    $params = [];

    if ($search !== '') {
        // Escape SQL LIKE wildcards so searches match literal characters
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $like = '%' . $escapedSearch . '%';
        $conditions[] = "(full_name LIKE ? ESCAPE '\\\\' OR email LIKE ? ESCAPE '\\\\')";
        $params[] = $like;
        $params[] = $like;
    }

    if ($department !== '' && in_array($department, ALLOWED_DEPARTMENTS, true)) {
        $conditions[] = 'department = ?';
        $params[] = $department;
    }

    $sql = 'SELECT id, full_name, email, department FROM users';
    if ($conditions) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY id DESC';

    $start = microtime(true);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();
    $stats = fetch_stats($pdo);
    $duration = elapsed_ms($start);

    send_json(200, true, 'Students loaded from MySQL.', [
        'students' => $students,
        'stats' => $stats
    ], [
        'sql' => $sql,
        'params' => $params,
        'affected_rows' => count($students),
        'duration_ms' => $duration
    ]);
}

// 5. CREATE STUDENT (INSERT with password_hash)
if ($action === 'create') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $department = trim($_POST['department'] ?? '');

    if ($fullName === '' || $email === '' || $password === '' || $department === '') {
        send_json(400, false, 'All fields are required.');
    }
    if (text_length($fullName) < 2) {
        send_json(400, false, 'Full name must be at least 2 characters.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        send_json(400, false, 'Please enter a valid email address.');
    }
    if (strlen($password) < 4) {
        send_json(400, false, 'Password must be at least 4 characters.');
    }
    if (!in_array($department, ALLOWED_DEPARTMENTS, true)) {
        send_json(400, false, 'Please select a valid department.');
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $sql = 'INSERT INTO users (full_name, email, password, department) VALUES (?, ?, ?, ?)';
    $start = microtime(true);

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$fullName, $email, $passwordHash, $department]);
        $newId = (int) $pdo->lastInsertId();
        $affected = $stmt->rowCount();
        $duration = elapsed_ms($start);

        send_json(201, true, 'Student stored in MySQL successfully (password hashed with bcrypt)!', [
            'id' => $newId,
            'full_name' => $fullName,
            'email' => $email,
            'department' => $department
        ], [
            'sql' => $sql,
            'params' => [$fullName, $email, '[bcrypt hash]', $department],
            'affected_rows' => $affected,
            'duration_ms' => $duration
        ]);
    } catch (PDOException $e) {
        $duration = elapsed_ms($start);
        if ((string) $e->getCode() === '23000') {
            send_json(409, false, 'Email already exists in database (SQLSTATE 23000).', null, [
                'sql' => $sql,
                'params' => [$fullName, $email, '[bcrypt hash]', $department],
                'affected_rows' => 0,
                'duration_ms' => $duration
            ]);
        }
        error_log('Create student failed: ' . $e->getMessage());
        send_json(500, false, 'Failed to store student record.');
    }
}

// 6. UPDATE STUDENT (UPDATE with optional password change)
if ($action === 'update') {
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $department = trim($_POST['department'] ?? '');

    if (!$id || $id <= 0) {
        send_json(400, false, 'Invalid student ID.');
    }
    if ($fullName === '' || $email === '' || $department === '') {
        send_json(400, false, 'Full name, email, and department are required.');
    }
    if (text_length($fullName) < 2) {
        send_json(400, false, 'Full name must be at least 2 characters.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        send_json(400, false, 'Please enter a valid email address.');
    }
    if ($password !== '' && strlen($password) < 4) {
        send_json(400, false, 'New password must be at least 4 characters.');
    }
    if (!in_array($department, ALLOWED_DEPARTMENTS, true)) {
        send_json(400, false, 'Please select a valid department.');
    }

    // Confirm the record exists before updating so we can return a clear 404
    $checkStmt = $pdo->prepare('SELECT id FROM users WHERE id = ?');
    $checkStmt->execute([$id]);
    if (!$checkStmt->fetch()) {
        send_json(404, false, 'Student record not found.', null, [
            'sql' => 'SELECT id FROM users WHERE id = ?',
            'params' => [$id],
            'affected_rows' => 0
        ]);
    }

    if ($password !== '') {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $sql = 'UPDATE users SET full_name = ?, email = ?, password = ?, department = ? WHERE id = ?';
        $execParams = [$fullName, $email, $passwordHash, $department, $id];
        $displayParams = [$fullName, $email, '[bcrypt hash]', $department, $id];
    } else {
        $sql = 'UPDATE users SET full_name = ?, email = ?, department = ? WHERE id = ?';
        $execParams = [$fullName, $email, $department, $id];
        $displayParams = [$fullName, $email, $department, $id];
    }

    $start = microtime(true);
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($execParams);
        $affected = $stmt->rowCount();
        $duration = elapsed_ms($start);

        $updatedUser = [
            'id' => $id,
            'full_name' => $fullName,
            'email' => $email,
            'department' => $department
        ];

        $message = ($affected === 0 && $password === '')
            ? 'No changes detected (record values are identical).'
            : 'Student record updated in MySQL!';

        send_json(200, true, $message, [
            'student' => $updatedUser,
            'is_current_user' => ($id === $currentUserId)
        ], [
            'sql' => $sql,
            'params' => $displayParams,
            'affected_rows' => $affected,
            'duration_ms' => $duration
        ]);
    } catch (PDOException $e) {
        $duration = elapsed_ms($start);
        if ((string) $e->getCode() === '23000') {
            send_json(409, false, 'Email already belongs to another student (SQLSTATE 23000).', null, [
                'sql' => $sql,
                'params' => $displayParams,
                'affected_rows' => 0,
                'duration_ms' => $duration
            ]);
        }
        error_log('Update student failed: ' . $e->getMessage());
        send_json(500, false, 'Failed to update student record.');
    }
}

// 7. DELETE STUDENT (DELETE by id, prevents self-deletion)
if ($action === 'delete') {
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

    if (!$id || $id <= 0) {
        send_json(400, false, 'Invalid student ID.');
    }
    if ($id === $currentUserId) {
        send_json(400, false, 'You cannot delete your own currently logged-in account.');
    }

    $sql = 'DELETE FROM users WHERE id = ?';
    $start = microtime(true);
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $affected = $stmt->rowCount();
    $duration = elapsed_ms($start);

    if ($affected === 0) {
        send_json(404, false, 'Student record not found.', null, [
            'sql' => $sql,
            'params' => [$id],
            'affected_rows' => 0,
            'duration_ms' => $duration
        ]);
    }

    send_json(200, true, 'Student record deleted from MySQL.', ['deleted_id' => $id], [
        'sql' => $sql,
        'params' => [$id],
        'affected_rows' => $affected,
        'duration_ms' => $duration
    ]);
}

send_json(400, false, 'Invalid request action.');
