<?php
/**
 * Soarghaati Law College - Hardened Brochure Management API
 * - Public: GET (status/url/size metadata)
 * - Admin Only (401 without valid session): POST (upload PDF / physically delete)
 */

require_once __DIR__ . '/_security.php';
slc_send_headers('GET, POST, OPTIONS');

$baseDir = dirname(__DIR__);
$configFile = $baseDir . '/site-config.json';
$uploadDir = $baseDir . '/uploads/brochure';

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

$uploadHtaccess = $uploadDir . '/.htaccess';
if (!file_exists($uploadHtaccess)) {
    $htContent = "Options -Indexes\n<FilesMatch \"\\.(?i:php|phtml|php3|php4|php5|php7|phps|cgi|pl|sh|js|html|htm)\$\">\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order Deny,Allow\n  Deny from all\n</IfModule>\n</FilesMatch>\n";
    @file_put_contents($uploadHtaccess, $htContent);
}

function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max((int)$bytes, 0);
    if ($bytes === 0) return '0 B';
    $pow = floor(log($bytes) / log(1024));
    $pow = min($pow, count($units) - 1);
    return round($bytes / pow(1024, $pow), $precision) . ' ' . $units[$pow];
}

function updateConfigBrochure($configFile, $brochureUrl, $fileName = '', $fileSize = '', $uploadedAt = '') {
    $config = slc_read_json($configFile, []);
    if (!isset($config['institution']) || !is_array($config['institution'])) {
        $config['institution'] = [];
    }
    $config['institution']['brochureUrl'] = $brochureUrl;
    $config['institution']['brochureFileName'] = $fileName;
    $config['institution']['brochureFileSize'] = $fileSize;
    $config['institution']['brochureUploadedAt'] = $uploadedAt;
    return slc_write_json($configFile, $config);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// 1. GET: Public non-sensitive brochure metadata
if ($method === 'GET') {
    $cfg = slc_read_json($configFile, []);
    $inst = $cfg['institution'] ?? [];
    $brochureUrl = $inst['brochureUrl'] ?? '';
    $fileName = $inst['brochureFileName'] ?? '';
    $fileSize = $inst['brochureFileSize'] ?? '';
    $uploadedAt = $inst['brochureUploadedAt'] ?? '';

    $existsOnDisk = false;
    $actualSizeBytes = 0;
    if ($brochureUrl) {
        $cleanPath = ltrim((string)parse_url($brochureUrl, PHP_URL_PATH), '/');
        $fullPath = $baseDir . '/' . $cleanPath;
        if (slc_is_path_inside($fullPath, $baseDir) && is_file($fullPath)) {
            $existsOnDisk = true;
            $actualSizeBytes = @filesize($fullPath);
            if (!$fileSize && $actualSizeBytes > 0) $fileSize = formatBytes($actualSizeBytes);
            if (!$fileName) $fileName = basename($fullPath);
        }
    }

    echo json_encode([
        'success' => true,
        'exists' => $existsOnDisk,
        'url' => $brochureUrl,
        'fileName' => $fileName,
        'fileSize' => $fileSize,
        'sizeBytes' => $actualSizeBytes,
        'uploadedAt' => $uploadedAt
    ]);
    exit;
}

// 2. POST: Upload or Delete (ADMIN AUTH REQUIRED!)
if ($method === 'POST') {
    slc_require_admin();

    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    if (!$action) {
        $raw = @file_get_contents('php://input');
        if ($raw) {
            $json = json_decode($raw, true);
            if (is_array($json) && isset($json['action'])) $action = (string)$json['action'];
        }
    }

    if ($action === 'delete') {
        $deletedCount = 0;
        if (is_dir($uploadDir)) {
            foreach (glob($uploadDir . '/*') ?: [] as $f) {
                if (is_file($f) && basename($f) !== '.htaccess' && slc_is_path_inside($f, $uploadDir)) {
                    if (@unlink($f)) $deletedCount++;
                }
            }
        }
        $cfg = slc_read_json($configFile, []);
        $oldUrl = $cfg['institution']['brochureUrl'] ?? '';
        if ($oldUrl && strpos($oldUrl, '/uploads/brochure/') === false) {
            $oldPath = $baseDir . '/' . ltrim((string)parse_url($oldUrl, PHP_URL_PATH), '/');
            if (slc_is_path_inside($oldPath, $baseDir) && is_file($oldPath) && strtolower(pathinfo($oldPath, PATHINFO_EXTENSION)) === 'pdf' && stripos(basename($oldPath), 'brochure') !== false) {
                @unlink($oldPath);
            }
        }

        updateConfigBrochure($configFile, '', '', '', '');
        echo json_encode([
            'success' => true,
            'message' => 'Brochure PDF permanently deleted from server storage.',
            'deletedFiles' => $deletedCount
        ]);
        exit;
    }

    if (!isset($_FILES['brochure']) && !isset($_FILES['file'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'No brochure file was uploaded.']);
        exit;
    }

    $file = $_FILES['brochure'] ?? $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Upload failed (max 50 MB).']);
        exit;
    }

    $maxBytes = 50 * 1024 * 1024;
    if ($file['size'] > $maxBytes) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'File exceeds 50 MB limit.']);
        exit;
    }

    $originalName = $file['name'];
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Only PDF files (.pdf) are allowed.']);
        exit;
    }

    // Verify genuine PDF magic bytes (%PDF-)
    $fh = @fopen($file['tmp_name'], 'rb');
    $header = $fh ? fread($fh, 5) : '';
    if ($fh) fclose($fh);
    if ($header !== '%PDF-') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid file: uploaded file is not a genuine PDF document.']);
        exit;
    }

    // Remove previous uploaded brochures to save hosting storage
    foreach (glob($uploadDir . '/*') ?: [] as $old) {
        if (is_file($old) && basename($old) !== '.htaccess' && slc_is_path_inside($old, $uploadDir)) {
            @unlink($old);
        }
    }

    $safeBaseName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', pathinfo($originalName, PATHINFO_FILENAME));
    if (empty($safeBaseName)) $safeBaseName = 'Soarghaati_Law_College_Brochure';
    $targetFileName = substr($safeBaseName, 0, 60) . '_' . date('Ymd_His') . '.pdf';
    $targetPath = $uploadDir . '/' . $targetFileName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to save PDF on server.']);
        exit;
    }

    @chmod($targetPath, 0644);
    $relativeUrl = '/uploads/brochure/' . $targetFileName;
    $fileSizeFormatted = formatBytes(@filesize($targetPath));
    $now = date('c');

    updateConfigBrochure($configFile, $relativeUrl, slc_clean_text($originalName, 140), $fileSizeFormatted, $now);

    echo json_encode([
        'success' => true,
        'message' => 'Brochure uploaded and published to live website.',
        'data' => [
            'url' => $relativeUrl,
            'fileName' => slc_clean_text($originalName, 140),
            'fileSize' => $fileSizeFormatted,
            'uploadedAt' => $now
        ]
    ]);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Method not allowed']);
