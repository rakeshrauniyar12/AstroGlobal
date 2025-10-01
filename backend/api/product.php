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
require_once __DIR__ . '/../controllers/productController.php'; // your thin wrapper around the Products model

try {
    $pdo = (new Database())->getConnection();
    $productsController = new ProductsApiController($pdo);

    $method = $_SERVER['REQUEST_METHOD'];
    $path   = $_GET['path'] ?? '';

    // -------- Routes --------

    // Create product (multipart/form-data; fields in $_POST, files in $_FILES)
    if ($method === 'POST' && ($path === 'add-product' || $path === 'add')) {
        $result = $productsController->addProductController($_POST, $_FILES);
        send_json($result, ($result['ok'] ?? false) ? 200 : 400);
    }

    // Update product
    // Option A: POST override for file uploads (recommended): POST ?path=update-product&id=123 with FormData
    if ($method === 'POST' && $path === 'update-product') {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($_POST['id'] ?? 0);
        if ($id <= 0) send_json(['ok'=>false,'message'=>'Missing id'], 400);
        $result = $productsController->updateProductController($id, $_POST, $_FILES);
        send_json($result, ($result['ok'] ?? false) ? 200 : 400);
    }

    // Option B: pure PUT for non-file updates (x-www-form-urlencoded or JSON), no $_FILES
    if ($method === 'PUT' && $path === 'update-product') {
        $raw = file_get_contents('php://input') ?: '';
        // Support urlencoded updates by default; extend to JSON if needed
        $putData = [];
        parse_str($raw, $putData);
        if (empty($putData) && $raw !== '') {
            // Try JSON decode if not urlencoded
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $putData = $decoded;
            }
        }
        $id = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($putData['id'] ?? 0);
        if ($id <= 0) send_json(['ok'=>false,'message'=>'Missing id'], 400);
        $result = $productsController->updateProductController($id, $putData, null); // no $_FILES on PUT
        send_json($result, ($result['ok'] ?? false) ? 200 : 400);
    }

    // Delete product
    if (($method === 'DELETE' && $path === 'delete-product') || ($method === 'POST' && $path === 'delete-product')) {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($method === 'POST' && $id <= 0) {
            $id = (int) ($_POST['id'] ?? 0);
        }
        if ($id <= 0) send_json(['ok'=>false,'message'=>'Missing id'], 400);
        $ok = $productsController->deleteProductController($id);
        send_json(['ok'=>(bool)$ok, 'message'=>$ok ? 'Deleted' : 'Delete failed'], $ok ? 200 : 400);
    }

    // Get single by id
    if ($method === 'GET' && $path === 'get-product') {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($id <= 0) send_json(['ok'=>false,'message'=>'Missing id'], 400);
        $result = $productsController->getProductByIdController($id);
        send_json($result, ($result['ok'] ?? true) ? 200 : 404);
    }
  if ($method === 'GET' && $path === 'get-product-by-category') {
        $category = $_GET['category'] ?? '';
        if ($category === '') send_json(['ok'=>false,'message'=>'Missing id'], 400);
        $result = $productsController->getProductByCategoryController($category);
        send_json($result, ($result['ok'] ?? true) ? 200 : 404);
    }
    // Get single by slug
    if ($method === 'GET' && $path === 'get-product-by-slug') {
        $slug = $_GET['slug'] ?? '';
        if ($slug === '') send_json(['ok'=>false,'message'=>'Missing slug'], 400);
        $result = $productsController->getProductBySlugController($slug);
        send_json($result, ($result['ok'] ?? true) ? 200 : 404);
    }
   if ($method === 'GET' && $path === 'get-product-all-slug') {
        // $slug = $_GET['slug'] ?? '';
        // if ($slug === '') send_json(['ok'=>false,'message'=>'Missing slug'], 400);
        $result = $productsController->getProductAllSlugController();
        send_json($result, ($result['ok'] ?? true) ? 200 : 404);
    }
    // Get all
    if ($method === 'GET' && ($path === 'get-products' || $path === 'get-all-products' || $path === 'list')) {
        $result = $productsController->getAllProductsController();
        // If model returns raw array, wrap for consistency
        $payload = is_array($result) && isset($result['ok']) ? $result : ['ok'=>true,'data'=>$result];
        send_json($payload, 200);
    }

    // Fallback
    send_json(['ok'=>false,'message'=>'Invalid route'], 404);

} catch (Throwable $e) {
    send_json(['ok'=>false,'message'=>'Server error','detail'=>$e->getMessage()], 500);
}
