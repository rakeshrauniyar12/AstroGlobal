<?php
declare(strict_types=1);

// -------- CORS & Preflight --------
header('Access-Control-Allow-Origin: *'); // restrict in production
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// -------- JSON Response Helper --------
function send_json($data, int $status = 200): void {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($status);
    }
    if (ob_get_length()) { ob_clean(); }
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../controllers/purposeController.php';

try {
    $pdo = (new Database())->getConnection();
    $purpose = new PurposeController($pdo);

    $method = $_SERVER['REQUEST_METHOD'];
    $path   = $_GET['path'] ?? '';

    // Create purpose (multipart/form-data with title + image)
    if ($method === 'POST' && ($path === 'add' || $path === 'add-purpose' || $path === '')) {
        $purpose->add($_POST); // controller responds JSON + exit
    }

    // Update purpose (id via query or form field)
    // Note: PHP won’t populate $_FILES on PUT reliably; prefer POST with ?path=update&id=.. or _method=PUT
    if (($method === 'POST' && $path === 'update') || ($method === 'PUT' && $path === 'update')) {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

        if ($method === 'PUT' && $id <= 0) {
            // For pure PUT with x-www-form-urlencoded, parse body
            parse_str(file_get_contents('php://input') ?: '', $putData);
            $id = $id > 0 ? $id : (int)($putData['id'] ?? 0);
            // Files typically not available on PUT; recommend POST override
            $purpose->update($id, $putData); // controller responds JSON + exit
        } else {
            // POST override path; supports files via $_FILES
            if ($id <= 0) {
                $id = (int)($_POST['id'] ?? 0);
            }
            if ($id <= 0) {
                send_json(['ok'=>false,'message'=>'Missing id'], 400);
            }
            $purpose->update($id, $_POST); // controller responds JSON + exit
        }
    }

    // Get all or single
    if ($method === 'GET' && ($path === 'all' || $path === 'list' || $path === 'get')) {
        $purpose->all(); // controller responds JSON + exit
    }

    // Delete by id
    if (($method === 'DELETE' && $path === 'delete') || ($method === 'POST' && $path === 'delete')) {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($method !== 'DELETE' && $id <= 0) {
            // For POST delete, accept id in form
            $id = (int)($_POST['id'] ?? 0);
        }
        if ($id <= 0) {
            send_json(['ok'=>false,'message'=>'Missing id'], 400);
        }
        $purpose->delete($id); // controller responds JSON + exit
    }

    // Fallback
    send_json(['ok'=>false,'message'=>'Invalid route'], 404);

} catch (Throwable $e) {
    send_json(['ok'=>false,'message'=>'Server error','detail'=>$e->getMessage()], 500);
}
