<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/Admin.php'; // ensure this file defines class AdminAuth (register, loginByEmailAndPassword, getAdminByToken, revoke...)

// Namespaces/imports as needed
use PDO;
use RuntimeException;

class AdminsApiController
{
    private AdminAuth $auth;

    public function __construct(PDO $db)
    {
        // AdminAuth encapsulates password_hash/password_verify and token issuance
        $this->auth = new AdminAuth($db);
    }

    /**
     * Register a new admin.
     * Expects $request keys: firstName, lastName, email, password
     * Returns: ['admin_id' => int, 'token' => string, 'expires_at' => string]
     */
    public function registerAdminController(array $request): array
    {
        $required = ['firstName','lastName','email','password'];
        foreach ($required as $f) {
            if (!isset($request[$f]) || $request[$f] === '') {
                throw new RuntimeException("Missing field: $f");
            }
        }
        $email = (string)$request['email'];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid email format');
        }

        return $this->auth->register(
            (string)$request['firstName'],
            (string)$request['lastName'],
            $email,
            (string)$request['password']
        );
    }

    /**
     * Login by email/password.
     * Expects $request keys: email, password
     * Returns: ['admin_id' => int, 'token' => string, 'expires_at' => string, firstName, lastName, email]
     */
    public function loginByEmailPasswordController(array $request): array
    {
        if (empty($request['email']) || empty($request['password'])) {
            throw new RuntimeException('Email and password required');
        }
        $email = (string)$request['email'];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid email format');
        }

        // AdminAuth::loginByEmailAndPassword uses password_verify against the stored password_hash
        return $this->auth->loginByEmailAndPassword($email, (string)$request['password']);
    }

    /**
     * Get admin by token (direct token string).
     * Returns: admin array or null if invalid/expired
     */
    public function getAdminByTokenController(string $token): ?array
    {
        $token = trim($token);
        if ($token === '') {
            throw new RuntimeException('Token required');
        }
        return $this->auth->getAdminByToken($token);
    }

    /**
     * Helper: Extract Bearer token from an Authorization header map and return admin.
     * Pass headers as ['Authorization' => 'Bearer <token>'] or a getallheaders()-like array.
     */
    public function getAdminFromHeadersController(array $headers): ?array
    {
        $token = null;

        // Normalize header keys (case-insensitive)
        $norm = [];
        foreach ($headers as $k => $v) {
            $norm[strtolower($k)] = $v;
        }

        if (isset($norm['authorization']) && preg_match('/^Bearer\s+(\S+)$/i', (string)$norm['authorization'], $m)) {
            $token = $m[1];
        }

        if (!$token) {
            return null;
        }
        return $this->auth->getAdminByToken($token);
    }

    /**
     * Revoke a single token.
     */
    public function revokeTokenController(string $token): void
    {
        $token = trim($token);
        if ($token === '') {
            throw new RuntimeException('Token required');
        }
        $this->auth->revokeToken($token);
    }

    /**
     * Revoke all tokens for an admin.
     */
    public function revokeAllTokensForAdminController(int $adminId): void
    {
        $this->auth->revokeAllTokensForAdmin($adminId);
    }
}
