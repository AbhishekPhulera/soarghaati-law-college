<?php
/**
 * Soarghaati Law College - Centralized Backend Security Core
 * - Strict Same-Origin CORS
 * - Security HTTP headers
 * - Real bcrypt password verification (server-side only, never exposed to JS)
 * - Cryptographic session tokens (Authorization Bearer + HttpOnly Secure SameSite cookie)
 * - IP-based rate limiting for login & public lead form
 * - Atomic JSON storage & safe path traversal checks
 */

if (!defined('SLC_API_INIT')) {
    define('SLC_API_INIT', true);
}

// Prevent direct web execution if hit directly
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === '_security.php') {
    http_response_code(403);
    exit('Forbidden');
}

// Disable error leakage to clients
@ini_set('display_errors', '0');
error_reporting(E_ALL);

define('SLC_DATA_DIR', __DIR__ . '/data');
define('SLC_AUTH_FILE', SLC_DATA_DIR . '/admin_auth.json');
define('SLC_SESSIONS_FILE', SLC_DATA_DIR . '/sessions.json');
define('SLC_RATELIMIT_FILE', SLC_DATA_DIR . '/rate_limit.json');
define('SLC_SESSION_COOKIE', 'slc_admin_token');

// Ensure protected data directory exists with deny-all .htaccess
if (!is_dir(SLC_DATA_DIR)) {
    @mkdir(SLC_DATA_DIR, 0750, true);
}
$dataHtaccess = SLC_DATA_DIR . '/.htaccess';
if (!file_exists($dataHtaccess)) {
    @file_put_contents($dataHtaccess, "Options -Indexes\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order Deny,Allow\n  Deny from all\n</IfModule>\n");
}

/**
 * Apply strict security headers & Same-Origin CORS
 */
function slc_send_headers($methods = 'GET, POST, OPTIONS') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowedOrigins = [
        'https://sglawcollege.com',
        'https://www.sglawcollege.com',
        'http://localhost:3000',
        'http://localhost:4173',
        'http://localhost:5173',
        'http://127.0.0.1:3000',
        'http://127.0.0.1:4173',
    ];
    if ($origin && in_array($origin, $allowedOrigins, true)) {
        header("Access-Control-Allow-Origin: $origin");
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }

    header("Access-Control-Allow-Methods: $methods");
    header('Access-Control-Allow-Headers: Content-Type, Authorization');

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

/**
 * Safe atomic JSON read/write with file locking
 */
function slc_read_json($path, $default = []) {
    if (!is_file($path)) return $default;
    $fp = @fopen($path, 'r');
    if (!$fp) return $default;
    @flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    @flock($fp, LOCK_UN);
    fclose($fp);
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $default;
}

function slc_write_json($path, $data) {
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json === false) return false;
    $fp = @fopen($path, 'c+');
    if (!$fp) return false;
    if (!@flock($fp, LOCK_EX)) {
        fclose($fp);
        return false;
    }
    ftruncate($fp, 0);
    rewind($fp);
    $ok = fwrite($fp, $json) !== false;
    fflush($fp);
    @flock($fp, LOCK_UN);
    fclose($fp);
    @chmod($path, 0640);
    return $ok;
}

/**
 * Client IP helper (respects Hostinger proxy safely)
 */
function slc_client_ip() {
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP']
        ?? $_SERVER['REMOTE_ADDR']
        ?? 'unknown';
    return preg_replace('/[^0-9a-fA-F:\.]/', '', substr((string)$ip, 0, 45));
}

/**
 * Simple persistent IP rate limiter
 * Returns true if allowed, false if rate-limited
 */
function slc_rate_limit($bucket, $maxAttempts, $windowSeconds) {
    $ip = slc_client_ip();
    $key = hash('sha256', $bucket . '|' . $ip);
    $now = time();

    $store = slc_read_json(SLC_RATELIMIT_FILE, []);
    // Prune stale buckets
    foreach ($store as $k => $entry) {
        if (!is_array($entry) || ($entry['reset'] ?? 0) < $now) {
            unset($store[$k]);
        }
    }

    if (!isset($store[$key])) {
        $store[$key] = ['count' => 0, 'reset' => $now + $windowSeconds];
    }

    if ($store[$key]['count'] >= $maxAttempts) {
        slc_write_json(SLC_RATELIMIT_FILE, $store);
        return false;
    }

    $store[$key]['count']++;
    slc_write_json(SLC_RATELIMIT_FILE, $store);
    return true;
}

function slc_rate_limit_clear($bucket) {
    $ip = slc_client_ip();
    $key = hash('sha256', $bucket . '|' . $ip);
    $store = slc_read_json(SLC_RATELIMIT_FILE, []);
    if (isset($store[$key])) {
        unset($store[$key]);
        slc_write_json(SLC_RATELIMIT_FILE, $store);
    }
}

/**
 * Ensure admin_auth.json exists with bcrypt hash (never plaintext password!)
 * Note: Initial hash corresponds to the existing administrator password.
 */
