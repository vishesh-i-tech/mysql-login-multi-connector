/**
 * server.js - Full CRUD + Session Auth API (Node.js + Express + mysql2 Connector)
 *
 * Mirrors api.php exactly so the SAME shared ../index.html frontend runs on both:
 *   - PHP (Apache):   http://localhost/mysql-case-study/
 *   - Node.js (Express): http://localhost:3000/
 *
 * Standardized JSON response contract:
 * {
 *   "success": true | false,
 *   "message": "Human-readable status message",
 *   "data": { ... } | null
 * }
 */

const crypto = require('crypto');
const path = require('path');
const express = require('express');
const session = require('express-session');
const multer = require('multer');
const bcrypt = require('bcryptjs');
require('dotenv').config({ path: path.join(__dirname, '.env') });

const pool = require('./db');

const app = express();
const upload = multer();

const PORT = Number(process.env.PORT || 3000);
const INDEX_FILE = path.join(__dirname, '..', 'index.html');
const SESSION_COOKIE_NAME = 'connect.sid';

const ALLOWED_DEPARTMENTS = [
    'Computer Science',
    'Information Technology',
    'Electronics'
];

// Warn if SESSION_SECRET is missing (uses an ephemeral random secret in memory instead)
const sessionSecret = process.env.SESSION_SECRET || crypto.randomBytes(32).toString('hex');
if (!process.env.SESSION_SECRET) {
    console.warn('Warning: SESSION_SECRET is not set in .env; sessions will reset when the server restarts.');
}

app.use(session({
    name: SESSION_COOKIE_NAME,
    secret: sessionSecret,
    resave: false,
    saveUninitialized: false,
    cookie: {
        httpOnly: true,
        sameSite: 'lax',
        secure: false // localhost HTTP; set true behind HTTPS in production
    }
}));

// Parse form payloads (FormData via multer, URL-encoded, and JSON)
const parseBody = [
    express.urlencoded({ extended: true }),
    express.json(),
    upload.none()
];

function sendJson(res, status, success, message, data = null) {
    return res.status(status).json({ success, message, data });
}

function isValidEmail(email) {
    return email.length <= 150 && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
}

function parsePositiveInt(value) {
    const str = String(value ?? '').trim();
    if (!/^\d+$/.test(str)) return null;
    const num = Number(str);
    return Number.isSafeInteger(num) && num > 0 ? num : null;
}

/**
 * Compare plain password against stored bcrypt hash.
 * Normalizes PHP's "$2y$" prefix to "$2a$" for full cross-stack interoperability.
 */
async function verifyPassword(plainPassword, storedHash) {
    if (typeof storedHash !== 'string' || !storedHash) return false;
    const normalizedHash = storedHash.startsWith('$2y$')
        ? `$2a$${storedHash.slice(4)}`
        : storedHash;
    return bcrypt.compare(plainPassword, normalizedHash);
}

function regenerateSession(req) {
    return new Promise((resolve, reject) => {
        req.session.regenerate((err) => (err ? reject(err) : resolve()));
    });
}

function destroySession(req, res) {
    return new Promise((resolve) => {
        req.session.destroy(() => {
            res.clearCookie(SESSION_COOKIE_NAME, {
                path: '/',
                httpOnly: true,
                sameSite: 'lax'
            });
            resolve();
        });
    });
}

async function fetchStats() {
    const [[totalRow]] = await pool.query('SELECT COUNT(*) AS total FROM users');
    const [deptRows] = await pool.query(
        'SELECT department, COUNT(*) AS total FROM users GROUP BY department'
    );

    const byDepartment = {};
    for (const dept of ALLOWED_DEPARTMENTS) {
        byDepartment[dept] = 0;
    }
    for (const row of deptRows) {
        byDepartment[row.department] = Number(row.total);
    }

    return {
        total: Number(totalRow.total),
        by_department: byDepartment
    };
}

// Serve ONLY the shared index.html (never expose db.php, api.php, database.sql, or .env!)
app.get(['/', '/index.html'], (req, res) => {
    res.sendFile(INDEX_FILE);
});

// Reject non-POST calls on /api.php consistently with api.php
app.all('/api.php', (req, res, next) => {
    res.set('Cache-Control', 'no-store');
    if (req.method !== 'POST') {
        return sendJson(res, 405, false, 'Method not allowed. Send a POST request with an action parameter.');
    }
    return next();
});

