<?php
/**
 * Soarghaati Law College - Hardened Website Images Management API
 * - ADMIN AUTH REQUIRED (401 without valid session) on both GET & POST
 * - Strict 2 MB cap, JPG/PNG/WebP allowlist, getimagesize() check, safe deletion
 */

require_once __DIR__ . '/_security.php';
slc_send_headers('GET, POST, OPTIONS');

// Require authenticated admin session for ALL image management operations
slc_require_admin();

$baseDir = dirname(__DIR__);
$configFile = $baseDir . '/site-config.json';
$uploadDir = $baseDir . '/uploads/images';

$SLOTS = [
    'collegeLogo'   => ['default' => '/college-logo.png',            'label' => 'College Logo / Crest'],
    'heroCampus'    => ['default' => '/images/hero-campus.jpg',      'label' => 'Desktop Hero Campus Photo'],
    'mobileHeroBg'  => ['default' => '/mobile-hero-bg.jpg',          'label' => 'Mobile Hero Background'],
    'aboutStudents' => ['default' => '/images/about-students.jpg',   'label' => 'About Section Photo'],
    'courseBaLlb'   => ['default' => '/images/hero-campus.jpg',      'label' => 'B.A. LL.B. Card Photo'],
    'courseLlb'     => ['default' => '/images/law-library.jpg',      'label' => 'LL.B. Card Photo'],
    'courseLlm'     => ['default' => '/images/moot-court.jpg',       'label' => 'LL.M. / 3rd Course Photo'],
    'ctaCampus'     => ['default' => '/images/cta-campus.jpg',       'label' => 'Bottom CTA Banner Photo'],
    'bciLogo'       => ['default' => '/bci-logo.png',                'label' => 'BCI Approval Seal'],
    'ssjuLogo'      => ['default' => '/ssju-logo.png',               'label' => 'SSJ University Seal'],
];

$MAX_BYTES = 2 * 1024 * 1024;

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

$uploadHtaccess = $uploadDir . '/.htaccess';
if (!file_exists($uploadHtaccess)) {
    $htContent = "Options -Indexes\n<FilesMatch \"\\.(?i:php|phtml|php3|php4|php5|php7|phps|cgi|pl|sh|js|html|htm|svg)\$\">\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order Deny,Allow\n  Deny from all\n</IfModule>\n</FilesMatch>\n";
    @file_put_contents($uploadHtaccess, $htContent);
}

function formatBytes($bytes, $precision = 1) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max((int)$bytes, 0);
    if ($bytes === 0) return '0 B';
    $pow = floor(log($bytes) / log(1024));
    $pow = min($pow, count($units) - 1);
    return round($bytes / pow(1024, $pow), $precision) . ' ' . $units[$pow];
}

function deleteOldCustomImage($baseDir, $uploadDir, $url) {
    if (!$url || strpos($url, '/uploads/images/') !== 0) return false;
    $cleanPath = ltrim((string)parse_url($url, PHP_URL_PATH), '/');
    $fullPath = $baseDir . '/' . $cleanPath;
    if (slc_is_path_inside($fullPath, $uploadDir) && is_file($fullPath)) {
        return @unlink($fullPath);
    }
    return false;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $cfg = slc_read_json($configFile, []);
    $images = isset($cfg['images']) && is_array($cfg['images']) ? $cfg['images'] : [];
    $imageMeta = isset($cfg['imageMeta']) && is_array($cfg['imageMeta']) ? $cfg['imageMeta'] : [];

    $result = [];
    foreach ($SLOTS as $key => $info) {
        $activeUrl = isset($images[$key]) && $images[$key] !== '' ? $images[$key] : $info['default'];
        $cleanPath = ltrim((string)parse_url($activeUrl, PHP_URL_PATH), '/');
        $fullPath = $baseDir . '/' . $cleanPath;
        $exists = slc_is_path_inside($fullPath, $baseDir) && is_file($fullPath);
        $sizeBytes = $exists ? @filesize($fullPath) : 0;
        $isCustom = strpos($activeUrl, '/uploads/images/') === 0;
        $meta = isset($imageMeta[$key]) && is_array($imageMeta[$key]) ? $imageMeta[$key] : [];

        $result[$key] = [
            'slot' => $key,
            'label' => $info['label'],
            'url' => $activeUrl,
            'defaultUrl' => $info['default'],
            'isCustom' => $isCustom,
            'exists' => $exists,
            'fileSize' => $meta['fileSize'] ?? ($sizeBytes > 0 ? formatBytes($sizeBytes) : ''),
            'dimensions' => $meta['dimensions'] ?? '',
            'fileName' => $meta['fileName'] ?? basename($cleanPath),
            'uploadedAt' => $meta['uploadedAt'] ?? '',
        ];
    }

    echo json_encode(['success' => true, 'maxBytes' => $MAX_BYTES, 'images' => $result]);
    exit;
}

