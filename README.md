# mysql-login-multi-connector

A beginner-friendly learning repository and case study showing how to connect an HTML form to a MySQL database using different backend connectors.

Currently implemented: **PHP (PDO)** with persistent database connections, client- & server-side validation, login verification against MySQL, error feedback for invalid inputs, and record insertion.

> **Roadmap:** Additional connectors (Python Flask, Node.js) will be added to compare the same workflow across stacks.

---

## Table of Contents
- [Case Study Objectives](#case-study-objectives)
- [Connectors Status](#connectors-status)
- [Project Structure](#project-structure)
- [How the PHP PDO Connector Works](#how-the-php-pdo-connector-works)
- [Prerequisites](#prerequisites)
- [Complete Setup & Run Steps (PHP + XAMPP)](#complete-setup--run-steps-php--xampp)
- [Using MySQL Workbench Instead of phpMyAdmin](#using-mysql-workbench-instead-of-phpmyadmin)
- [Testing the Application](#testing-the-application)
- [Validation & Error Handling](#validation--error-handling)
- [Troubleshooting](#troubleshooting)
- [Security Note (Learning Only)](#security-note-learning-only)

---

## Case Study Objectives
- Connect an HTML frontend to a MySQL database via a backend connector (PHP PDO).
- Fetch and verify only records that actually exist in the database.
- Display a clear error message when invalid credentials or incomplete inputs are submitted.
- Apply both client-side and server-side validation.
- Reuse the database connection automatically via persistent connections so the app connects to MySQL seamlessly on every `localhost` request (as long as the MySQL service is running in the background).

---

## Connectors Status

| Connector | Status | Folder / Files |
|---|---|---|
| PHP (PDO) | Implemented | `index.html`, `api.php`, `db.php` |
| Python (Flask + MySQL Connector) | Planned | — |
| Node.js (Express + mysql2) | Planned | — |

---

## Project Structure

```text
mysql-login-multi-connector/
├── assets/
│   └── php-pdo-architecture.png   # PHP PDO connector architecture diagram
├── index.html                     # Frontend UI (Login + Add Record forms) & Fetch API calls
├── api.php                        # Backend POST endpoint (login & register actions)
├── db.php                         # Persistent PHP PDO connector for MySQL
├── database.sql                   # SQL schema & sample student seed record
└── README.md                      # Documentation & setup guide
```

---

## How the PHP PDO Connector Works

Because browsers **cannot** talk directly to MySQL securely, **PHP** acts as the middle layer (connector) between the HTML page and the MySQL database.

![How the PHP PDO Connector Works](assets/php-pdo-architecture.png)

### Step-by-Step Flow

1. **Database Connection (`db.php`)**
   - Uses **PDO (PHP Data Objects)** — PHP's built-in database abstraction layer — to connect to MySQL:
     ```php
     $pdo = new PDO(
         "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
         $username,
         $password,
         [
             PDO::ATTR_PERSISTENT => true,
             PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
         ]
     );
     ```
   - `PDO::ATTR_PERSISTENT => true`: Tells PHP to **reuse an existing database connection** across requests instead of opening a brand-new connection every time. *(Note: The MySQL server itself still needs to be running in the background.)*
   - `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`: Throws exceptions on DB errors so they can be caught cleanly and returned as JSON.
   - `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`: Returns rows as clean key-value arrays (e.g., `$user['full_name']`).
   - If the connection fails, `db.php` responds with HTTP `500` and a JSON error message.

2. **Frontend Form Submission (`index.html`)**
   - Intercepts form submit with `e.preventDefault()` so the page does not reload.
   - Wraps inputs in `FormData`, appends `action=login` (or `action=register`), and sends a `POST` request via `fetch('api.php', ...)`.

3. **Request Handling & Prepared Statements (`api.php`)**
   - Loads the connection using `require_once 'db.php';`.
   - Checks `$_POST['action']`:
     - **`login`**: Checks for empty fields, then runs a prepared `SELECT` query with `?` placeholders:
       ```php
       $stmt = $pdo->prepare(
           'SELECT id, full_name, email, department FROM users WHERE email = ? AND password = ?'
       );
       $stmt->execute([$email, $password]);
       $user = $stmt->fetch();
       ```
       Using prepared statements prevents SQL injection by separating SQL logic from user input.
       - If a matching row exists → returns JSON with `success: true` and the `user` object.
       - If no row matches → returns HTTP `401` with `success: false` and an error message.
     - **`register`**: Validates all four fields (`full_name`, `email`, `password`, `department`), then runs a prepared `INSERT` query. If the email already exists (`SQLSTATE 23000`), it returns `"Email already exists in database."`.

4. **UI Update (`index.html`)**
   - Reads the JSON response from `api.php`.
   - On login success: hides `#loginSection`, reveals `#dashboardSection`, and displays the fetched `id`, `full_name`, `email`, and `department`.
   - On failure: displays the error message in red below the form.

---

## Prerequisites
- **XAMPP** (includes Apache + PHP with `pdo_mysql` + MySQL/MariaDB) — [Download XAMPP](https://www.apachefriends.org/)
- *(Optional)* **MySQL Workbench** — if you prefer managing the database with Workbench instead of phpMyAdmin
- Any modern web browser (Chrome, Edge, Firefox)

---

## Complete Setup & Run Steps (PHP + XAMPP)

### Step 1: Clone or Copy the Project into XAMPP's `htdocs` Folder
```bash
git clone https://github.com/vishesh-i-tech/mysql-login-multi-connector.git
```
Place the folder inside XAMPP's web root directory:

- **Windows:** `C:\xampp\htdocs\mysql-login-multi-connector\`
- **macOS:** `/Applications/XAMPP/xamppfiles/htdocs/mysql-login-multi-connector/`
- **Linux:** `/opt/lampp/htdocs/mysql-login-multi-connector/`

*(Make sure `index.html`, `api.php`, and `db.php` are directly inside that folder.)*

### Step 2: Start Apache and MySQL
1. Open the **XAMPP Control Panel**.
2. Click **Start** next to **Apache**.
3. Click **Start** next to **MySQL**.
4. Wait until both show a green status background.

*(Tip: To avoid starting MySQL manually every time on Windows, you can run MySQL as a Windows Service or enable autostart modules in XAMPP Control Panel → Config.)*

### Step 3: Create the Database and Table
1. Open your browser and go to `http://localhost/phpmyadmin`.
2. Either click the **Import** tab and upload [`database.sql`](database.sql), **or** open the **SQL** tab and run:

```sql
CREATE DATABASE IF NOT EXISTS college_case_study
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE college_case_study;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  department VARCHAR(100) NOT NULL
);

INSERT INTO users (full_name, email, password, department)
VALUES ('Aarav Sharma', 'aarav@example.com', 'pass1234', 'Computer Science')
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);
```

> **Note:** The `UNIQUE` constraint on `email` is required so duplicate email registrations trigger SQLSTATE `23000`, which `api.php` catches and reports cleanly.

### Step 4: Verify Database Credentials in `db.php`
By default, XAMPP uses `root` with a blank password, which already matches `db.php`:

```php
$host = '127.0.0.1';
$dbname = 'college_case_study';
$username = 'root';
$password = ''; // Default XAMPP MySQL password is blank
```

If your MySQL setup has a password or a different port, update `db.php` accordingly (e.g., for custom port: `"mysql:host=$host;port=3307;dbname=$dbname;charset=utf8mb4"`).

### Step 5: Open the App on Localhost
Open your browser and visit:

```text
http://localhost/mysql-login-multi-connector/
```

*(If you placed the files inside a different folder name under `htdocs`, e.g. `mysql-case-study`, use that folder name in the URL.)*

> **Important:** Always open the page through `http://localhost/...`, **not** by double-clicking `index.html` (`file://...`). PHP files only execute when served by Apache.

---

## Using MySQL Workbench Instead of phpMyAdmin
You can use **MySQL Workbench** to create and view the database instead of phpMyAdmin:

1. **Avoid port `3306` conflicts:**
   - **Option A (Simplest):** Stop MySQL in XAMPP and keep only standalone MySQL Server running (on port `3306`), while **Apache stays started in XAMPP**. Set your standalone MySQL `username` and `password` inside `db.php`.
   - **Option B:** Connect MySQL Workbench directly to XAMPP's running MySQL (`127.0.0.1`, port `3306`, user `root`, blank password).
2. Open [`database.sql`](database.sql) in a Workbench SQL tab (or paste the SQL from Step 3).
3. Click **Execute** (lightning icon), then refresh the **Schemas** panel to confirm `college_case_study.users` exists.

---

## Testing the Application

| Test Case | Input | Expected Output |
|---|---|---|
| **Valid Login** | `aarav@example.com` / `pass1234` | Shows **Verified Profile** with ID, Name, Email, Department from MySQL |
| **Wrong Password** | `aarav@example.com` / `wrongpass` | `Validation failed: Invalid email or password.` (HTTP `401`) |
| **Unknown Email** | `nobody@example.com` / `pass1234` | `Validation failed: Invalid email or password.` (HTTP `401`) |
| **Short Password (< 4 chars)** | `aarav@example.com` / `12` | Blocked by browser client-side validation (`minlength="4"`) |
| **Add New Record** | Fill Name, Email, Password, Department | `Data stored in MySQL successfully!` (try logging in with the new user) |
| **Duplicate Email** | Add a record using `aarav@example.com` | `Email already exists in database.` |

---

## Validation & Error Handling

| Layer | Validation / Check | Where |
|---|---|---|
| Client-side | `required` fields, valid email (`type="email"`), password `minlength="4"` | `index.html` |
| Server-side | Empty field checks for both `login` and `register` | `api.php` |
| Database | `UNIQUE` constraint on `email` (catches SQLSTATE `23000`) | `users` table + `api.php` |
| Auth check | Returns HTTP `401` JSON error on invalid credentials | `api.php` |
| Connection | Returns HTTP `500` JSON error if MySQL is unreachable | `db.php` |

---

## Troubleshooting

- **`Database connection failed: SQLSTATE[HY000] [2002]`**
  - MySQL is not running. Start MySQL from XAMPP Control Panel or Windows Services (`services.msc`).
- **`SQLSTATE[HY000] [1045] Access denied for user 'root'`**
  - Your MySQL `root` account has a password set. Update `$password` in `db.php`.
- **`SQLSTATE[HY000] [1049] Unknown database 'college_case_study'`**
  - The database hasn't been created yet. Import `database.sql` or run the SQL script from Step 3.
- **Fetching `api.php` fails or downloads the PHP file instead of executing it**
  - You opened `index.html` directly via `file://`. Use `http://localhost/mysql-login-multi-connector/` with Apache running.
- **`could not find driver` error**
  - Enable `extension=pdo_mysql` in `C:\xampp\php\php.ini` (remove the leading `;`) and restart Apache.
- **XAMPP MySQL won't start (port `3306` in use)**
  - Another MySQL Server (e.g., installed with MySQL Workbench) is already using port `3306`. Either use that server directly or change one of their ports.

---

## Security Note (Learning Only)
This project is designed strictly for **local learning and college case studies**. Before using similar code in a real/production application:
- Hash passwords with `password_hash()` and verify them with `password_verify()` (do not store plain-text passwords).
- Use server-side sessions (`$_SESSION`) so the `register` endpoint cannot be called without authentication.
- Render user fields with `textContent` instead of `innerHTML` to prevent XSS.
- Log database errors server-side instead of exposing `$e->getMessage()` in API responses.
