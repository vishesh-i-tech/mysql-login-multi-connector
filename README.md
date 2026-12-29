# mysql-login-multi-connector

A beginner-friendly learning repository and interactive case study showing how to connect an HTML web app to a MySQL database using different backend connectors.

Currently implemented: **PHP (PDO)** — upgraded into a **single-page Login & Full CRUD Learning Lab** with persistent DB connections, `password_hash()` / `password_verify()`, PHP `$_SESSION` auth, search & department filtering, summary stats (`COUNT` / `GROUP BY`), and a **Live SQL Query Inspector**.

> **Roadmap:** Additional connectors (Python Flask, Node.js) will implement the same JSON API contract so the same HTML frontend can plug into any backend stack.

---

## Table of Contents
- [Features & Case Study Objectives](#features--case-study-objectives)
- [Connectors Status](#connectors-status)
- [Project Structure](#project-structure)
- [How Everything Works (PHP PDO + CRUD + Auth)](#how-everything-works-php-pdo--crud--auth)
- [Standardized API Contract (Multi-Connector Ready)](#standardized-api-contract-multi-connector-ready)
- [Complete Setup & Run Steps (PHP + XAMPP)](#complete-setup--run-steps-php--xampp)
- [Using MySQL Workbench Instead of phpMyAdmin](#using-mysql-workbench-instead-of-phpmyadmin)
- [Upgrading an Existing Plain-Text Database](#upgrading-an-existing-plain-text-database)
- [Testing the Application](#testing-the-application)
- [Security Highlights](#security-highlights)
- [Troubleshooting](#troubleshooting)

---

## Features & Case Study Objectives
- **Authentication (`$_SESSION` + bcrypt):** Login verifies credentials using `password_verify()`, regenerates the session ID on login, restores active sessions on refresh (`action=me`), and blocks all CRUD actions when logged out (`HTTP 401`).
- **Full CRUD Operations:**
  - **Create (`INSERT`):** Add new student modal with bcrypt password hashing (`password_hash()`).
  - **Read (`SELECT`):** Single-page Students Directory table with live **search** (`LIKE`) and **department filter**.
  - **Update (`UPDATE`):** Edit modal for Name, Email, Department, and optional password reset (leaves existing hash untouched if blank).
  - **Delete (`DELETE`):** Confirmation modal showing the exact `DELETE` SQL preview; blocks deleting your own active account.
- **Summary Stats Cards:** Real-time counts from SQL aggregates (`COUNT(*)` and `GROUP BY department`).
- **Live SQL Query Inspector:** Collapsible bottom panel displaying the parameterized SQL template, masked parameters, HTTP status code, affected rows, and execution time (`ms`).
- **Persistent Connection:** Uses `PDO::ATTR_PERSISTENT => true` so PHP reuses the MySQL connection across requests on `localhost` (as long as the MySQL service is running in the background).
- **Beginner-Friendly Safeguards:** Automatic `file://` warning banner, `try/catch` fetch error handling, toast alerts, and XSS-safe DOM rendering (`textContent`).

---

## Connectors Status

| Connector | Status | Files |
|---|---|---|
| PHP (PDO) | Implemented (Full CRUD + Sessions + bcrypt) | `index.html`, `api.php`, `db.php`, `database.sql` |
| Python (Flask + MySQL Connector) | Planned | — |
| Node.js (Express + mysql2) | Planned | — |

---

## Project Structure

```text
mysql-login-multi-connector/
├── assets/
│   └── php-pdo-architecture.png   # PHP PDO connector architecture diagram
├── index.html                     # Single-page Login + CRUD Dashboard + Live SQL Inspector
├── api.php                        # POST API endpoint (sessions, CRUD, validation, SQL meta)
├── db.php                         # Persistent PHP PDO connector for MySQL
├── database.sql                   # SQL schema & bcrypt-hashed demo student records
└── README.md                      # Documentation & setup guide
```

---

## How Everything Works (PHP PDO + CRUD + Auth)

Because browsers **cannot** connect directly to MySQL securely, **PHP** acts as the middle layer (connector) between the HTML page and the MySQL database.

![How the PHP PDO Connector Works](assets/php-pdo-architecture.png)

### 1. Database Connection (`db.php`)
- Uses **PDO (PHP Data Objects)** with four key options:
  - `PDO::ATTR_PERSISTENT => true`: Reuses an existing DB connection across requests instead of reconnecting from scratch every time. *(The MySQL server service still must be running in the background.)*
  - `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`: Throws exceptions on DB errors so the API can handle them cleanly.
  - `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`: Returns rows as clean key-value arrays.
  - `PDO::ATTR_EMULATE_PREPARES => false`: Enables native MySQL prepared statements.
- Connection failures are logged server-side (`error_log()`) and return a clean HTTP `500` JSON error without leaking raw database internals.

### 2. Why `password_hash()` and `password_verify()`?
Instead of storing plain-text passwords like `pass1234` directly in MySQL:
- On **Create / Update** (when a new password is entered):
  ```php
  $passwordHash = password_hash($password, PASSWORD_DEFAULT); // 60-char bcrypt hash
  ```
  Each call generates a unique random salt automatically, so even two users with the same password get **different** hashes in MySQL.
- On **Login**:
  ```php
  $stmt = $pdo->prepare('SELECT id, full_name, email, password, department FROM users WHERE email = ?');
  $stmt->execute([$email]);
  $userRow = $stmt->fetch();

  if (!$userRow || !password_verify($password, $userRow['password'])) {
      // Return HTTP 401
  }
  ```
  Notice the SQL query looks up the user by **email only**, then PHP verifies the entered password against the stored bcrypt hash using `password_verify()`. Passwords and hashes are **never** sent back to the frontend or printed in the SQL Inspector.

### 3. Sessions (`$_SESSION`) & Protected Endpoints
- On valid login, PHP calls `session_regenerate_id(true)` and stores `$_SESSION['user_id']` in an `HttpOnly`, `SameSite=Lax` session cookie.
- When `index.html` loads or refreshes, it calls `action=me` to restore the logged-in user seamlessly.
- `list`, `create`, `update`, and `delete` all call `require_auth()` — unauthenticated requests receive HTTP `401`.
- Clicking **Logout** destroys the server session and clears the cookie.

### 4. Full CRUD & Live SQL Inspector (`api.php` + `index.html`)
- Every user action sends a `POST` request with `FormData` to `api.php` via `fetch()`.
- `api.php` validates inputs, runs native **prepared statements** (`?` placeholders), measures query duration in `ms`, and returns both the data and a `meta` object (`action`, `status`, `sql`, masked `params`, `affected_rows`, `duration_ms`).
- `index.html` updates the table and summary stats safely using `document.createElement` + `textContent` (no `innerHTML` with database content) and appends the query to the collapsible **Live SQL Query Inspector**.

---

## Standardized API Contract (Multi-Connector Ready)

Every `POST` request to `api.php` accepts `action` and returns the same JSON envelope (ready to reuse in Flask and Node.js):

```json
{
  "success": true,
  "message": "Students loaded from MySQL.",
  "data": { "students": [], "stats": { "total": 3, "by_department": {} } },
  "meta": {
    "action": "list",
    "status": 200,
    "sql": "SELECT id, full_name, email, department FROM users ORDER BY id DESC",
    "params": [],
    "affected_rows": 3,
    "duration_ms": 1.15
  }
}
```

| Action | Auth Required | SQL Operation | Success Status |
|---|---|---|---|
| `me` | No | `SELECT ... WHERE id = ?` (if session exists) | `200` |
| `login` | No | `SELECT ... WHERE email = ?` + `password_verify()` | `200` (or `401`) |
| `logout` | No | Destroys PHP session | `200` |
| `list` | Yes | `SELECT ... LIKE ? / department = ?` + `COUNT` / `GROUP BY` | `200` |
| `create` | Yes | `INSERT INTO users ...` (`password_hash`) | `201` (or `409` duplicate) |
| `update` | Yes | `UPDATE users SET ... WHERE id = ?` (optional password) | `200` (or `404` / `409`) |
| `delete` | Yes | `DELETE FROM users WHERE id = ?` (blocks self-delete) | `200` (or `400` / `404`) |

---

## Complete Setup & Run Steps (PHP + XAMPP)

### Step 1: Clone or Copy into XAMPP's `htdocs` Folder
```bash
git clone https://github.com/vishesh-i-tech/mysql-login-multi-connector.git
```
Place the project inside:
- **Windows:** `C:\xampp\htdocs\mysql-login-multi-connector\` (or `C:\xampp\htdocs\mysql-case-study\`)
- **macOS:** `/Applications/XAMPP/xamppfiles/htdocs/mysql-login-multi-connector/`
- **Linux:** `/opt/lampp/htdocs/mysql-login-multi-connector/`

### Step 2: Start Apache and MySQL
1. Open the **XAMPP Control Panel** and start **Apache** and **MySQL** (or install/enable both as automatic Windows Services so you don't have to start them manually).

### Step 3: Import `database.sql`
1. Open `http://localhost/phpmyadmin`.
2. Go to **Import** and select [`database.sql`](database.sql) (or paste its contents into the **SQL** tab).
3. This creates `college_case_study.users` and inserts 3 bcrypt-hashed demo accounts (all using password `pass1234`):
   - `aarav@example.com` (`Computer Science`)
   - `priya@example.com` (`Information Technology`)
   - `rohan@example.com` (`Electronics`)

### Step 4: Verify Credentials in `db.php`
Default XAMPP settings already match:
```php
$host = '127.0.0.1';
$dbname = 'college_case_study';
$username = 'root';
$password = ''; // Default XAMPP MySQL password is blank
```

### Step 5: Open on `localhost`
Visit:
```text
http://localhost/mysql-login-multi-connector/
```
*(Use your actual folder name inside `htdocs` if different.)*

> **Important:** Do **not** double-click `index.html` (`file://`). PHP only runs via `http://localhost/...`. The page now displays a warning banner automatically if opened via `file://`.

---

## Using MySQL Workbench Instead of phpMyAdmin
1. Avoid port `3306` conflicts: either stop MySQL in XAMPP while running standalone MySQL Server (keep **Apache** running in XAMPP and update `$username`/`$password` in `db.php`), or point Workbench directly to XAMPP's running MySQL (`127.0.0.1:3306`, user `root`, blank password).
2. Open [`database.sql`](database.sql) in Workbench, execute it, and refresh **Schemas** to verify `college_case_study.users`.

---

## Upgrading an Existing Plain-Text Database
If you already had rows with plain-text passwords from the earlier version of this project, save and run this one-time script (or pipe it into `C:\xampp\php\php.exe`) from the project folder:

```php
<?php
require 'db.php';
$update = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
foreach ($pdo->query('SELECT id, password FROM users') as $row) {
    if (!password_get_info($row['password'])['algo']) {
        $update->execute([password_hash($row['password'], PASSWORD_DEFAULT), $row['id']]);
    }
}
echo "Migration complete.\n";
```

Or simply drop/re-import [`database.sql`](database.sql) for a fresh demo table.

---

## Testing the Application

| Test Case | Input / Action | Expected Result |
|---|---|---|
| **Valid Login** | `aarav@example.com` / `pass1234` | Opens dashboard, sets session cookie, SQL log shows `HTTP 200` |
| **Wrong Password** | `aarav@example.com` / `wrongpass` | Error message, SQL log shows `HTTP 401` (password never leaked) |
| **Page Refresh** | Press `F5` after logging in | Stays logged in via `action=me` session restore |
| **Search & Filter** | Type `aarav` or select `Electronics` | Table filters live via `LIKE` / `department = ?` |
| **Create Student** | Click `+ Add Student` and submit | `HTTP 201`, password stored as bcrypt hash (`[bcrypt hash]` in log) |
| **Duplicate Email** | Add a student using `aarav@example.com` | `HTTP 409` (`SQLSTATE 23000`) shown inside the modal |
| **Update Student** | Click `Edit`, change dept, leave password blank | `HTTP 200`, existing bcrypt hash preserved untouched |
| **Delete Self** | Look at your own `"You"` row | Delete button disabled (backend also blocks with `HTTP 400`) |
| **Delete Other Student** | Click `Delete` on another row → confirm | `HTTP 200`, row removed, summary stats update immediately |
| **Unauth API Call** | `GET http://localhost/.../api.php` | `HTTP 405 Method Not Allowed` |

---

## Security Highlights
- **Prepared statements** (`ATTR_EMULATE_PREPARES => false`) with `?` placeholders prevent SQL injection.
- **bcrypt password hashing** via `password_hash()` / `password_verify()`.
- **Session hardening** via `HttpOnly`, `SameSite=Lax`, and `session_regenerate_id(true)`.
- **No XSS** — all DB-sourced values are inserted via `textContent`, never `innerHTML`.
- **No secret leakage** — passwords/hashes are never returned in API responses or SQL Inspector params; raw PDO connection errors are logged server-side only.
- **Note for production:** Add HTTPS (`secure => true` cookies) and CSRF tokens before deploying publicly.

---

## Troubleshooting
- **Opened via `file://` warning banner:** Use `http://localhost/mysql-login-multi-connector/` with Apache running.
- **`Database connection failed` (`HTTP 500`):** Start MySQL in XAMPP or Windows Services (`services.msc`) and verify `$username`/`$password` in `db.php`.
- **Invalid password even for `aarav@example.com` / `pass1234`:** Your existing DB may still contain plain-text passwords — see [Upgrading an Existing Plain-Text Database](#upgrading-an-existing-plain-text-database).
- **`Unknown database 'college_case_study'`:** Import [`database.sql`](database.sql) first.
- **`could not find driver`:** Enable `extension=pdo_mysql` in `C:\xampp\php\php.ini` and restart Apache.
- **Port `3306` conflict:** Only one MySQL server can listen on port `3306` at a time.