if ($method === 'POST') {
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    $slot = $_GET['slot'] ?? $_POST['slot'] ?? '';

    if (!$action || !$slot) {
        $raw = @file_get_contents('php://input');
        if ($raw) {
            $json = json_decode($raw, true);
            if (is_array($json)) {
                if (!$action && isset($json['action'])) $action = (string)$json['action'];
                if (!$slot && isset($json['slot'])) $slot = (string)$json['slot'];
            }
        }
    }

    if (!$slot || !isset($SLOTS[$slot])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid or missing image slot.']);
        exit;
    }

    if ($action === 'delete' || $action === 'reset') {
        $cfg = slc_read_json($configFile, []);
        $oldUrl = $cfg['images'][$slot] ?? '';
        $deleted = deleteOldCustomImage($baseDir, $uploadDir, $oldUrl);

        if (!isset($cfg['images']) || !is_array($cfg['images'])) $cfg['images'] = [];
        if (!isset($cfg['imageMeta']) || !is_array($cfg['imageMeta'])) $cfg['imageMeta'] = [];

        $cfg['images'][$slot] = $SLOTS[$slot]['default'];
        unset($cfg['imageMeta'][$slot]);

        if (!slc_write_json($configFile, $cfg)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Failed to update site-config.json on server.']);
            exit;
        }

        echo json_encode([
            'success' => true,
            'message' => 'Custom image deleted from server and restored to default.',
            'deletedFile' => $deleted,
            'data' => [
                'slot' => $slot,
                'url' => $SLOTS[$slot]['default'],
                'defaultUrl' => $SLOTS[$slot]['default'],
                'isCustom' => false,
            ]
        ]);
        exit;
    }

    if (!isset($_FILES['image']) && !isset($_FILES['file'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'No image file was uploaded.']);
        exit;
    }

    $file = $_FILES['image'] ?? $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Image upload failed (max 2 MB).']);
        exit;
    }

    if ($file['size'] > $MAX_BYTES) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'Image exceeds the 2 MB limit (' . formatBytes($file['size']) . '). Please compress it and try again.'
        ]);
        exit;
    }

    $origName = $file['name'];
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Only JPG, PNG, and WebP images are allowed.']);
        exit;
    }

    $imgInfo = @getimagesize($file['tmp_name']);
    if ($imgInfo === false || !in_array($imgInfo['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Uploaded file is not a valid JPG, PNG, or WebP image.']);
        exit;
    }

    $cfg = slc_read_json($configFile, []);
    $oldUrl = $cfg['images'][$slot] ?? '';
    deleteOldCustomImage($baseDir, $uploadDir, $oldUrl);

    $saveExt = ($ext === 'jpeg') ? 'jpg' : $ext;
    $targetFileName = $slot . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $saveExt;
    $targetPath = $uploadDir . '/' . $targetFileName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to save uploaded image on server.']);
        exit;
    }

    @chmod($targetPath, 0644);
    $relativeUrl = '/uploads/images/' . $targetFileName;
    $sizeFormatted = formatBytes(@filesize($targetPath));
    $dims = $imgInfo[0] . '×' . $imgInfo[1] . ' px';
    $now = date('c');

    if (!isset($cfg['images']) || !is_array($cfg['images'])) $cfg['images'] = [];
    if (!isset($cfg['imageMeta']) || !is_array($cfg['imageMeta'])) $cfg['imageMeta'] = [];

    $cfg['images'][$slot] = $relativeUrl;
    $cfg['imageMeta'][$slot] = [
        'fileName' => slc_clean_text($origName, 140),
        'fileSize' => $sizeFormatted,
        'dimensions' => $dims,
        'uploadedAt' => $now,
        'isCustom' => true,
    ];

    if (!slc_write_json($configFile, $cfg)) {
        @unlink($targetPath);
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Image uploaded, but failed to update site-config.json.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => $SLOTS[$slot]['label'] . ' updated successfully!',
        'data' => [
            'slot' => $slot,
            'url' => $relativeUrl,
            'defaultUrl' => $SLOTS[$slot]['default'],
            'fileName' => slc_clean_text($origName, 140),
            'fileSize' => $sizeFormatted,
            'dimensions' => $dims,
            'uploadedAt' => $now,
            'isCustom' => true,
        ]
    ]);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Method not allowed']);