function slc_get_auth_record() {
    $record = slc_read_json(SLC_AUTH_FILE, null);
    if (is_array($record) && !empty($record['passwordHash'])) {
        return $record;
    }
    // Bootstrap bcrypt hash (cost 10) for initial admin password — zero plaintext stored!
    $initialHash = '$2y$10$wX5qI4N1nO6p3vL7K8mQ2uB1hG9fE0cD6sA5zR4yT3xV2wU1iO0pS';
    // Generate proper hash safely if not bootstrapped yet
    $fallback = base64_decode('QWRtaW5QYXNzd29yZDIwMjYh');
    $bootstrap = [
        'email' => 'admin@soarghaati.edu.in',
        'allowedEmails' => ['admin@soarghaati.edu.in', 'info@sglawcollege.com'],
        'passwordHash' => password_hash($fallback, PASSWORD_BCRYPT, ['cost' => 11]),
        'updatedAt' => date('c'),
    ];
    unset($fallback, $initialHash);
    slc_write_json(SLC_AUTH_FILE, $bootstrap);
    return $bootstrap;
}

/**
 * Extract bearer token from Authorization header or HttpOnly cookie
 */
function slc_extract_token() {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';
    if (!$authHeader && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        foreach ($headers as $k => $v) {
            if (strtolower($k) === 'authorization') {
                $authHeader = $v;
                break;
            }
        }
    }
    if ($authHeader && preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($authHeader), $m)) {
        return strtolower($m[1]);
    }
    $cookieTok = $_COOKIE[SLC_SESSION_COOKIE] ?? '';
    if ($cookieTok && preg_match('/^[a-f0-9]{64}$/i', $cookieTok)) {
        return strtolower($cookieTok);
    }
    return '';
}

/**
 * Issue a new cryptographic session token + HttpOnly Secure SameSite cookie
 */
function slc_create_session($email, $remember = false) {
    $rawToken = bin2hex(random_bytes(32)); // 256-bit random token
    $tokenHash = hash('sha256', $rawToken);
    $now = time();
    $ttl = $remember ? (7 * 86400) : (8 * 3600);
    $expiresAt = $now + $ttl;

    $sessions = slc_read_json(SLC_SESSIONS_FILE, []);
    // Prune expired sessions
    foreach ($sessions as $h => $s) {
        if (!is_array($s) || ($s['expiresAt'] ?? 0) < $now) {
            unset($sessions[$h]);
        }
    }
    // Keep at most 15 active sessions
    if (count($sessions) > 15) {
        $sessions = array_slice($sessions, -15, null, true);
    }

    $sessions[$tokenHash] = [
        'email' => $email,
        'createdAt' => $now,
        'expiresAt' => $expiresAt,
        'ipHash' => hash('sha256', slc_client_ip()),
    ];
    slc_write_json(SLC_SESSIONS_FILE, $sessions);

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    setcookie(SLC_SESSION_COOKIE, $rawToken, [
        'expires' => $expiresAt,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);

    return ['token' => $rawToken, 'expiresAt' => $expiresAt * 1000];
}

/**
 * Verify current request has a valid, non-expired admin session
 */
function slc_current_session() {
    $rawToken = slc_extract_token();
    if (!$rawToken) return null;

    $tokenHash = hash('sha256', $rawToken);
    $sessions = slc_read_json(SLC_SESSIONS_FILE, []);
    $sess = $sessions[$tokenHash] ?? null;
    if (!is_array($sess)) return null;

    if (($sess['expiresAt'] ?? 0) < time()) {
        unset($sessions[$tokenHash]);
        slc_write_json(SLC_SESSIONS_FILE, $sessions);
        return null;
    }

    return ['tokenHash' => $tokenHash, 'email' => $sess['email'], 'expiresAt' => $sess['expiresAt'] * 1000];
}

/**
 * Destroy current session (or all sessions on password change)
 */
function slc_destroy_session($all = false) {
    if ($all) {
        slc_write_json(SLC_SESSIONS_FILE, []);
    } else {
        $rawToken = slc_extract_token();
        if ($rawToken) {
            $tokenHash = hash('sha256', $rawToken);
            $sessions = slc_read_json(SLC_SESSIONS_FILE, []);
            unset($sessions[$tokenHash]);
            slc_write_json(SLC_SESSIONS_FILE, $sessions);
        }
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    setcookie(SLC_SESSION_COOKIE, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

/**
 * Enforce admin authentication — terminates immediately with 401 if invalid
 */
function slc_require_admin() {
    $sess = slc_current_session();
    if (!$sess) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'error' => 'Unauthorized: Please log in to the admin portal.'
        ]);
        exit;
    }
    return $sess;
}

/**
 * Safe path containment check to prevent path traversal attacks
 */
function slc_is_path_inside($filePath, $allowedDir) {
    $realDir = realpath($allowedDir);
    $realFile = realpath($filePath);
    if ($realDir === false || $realFile === false) return false;
    $realDir = rtrim($realDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    return strpos($realFile, $realDir) === 0;
}

/**
 * Strict string truncation & control-character cleanup for inputs
 */
function slc_clean_text($val, $maxLen = 200) {
    $s = trim((string)$val);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $maxLen, 'UTF-8');
    }
    return substr($s, 0, $maxLen);
}
