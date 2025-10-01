<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/User.php'; // ensure this file defines class UserAuth as provided previously

use PDO;

class UsersApiController
{
    private UserAuth $auth;

    public function __construct(PDO $db)
    {
        // UserAuth encapsulates password_hash/password_verify and token storage
        $this->auth = new UserAuth($db);
    }

    /**
     * Register a new user.
     * Expects $request keys: firstName, lastName, email, phoneNumber, password
     * Returns: ['user_id' => int, 'token' => string]
     */
    public function registerUserController(array $request): array
    {
        $required = ['firstName','lastName','email','phoneNumber','password'];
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
            (string)$request['phoneNumber'],
            (string)$request['password']
        );
    }

    /**
     * Login by email/password.
     * Expects $request keys: email, password
     * Returns: ['user_id' => int, 'token' => string, 'expires_at' => string]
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

        // UserAuth::loginByEmailPassword internally uses password_verify against the stored hash
        return $this->auth->loginByEmailPassword($email, (string)$request['password']);
    }

    /**
     * Get user by token (direct token).
     * Provide a raw token string (e.g., from Authorization header parsing).
     * Returns: user array or null if invalid/expired
     */
    public function getUserByTokenController(string $token): ?array
    {
        $token = trim($token);
        if ($token === '') {
            throw new RuntimeException('Token required');
        }
        return $this->auth->getUserByToken($token);
    }

    /**
     * Optional helper: Extract Bearer token from HTTP headers array and return user.
     * Pass in headers as ['Authorization' => 'Bearer <token>'] or a getallheaders()-like array.
     */
    public function getUserFromHeadersController(array $headers): ?array
    {
        $token = null;

        // Normalize header keys for case-insensitive lookup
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
        return $this->auth->getUserByToken($token);
    }

    /**
     * Optional: revoke a single token.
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
     * Optional: revoke all tokens for a user.
     */
    public function revokeAllTokensForUserController(int $userId): void
    {
        $this->auth->revokeAllTokensForUser($userId);
    }
}
