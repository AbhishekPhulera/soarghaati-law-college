<?php
/**
 * Soarghaati Law College - Hardened Site Configuration API
 * - Public: GET (serves live site config to visitors)
 * - Admin Only (401 without valid session): POST (updates site-config.json)
 */

require_once __DIR__ . '/_security.php';
slc_send_headers('GET, POST, OPTIONS');

$configFile = dirname(__DIR__) . '/site-config.json';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    if (is_file($configFile)) {
        echo file_get_contents($configFile);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Config file not found']);
    }
    exit;
}

if ($method === 'POST') {
    slc_require_admin();

    $input = file_get_contents('php://input');
    if (empty($input)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Empty request body']);
        exit;
    }
    if (strlen($input) > 512 * 1024) {
        http_response_code(413);
        echo json_encode(['success' => false, 'error' => 'Configuration payload too large (max 512 KB).']);
        exit;
    }

    $decoded = json_decode($input, true);
    if (!is_array($decoded) || !isset($decoded['institution']) || !is_array($decoded['institution'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid configuration JSON structure.']);
        exit;
    }

    if (!slc_write_json($configFile, $decoded)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to save site configuration.']);
        exit;
    }

    echo json_encode(['success' => true]);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Method not allowed']);
