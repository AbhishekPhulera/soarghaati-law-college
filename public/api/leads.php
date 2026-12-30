<?php
/**
 * Soarghaati Law College - Hardened Leads Database API
 * - Public: POST (create new admission enquiry, rate-limited & strictly validated)
 * - Admin Only (401 without valid session): GET, update, delete, clear
 */

require_once __DIR__ . '/_security.php';
slc_send_headers('GET, POST, OPTIONS');

$dbPath = SLC_DATA_DIR . '/leads.db';
$jsonPath = SLC_DATA_DIR . '/leads.json';

$ALLOWED_STATUSES = [
    'New',
    'Contacted',
    'Follow-up Required',
    'Interested',
    'Not Interested',
    'Admission Completed'
];

$pdo = null;
try {
    if (extension_loaded('pdo_sqlite')) {
        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE IF NOT EXISTS leads (
            id TEXT PRIMARY KEY,
            student_name TEXT NOT NULL,
            mobile TEXT NOT NULL,
            email TEXT,
            course TEXT NOT NULL,
            percentage TEXT,
            state TEXT,
            city TEXT,
            status TEXT DEFAULT 'New',
            notes TEXT DEFAULT '',
            source TEXT DEFAULT 'Website Modal',
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )");
    }
} catch (Exception $e) {
    $pdo = null;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

// -----------------------------------------------------------------------------
// 1. GET: Fetch all leads (ADMIN AUTH REQUIRED — Protects Student PII!)
// -----------------------------------------------------------------------------
if ($method === 'GET') {
    slc_require_admin();

    if ($pdo) {
        try {
            $stmt = $pdo->query("SELECT * FROM leads ORDER BY datetime(created_at) DESC");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $leads = array_map(function($r) {
                return [
                    'id' => $r['id'],
                    'studentName' => $r['student_name'],
                    'mobile' => $r['mobile'],
                    'email' => $r['email'] ?? '',
                    'course' => $r['course'],
                    'percentage' => $r['percentage'] ?? '',
                    'state' => $r['state'] ?? '',
                    'city' => $r['city'] ?? '',
                    'status' => $r['status'] ?? 'New',
                    'notes' => $r['notes'] ?? '',
                    'source' => $r['source'] ?? 'Website Modal',
                    'createdAt' => $r['created_at'],
                    'updatedAt' => $r['updated_at']
                ];
            }, $rows);
            echo json_encode(['success' => true, 'data' => $leads]);
            exit;
        } catch (Exception $e) {
            // fallback to json
        }
    }

    $leads = slc_read_json($jsonPath, []);
    echo json_encode(['success' => true, 'data' => $leads]);
    exit;
}

// -----------------------------------------------------------------------------
// 2. POST: Admin actions (clear/delete/update) OR Public lead creation
// -----------------------------------------------------------------------------
if ($method === 'POST') {
    $rawInput = file_get_contents('php://input');
    if (strlen($rawInput) > 32768) {
        http_response_code(413);
        echo json_encode(['success' => false, 'error' => 'Payload too large.']);
        exit;
    }

    $data = json_decode($rawInput, true);
    if (!$data || !is_array($data)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid JSON input']);
        exit;
    }

    $effectiveAction = $action ?: ($data['action'] ?? '');

    // CLEAR ALL LEADS (ADMIN ONLY)
    if ($effectiveAction === 'clear') {
        slc_require_admin();
        if ($pdo) {
            try { $pdo->exec("DELETE FROM leads"); } catch (Exception $e) {}
        }
        slc_write_json($jsonPath, []);
        echo json_encode(['success' => true, 'message' => 'All leads cleared successfully.']);
        exit;
    }

    // DELETE SINGLE LEAD (ADMIN ONLY)
    if ($effectiveAction === 'delete') {
        slc_require_admin();
        $id = slc_clean_text($data['id'] ?? '', 40);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Missing lead ID']);
            exit;
        }
        if ($pdo) {
            try {
                $stmt = $pdo->prepare("DELETE FROM leads WHERE id = :id");
                $stmt->execute([':id' => $id]);
            } catch (Exception $e) {}
        }
        $leads = slc_read_json($jsonPath, []);
        $leads = array_values(array_filter($leads, function($l) use ($id) {
            return ($l['id'] ?? '') !== $id;
        }));
        slc_write_json($jsonPath, $leads);
        echo json_encode(['success' => true]);
        exit;
    }

    // UPDATE STATUS / NOTES (ADMIN ONLY)
    if ($effectiveAction === 'update') {
        slc_require_admin();
        $id = slc_clean_text($data['id'] ?? '', 40);
        $status = slc_clean_text($data['status'] ?? '', 40);
        $hasNotes = array_key_exists('notes', $data) && $data['notes'] !== null;
        $notes = $hasNotes ? slc_clean_text($data['notes'], 2000) : null;
        $now = date('c');

        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Missing lead ID']);
            exit;
        }
        if ($status && !in_array($status, $ALLOWED_STATUSES, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid status value.']);
            exit;
        }

        if ($pdo) {
            try {
                if ($status && $hasNotes) {
                    $stmt = $pdo->prepare("UPDATE leads SET status = :status, notes = :notes, updated_at = :updated_at WHERE id = :id");
                    $stmt->execute([':status' => $status, ':notes' => $notes, ':updated_at' => $now, ':id' => $id]);
                } elseif ($status) {
                    $stmt = $pdo->prepare("UPDATE leads SET status = :status, updated_at = :updated_at WHERE id = :id");
                    $stmt->execute([':status' => $status, ':updated_at' => $now, ':id' => $id]);
                } elseif ($hasNotes) {
                    $stmt = $pdo->prepare("UPDATE leads SET notes = :notes, updated_at = :updated_at WHERE id = :id");
                    $stmt->execute([':notes' => $notes, ':updated_at' => $now, ':id' => $id]);
                }
            } catch (Exception $e) {}
        }

        $leads = slc_read_json($jsonPath, []);
        $found = false;
        foreach ($leads as &$lead) {
            if (($lead['id'] ?? '') === $id) {
                if ($status) $lead['status'] = $status;
                if ($hasNotes) $lead['notes'] = $notes;
                $lead['updatedAt'] = $now;
                $found = true;
                break;
            }
        }
        if ($found) slc_write_json($jsonPath, $leads);
        echo json_encode(['success' => true]);
        exit;
    }

    // CREATE NEW LEAD (PUBLIC — Rate-limited: max 8 per 15 min per IP)
    if (!slc_rate_limit('lead_submit', 8, 900)) {
        http_response_code(429);
        echo json_encode(['success' => false, 'error' => 'Too many enquiries submitted. Please wait a few minutes and try again.']);
        exit;
    }

    $studentName = slc_clean_text($data['studentName'] ?? $data['name'] ?? '', 120);
    $rawMobile = preg_replace('/[^0-9+\-\s]/', '', (string)($data['mobile'] ?? $data['phone'] ?? ''));
    $mobileDigits = preg_replace('/[^0-9]/', '', $rawMobile);
    $email = slc_clean_text($data['email'] ?? '', 160);
    $course = slc_clean_text($data['course'] ?? $data['program'] ?? '', 120);
    $percentage = slc_clean_text($data['percentage'] ?? $data['qualification'] ?? '', 80);
    $state = slc_clean_text($data['state'] ?? '', 80);
    $city = slc_clean_text($data['city'] ?? '', 100);
    $source = slc_clean_text($data['source'] ?? 'Website Form', 60);
    $now = date('c');

    if (empty($studentName) || strlen($mobileDigits) < 10 || strlen($mobileDigits) > 15) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Valid student name and mobile number (10+ digits) are required.']);
        exit;
    }
    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $email = '';
    }

    $id = 'SLC-' . date('Y') . '-' . substr(strtoupper(bin2hex(random_bytes(3))), 0, 5);
    $record = [
        'id' => $id,
        'studentName' => $studentName,
        'mobile' => $rawMobile,
        'email' => $email,
        'course' => $course ?: 'General Enquiry',
        'percentage' => $percentage,
        'state' => $state,
        'city' => $city,
        'status' => 'New',
        'notes' => '',
        'source' => $source,
        'createdAt' => $now,
        'updatedAt' => $now
    ];

    if ($pdo) {
        try {
            $stmt = $pdo->prepare("INSERT INTO leads (id, student_name, mobile, email, course, percentage, state, city, status, notes, source, created_at, updated_at)
                VALUES (:id, :name, :mobile, :email, :course, :percentage, :state, :city, 'New', '', :source, :created_at, :updated_at)");
            $stmt->execute([
                ':id' => $id,
                ':name' => $studentName,
                ':mobile' => $rawMobile,
                ':email' => $email,
                ':course' => $record['course'],
                ':percentage' => $percentage,
                ':state' => $state,
                ':city' => $city,
                ':source' => $source,
                ':created_at' => $now,
                ':updated_at' => $now
            ]);
        } catch (Exception $e) {}
    }

    $leads = slc_read_json($jsonPath, []);
    array_unshift($leads, $record);
    slc_write_json($jsonPath, $leads);

    echo json_encode(['success' => true, 'id' => $id]);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Method not allowed']);
