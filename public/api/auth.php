<?php
/**
 * Soarghaati Law College - Official Server-Side Admin Authentication API
 * Handles bcrypt login, session verification, logout, and secure password change
 * with IP brute-force rate limiting.
 */

require_once __DIR__ . '/_security.php';
slc_send_headers('GET, POST, OPTIONS');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

// -----------------------------------------------------------------------------
// 1. GET /api/auth?action=check — Validate current session token/cookie
// -----------------------------------------------------------------------------
if ($method === 'GET') {
    $sess = slc_current_session();
    if (!$sess) {
        http_response_code(401);
        echo json_encode(['success' => false, 'authenticated' => false]);
        exit;
    }
    echo json_encode([
        'success' => true,
        'authenticated' => true,
        'user' => [
            'email' => $sess['email'],
            'role' => 'Super Admin',
            'expiresAt' => $sess['expiresAt'],
        ]
    ]);
    exit;
}

// -----------------------------------------------------------------------------
// 2. POST /api/auth — login, logout, change-password
// -----------------------------------------------------------------------------
if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    if (!is_array($data)) $data = [];
    if (!$action && isset($data['action'])) $action = (string)$data['action'];

    // A. LOGOUT
    if ($action === 'logout') {
        slc_destroy_session(false);
        echo json_encode(['success' => true, 'message' => 'Logged out securely.']);
        exit;
    }

    // B. LOGIN (Rate-limited: max 5 attempts per 15 minutes per IP)
    if ($action === 'login') {
        if (!slc_rate_limit('admin_login', 5, 900)) {
            http_response_code(429);
            echo json_encode([
                'success' => false,
                'error' => 'Too many failed login attempts. Please wait 15 minutes and try again.'
            ]);
            exit;
        }

        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');
        $remember = !empty($data['remember']);

        if (!$email || !$password) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Email and password are required.']);
            exit;
        }

        $auth = slc_get_auth_record();
        $allowedEmails = array_map('strtolower', $auth['allowedEmails'] ?? [$auth['email']]);

        $emailOk = in_array($email, $allowedEmails, true);
        $passOk = password_verify($password, $auth['passwordHash']);

        if (!$emailOk || !$passOk) {
            usleep(400000); // 400ms delay to slow automated guessing
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Invalid administrator email or password.']);
            exit;
        }

        // Successful login clears failure counter for this IP
        slc_rate_limit_clear('admin_login');

        $session = slc_create_session($email, $remember);

        echo json_encode([
            'success' => true,
            'token' => $session['token'],
            'expiresAt' => $session['expiresAt'],
            'user' => [
                'email' => $email,
                'name' => 'College Principal / Administrator',
                'role' => 'Super Admin',
                'department' => 'Administration & Admissions',
                'institution' => 'Soarghaati Law College, Pithoragarh',
                'lastLogin' => date('c'),
            ]
        ]);
        exit;
    }

    // C. CHANGE PASSWORD (Requires active authenticated admin session)
    if ($action === 'change-password') {
        $sess = slc_require_admin();

        if (!slc_rate_limit('change_pw', 5, 900)) {
            http_response_code(429);
            echo json_encode(['success' => false, 'error' => 'Too many attempts. Please wait 15 minutes.']);
            exit;
        }

        $currentPassword = (string)($data['currentPassword'] ?? '');
        $newPassword = (string)($data['newPassword'] ?? '');

        if (strlen($newPassword) < 8) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'New password must be at least 8 characters long.']);
            exit;
        }

        $auth = slc_get_auth_record();
        if (!password_verify($currentPassword, $auth['passwordHash'])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Current password does not match.']);
            exit;
        }

        $auth['passwordHash'] = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 11]);
        $auth['updatedAt'] = date('c');

        if (!slc_write_json(SLC_AUTH_FILE, $auth)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Failed to save new password on server.']);
            exit;
        }

        // Revoke all old sessions, then issue a fresh one for this user
        slc_destroy_session(true);
        $fresh = slc_create_session($sess['email'], false);

        echo json_encode([
            'success' => true,
            'message' => 'Administrator password updated securely on server. All other sessions signed out.',
            'token' => $fresh['token'],
            'expiresAt' => $fresh['expiresAt'],
        ]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Unknown auth action.']);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Method not allowed']);