app.post('/api.php', parseBody, async (req, res) => {
    const body = req.body || {};
    const action = String(body.action ?? '').trim();

    try {
        // 1. CHECK CURRENT SESSION (me)
        if (action === 'me') {
            if (!req.session.userId) {
                return sendJson(res, 200, true, 'No active session.', { user: null });
            }

            const userId = Number(req.session.userId);
            const [rows] = await pool.execute(
                'SELECT id, full_name, email, department FROM users WHERE id = ?',
                [userId]
            );
            const user = rows[0] || null;

            if (!user) {
                await destroySession(req, res);
                return sendJson(res, 200, true, 'Session expired (user no longer exists).', { user: null });
            }

            return sendJson(res, 200, true, 'Active session restored.', { user });
        }

        // 2. LOGIN (SELECT by email + bcrypt verify)
        if (action === 'login') {
            const email = String(body.email ?? '').trim();
            const password = String(body.password ?? '');

            if (!email || !password) {
                return sendJson(res, 400, false, 'Email and password are required.');
            }
            if (!isValidEmail(email)) {
                return sendJson(res, 400, false, 'Please enter a valid email address.');
            }

            const [rows] = await pool.execute(
                'SELECT id, full_name, email, password, department FROM users WHERE email = ?',
                [email]
            );
            const userRow = rows[0] || null;

            if (!userRow || !(await verifyPassword(password, userRow.password))) {
                return sendJson(res, 401, false, 'Validation failed: Invalid email or password.');
            }

            await regenerateSession(req);
            req.session.userId = Number(userRow.id);

            const safeUser = {
                id: Number(userRow.id),
                full_name: userRow.full_name,
                email: userRow.email,
                department: userRow.department
            };

            return sendJson(res, 200, true, 'Login verified against MySQL database!', { user: safeUser });
        }

        // 3. LOGOUT (destroy session)
        if (action === 'logout') {
            await destroySession(req, res);
            return sendJson(res, 200, true, 'Logged out successfully.');
        }

        // All actions below require an authenticated session
        if (!req.session.userId) {
            return sendJson(res, 401, false, 'Authentication required. Please log in first.');
        }
        const currentUserId = Number(req.session.userId);

        // 4. LIST / SEARCH / FILTER STUDENTS (SELECT + COUNT / GROUP BY)
        if (action === 'list') {
            const search = String(body.search ?? '').trim();
            const department = String(body.department ?? '').trim();

            const conditions = [];
            const params = [];

            if (search !== '') {
                const escapedSearch = search.replace(/[\\%_]/g, '\\$&');
                const like = `%${escapedSearch}%`;
                conditions.push("(full_name LIKE ? ESCAPE '\\\\' OR email LIKE ? ESCAPE '\\\\')");
                params.push(like, like);
            }

            if (department !== '' && ALLOWED_DEPARTMENTS.includes(department)) {
                conditions.push('department = ?');
                params.push(department);
            }

            let sql = 'SELECT id, full_name, email, department FROM users';
            if (conditions.length > 0) {
                sql += ` WHERE ${conditions.join(' AND ')}`;
            }
            sql += ' ORDER BY id DESC';

            const [students] = await pool.execute(sql, params);
            const stats = await fetchStats();

            return sendJson(res, 200, true, 'Students loaded from MySQL.', { students, stats });
        }

        // 5. CREATE STUDENT (INSERT with bcrypt hash)
        if (action === 'create') {
            const fullName = String(body.full_name ?? '').trim();
            const email = String(body.email ?? '').trim();
            const password = String(body.password ?? '');
            const department = String(body.department ?? '').trim();

            if (!fullName || !email || !password || !department) {
                return sendJson(res, 400, false, 'All fields are required.');
            }
            if ([...fullName].length < 2) {
                return sendJson(res, 400, false, 'Full name must be at least 2 characters.');
            }
            if (!isValidEmail(email)) {
                return sendJson(res, 400, false, 'Please enter a valid email address.');
            }
            if (Buffer.byteLength(password, 'utf8') < 4) {
                return sendJson(res, 400, false, 'Password must be at least 4 characters.');
            }
            if (!ALLOWED_DEPARTMENTS.includes(department)) {
                return sendJson(res, 400, false, 'Please select a valid department.');
            }

            const passwordHash = await bcrypt.hash(password, 10);

            try {
                const [result] = await pool.execute(
                    'INSERT INTO users (full_name, email, password, department) VALUES (?, ?, ?, ?)',
                    [fullName, email, passwordHash, department]
                );

                return sendJson(res, 201, true, 'Student stored in MySQL successfully!', {
                    id: Number(result.insertId),
                    full_name: fullName,
                    email,
                    department
                });
            } catch (err) {
                if (err.code === 'ER_DUP_ENTRY' || err.errno === 1062) {
                    return sendJson(res, 409, false, 'Email already exists in database.');
                }
                console.error('Create student failed:', err.message);
                return sendJson(res, 500, false, 'Failed to store student record.');
            }
        }

        // 6. UPDATE STUDENT (UPDATE with optional password change)
        if (action === 'update') {
            const id = parsePositiveInt(body.id);
            const fullName = String(body.full_name ?? '').trim();
            const email = String(body.email ?? '').trim();
            const password = String(body.password ?? '');
            const department = String(body.department ?? '').trim();

            if (!id) {
                return sendJson(res, 400, false, 'Invalid student ID.');
            }
            if (!fullName || !email || !department) {
                return sendJson(res, 400, false, 'Full name, email, and department are required.');
            }
            if ([...fullName].length < 2) {
                return sendJson(res, 400, false, 'Full name must be at least 2 characters.');
            }
            if (!isValidEmail(email)) {
                return sendJson(res, 400, false, 'Please enter a valid email address.');
            }
            if (password !== '' && Buffer.byteLength(password, 'utf8') < 4) {
                return sendJson(res, 400, false, 'New password must be at least 4 characters.');
            }
            if (!ALLOWED_DEPARTMENTS.includes(department)) {
                return sendJson(res, 400, false, 'Please select a valid department.');
            }

            const [existing] = await pool.execute('SELECT id FROM users WHERE id = ?', [id]);
            if (existing.length === 0) {
                return sendJson(res, 404, false, 'Student record not found.');
            }

            try {
                let result;
                if (password !== '') {
                    const passwordHash = await bcrypt.hash(password, 10);
                    [result] = await pool.execute(
                        'UPDATE users SET full_name = ?, email = ?, password = ?, department = ? WHERE id = ?',
                        [fullName, email, passwordHash, department, id]
                    );
                } else {
                    [result] = await pool.execute(
                        'UPDATE users SET full_name = ?, email = ?, department = ? WHERE id = ?',
                        [fullName, email, department, id]
                    );
                }

                const changedRows = Number(result.changedRows ?? result.affectedRows ?? 0);
                const message = (changedRows === 0 && password === '')
                    ? 'No changes detected (record values are identical).'
                    : 'Student record updated in MySQL!';

                return sendJson(res, 200, true, message, {
                    student: { id, full_name: fullName, email, department },
                    is_current_user: id === currentUserId
                });
            } catch (err) {
                if (err.code === 'ER_DUP_ENTRY' || err.errno === 1062) {
                    return sendJson(res, 409, false, 'Email already belongs to another student.');
                }
                console.error('Update student failed:', err.message);
                return sendJson(res, 500, false, 'Failed to update student record.');
            }
        }

        // 7. DELETE STUDENT (DELETE by id, prevents self-deletion)
        if (action === 'delete') {
            const id = parsePositiveInt(body.id);

            if (!id) {
                return sendJson(res, 400, false, 'Invalid student ID.');
            }
            if (id === currentUserId) {
                return sendJson(res, 400, false, 'You cannot delete your own currently logged-in account.');
            }

            const [result] = await pool.execute('DELETE FROM users WHERE id = ?', [id]);
            if (Number(result.affectedRows) === 0) {
                return sendJson(res, 404, false, 'Student record not found.');
            }

            return sendJson(res, 200, true, 'Student record deleted from MySQL.', { deleted_id: id });
        }

        return sendJson(res, 400, false, 'Invalid request action.');
    } catch (err) {
        console.error('API request failed:', err.message);
        return sendJson(
            res,
            500,
            false,
            'Database connection failed. Please make sure MySQL is running and nodejs/.env settings are correct.'
        );
    }
});

// Clean JSON handler for unexpected body-parsing / multer errors
app.use((err, req, res, next) => {
    if (err instanceof multer.MulterError || err instanceof SyntaxError) {
        return sendJson(res, 400, false, 'Invalid request payload.');
    }
    console.error('Server error:', err.message);
    return sendJson(res, 500, false, 'Internal server error.');
});

app.listen(PORT, '127.0.0.1', () => {
    console.log(`Node.js MySQL connector running at http://localhost:${PORT}/`);
});
