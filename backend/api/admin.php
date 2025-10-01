<?php
declare(strict_types=1);

// -------- CORS & Preflight --------
header('Access-Control-Allow-Origin: *'); // restrict in production
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// -------- JSON Helpers --------
function json_input(): array {
    $raw = file_get_contents('php://input') ?: '';
    $data = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('Invalid JSON');
    }
    return is_array($data) ? $data : [];
}

function send_json($data, int $status = 200): void {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($status);
    }
    if (ob_get_length()) { ob_clean(); }
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

// -------- Authorization Helpers --------
if (!function_exists('getallheaders')) {
    function getallheaders(): array {
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (strpos($name, 'HTTP_') === 0) {
                $key = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))));
                $headers[$key] = $value;
            }
        }
        return $headers;
    }
}

function get_authorization_header(): ?string {
    $headers = getallheaders();
    foreach ($headers as $k => $v) {
        if (strcasecmp($k, 'Authorization') === 0) {
            return (string)$v;
        }
    }
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        return (string)$_SERVER['HTTP_AUTHORIZATION'];
    }
    if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    return null;
}

function get_bearer_token(): ?string {
    $auth = get_authorization_header();
    if ($auth && preg_match('/^Bearer\\s+(\\S+)$/i', $auth, $m)) {
        return $m[1];
    }
    return null;
}

// -------- App Bootstrap --------
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../controllers/adminController.php'; // defines AdminsApiController

try {
    $pdo = (new Database())->getConnection();
    $admins = new AdminsApiController($pdo);

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path   = $_GET['path'] ?? '';

    // -------- Routes --------

    // Register: POST /?path=register
    // Body: JSON { firstName, lastName, email, password }
    if ($method === 'POST' && ($path === 'register' || $path === 'signup')) {
        $payload = json_input();
        $res = $admins->registerAdminController($payload);
        send_json(['ok' => true, 'admin_id' => $res['admin_id'], 'token' => $res['token'], 'expires_at' => $res['expires_at']], 201);
    }

    // Login: POST /?path=login
    // Body: JSON { email, password }
    if ($method === 'POST' && $path === 'login') {
        $payload = json_input();
        $res = $admins->loginByEmailPasswordController($payload);
        send_json([
            'ok'         => true,
            'admin_id'   => $res['admin_id'],
            'token'      => $res['token'],
            'expires_at' => $res['expires_at'],
            'firstName'  => $res['firstName'] ?? null,
            'lastName'   => $res['lastName'] ?? null,
            'email'      => $res['email'] ?? null
        ], 200);
    }

    // Me: GET /?path=me
    // Header: Authorization: Bearer <token>
    if ($method === 'GET' && ($path === 'me' || $path === 'profile')) {
        $token = get_bearer_token();
        if (!$token) {
            send_json(['ok' => false, 'message' => 'Missing Bearer token'], 401);
        }
        $admin = $admins->getAdminByTokenController($token);
        if (!$admin) {
            send_json(['ok' => false, 'message' => 'Invalid or expired token'], 401);
        }
        send_json(['ok' => true, 'admin' => $admin], 200);
    }

    // Optional: POST /?path=revoke (body: JSON { token })
    if ($method === 'POST' && $path === 'revoke') {
        $payload = json_input();
        $token = isset($payload['token']) ? trim((string)$payload['token']) : '';
        if ($token === '') {
            send_json(['ok' => false, 'message' => 'Token required'], 400);
        }
        $admins->revokeTokenController($token);
        send_json(['ok' => true, 'message' => 'Token revoked'], 200);
    }

    // Fallback
    send_json(['ok' => false, 'message' => 'Invalid route'], 404);

} catch (RuntimeException $e) {
    send_json(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    send_json(['ok' => false, 'message' => 'Server error', 'detail' => $e->getMessage()], 500);
}
