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
require_once __DIR__ . '/../controllers/sliderController.php';

try {
    $pdo = (new Database())->getConnection();
    $sliders = new SlidersController($pdo);

    $method = $_SERVER['REQUEST_METHOD'];
    $path   = $_GET['path'] ?? '';

    // Create Slider (image required)
    // Accepts multipart/form-data so $_FILES['image'] is available for move_uploaded_file in controller
    if ($method === 'POST' && ($path === 'add' || $path === 'add-slider' || $path === '')) {
        $sliders->add($_POST);
    }

    // Update slider (partial), supports POST or PUT
    if (($method === 'POST' && $path === 'update') || ($method === 'PUT' && $path === 'update')) {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

        if ($method === 'PUT' && $id <= 0) {
            // Read URL-encoded PUT body if sent that way
            parse_str(file_get_contents('php://input') ?: '', $putData);
            $id = $id > 0 ? $id : (int)($putData['id'] ?? 0);
            if ($id <= 0) {
                send_json(['ok'=>false,'message'=>'Missing id'], 400);
            }
            $sliders->update($id, $putData);
        } else {
            if ($id <= 0) {
                $id = (int)($_POST['id'] ?? 0);
            }
            if ($id <= 0) {
                send_json(['ok'=>false,'message'=>'Missing id'], 400);
            }
            $sliders->update($id, $_POST);
        }
    }

    // Get all sliders
    if ($method === 'GET' && ($path === 'all' || $path === 'list' || $path === 'get')) {
        $sliders->getAll();
    }

    // Get slider by id
    if ($method === 'GET' && ($path === 'get-by-id' || $path === 'single')) {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($id <= 0) {
            send_json(['ok'=>false,'message'=>'Missing id'], 400);
        }
        $sliders->getById($id);
    }

    // Delete slider
    if (($method === 'DELETE' && $path === 'delete') || ($method === 'POST' && $path === 'delete')) {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($method !== 'DELETE' && $id <= 0) {
            $id = (int)($_POST['id'] ?? 0);
        }
        if ($id <= 0) {
            send_json(['ok'=>false,'message'=>'Missing id'], 400);
        }
        $sliders->delete($id);
    }

    send_json(['ok'=>false,'message'=>'Invalid route'], 404);

} catch (Throwable $e) {
    send_json(['ok'=>false,'message'=>'Server error','detail'=>$e->getMessage()], 500);
}
