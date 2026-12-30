<?php
/**
 * Soarghaati Law College - Official Website Images Management API
 * Handles validated image uploads (JPG/PNG/WebP, max 2 MB), live slot metadata,
 * and physical deletion of old/reset custom files to keep Hostinger storage clean.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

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

$MAX_BYTES = 2 * 1024 * 1024; // 2 MB hard limit per website image

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

$uploadHtaccess = $uploadDir . '/.htaccess';
if (!file_exists($uploadHtaccess)) {
    $htContent = "<FilesMatch \"\\.(?i:php|phtml|php3|php4|php5|php7|phps|cgi|pl|sh)\$\">\nRequire all denied\n</FilesMatch>\n";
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

function loadConfig($configFile) {
    if (!file_exists($configFile)) return [];
    $cfg = json_decode(@file_get_contents($configFile), true);
    return is_array($cfg) ? $cfg : [];
}

function saveConfig($configFile, $cfg) {
    return @file_put_contents($configFile, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false;
}

function deleteOldCustomImage($baseDir, $url) {
    if (!$url || strpos($url, '/uploads/images/') !== 0) return false;
    $cleanPath = ltrim(parse_url($url, PHP_URL_PATH), '/');
    $fullPath = $baseDir . '/' . $cleanPath;
    if (is_file($fullPath)) {
        return @unlink($fullPath);
    }
    return false;
}

$method = $_SERVER['REQUEST_METHOD'];

// -----------------------------------------------------------------------------
// 1. GET: Return status of every image slot
// -----------------------------------------------------------------------------
if ($method === 'GET') {
    $cfg = loadConfig($configFile);
    $images = isset($cfg['images']) && is_array($cfg['images']) ? $cfg['images'] : [];
    $imageMeta = isset($cfg['imageMeta']) && is_array($cfg['imageMeta']) ? $cfg['imageMeta'] : [];

    $result = [];
    foreach ($SLOTS as $key => $info) {
        $activeUrl = isset($images[$key]) && $images[$key] !== '' ? $images[$key] : $info['default'];
        $cleanPath = ltrim(parse_url($activeUrl, PHP_URL_PATH), '/');
        $fullPath = $baseDir . '/' . $cleanPath;
        $exists = is_file($fullPath);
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

// -----------------------------------------------------------------------------
// 2. POST: Upload new image for slot OR Delete/Reset slot to default
// -----------------------------------------------------------------------------
if ($method === 'POST') {
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    $slot = $_GET['slot'] ?? $_POST['slot'] ?? '';

    if (!$action || !$slot) {
        $raw = @file_get_contents('php://input');
        if ($raw) {
            $json = json_decode($raw, true);
            if (is_array($json)) {
                if (!$action && isset($json['action'])) $action = $json['action'];
                if (!$slot && isset($json['slot'])) $slot = $json['slot'];
            }
        }
    }

    if (!$slot || !isset($SLOTS[$slot])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid or missing image slot.']);
        exit;
    }

    // A. RESET / DELETE custom uploaded image and restore default
    if ($action === 'delete' || $action === 'reset') {
        $cfg = loadConfig($configFile);
        $oldUrl = $cfg['images'][$slot] ?? '';
        $deleted = deleteOldCustomImage($baseDir, $oldUrl);

        if (!isset($cfg['images']) || !is_array($cfg['images'])) $cfg['images'] = [];
        if (!isset($cfg['imageMeta']) || !is_array($cfg['imageMeta'])) $cfg['imageMeta'] = [];

        $cfg['images'][$slot] = $SLOTS[$slot]['default'];
        unset($cfg['imageMeta'][$slot]);

        if (!saveConfig($configFile, $cfg)) {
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

    // B. UPLOAD replacement image
    if (!isset($_FILES['image']) && !isset($_FILES['file'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'No image file was uploaded.']);
        exit;
    }

    $file = $_FILES['image'] ?? $_FILES['file'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        $msg = 'Image upload failed (code ' . $file['error'] . ').';
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            $msg = 'Image is too large. Maximum allowed size is 2 MB.';
        }
        echo json_encode(['success' => false, 'error' => $msg]);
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
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowedExts, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Only JPG, PNG, and WebP images are allowed.']);
        exit;
    }

    $imgInfo = @getimagesize($file['tmp_name']);
    if ($imgInfo === false) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Uploaded file is not a valid image.']);
        exit;
    }

    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($imgInfo['mime'], $allowedMimes, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Unsupported image format. Use JPG, PNG, or WebP.']);
        exit;
    }

    // Delete any previous custom file for this slot to save disk space
    $cfg = loadConfig($configFile);
    $oldUrl = $cfg['images'][$slot] ?? '';
    deleteOldCustomImage($baseDir, $oldUrl);

    // Normalize extension
    $saveExt = ($ext === 'jpeg') ? 'jpg' : $ext;
    $targetFileName = $slot . '_' . date('Ymd_His') . '.' . $saveExt;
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
        'fileName' => $origName,
        'fileSize' => $sizeFormatted,
        'dimensions' => $dims,
        'uploadedAt' => $now,
        'isCustom' => true,
    ];

    if (!saveConfig($configFile, $cfg)) {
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
            'fileName' => $origName,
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
