<?php
declare(strict_types=1);

use PDO;
use RuntimeException;

class AdminAuth
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        // Recommended error mode for catching DB issues
        $this->pdo = $pdo;
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    // Registers an admin and returns ['admin_id' => int, 'token' => string, 'expires_at' => string]
    public function register(string $firstName, string $lastName, string $email, string $password): array
    {
        // Hash password with bcrypt/DEFAULT
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $this->pdo->beginTransaction();
        try {
            // Ensure email uniqueness at application level (DB has UNIQUE too)
            $stmt = $this->pdo->prepare('SELECT id FROM admin WHERE email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetchColumn()) {
                throw new RuntimeException('Email already registered');
            }

            // Insert admin
            $stmt = $this->pdo->prepare(
                'INSERT INTO admin (firstName, lastName, email, password) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$firstName, $lastName, $email, $hash]);
            $adminId = (int)$this->pdo->lastInsertId();

            // Issue token (64 hex chars) valid for 7 days
            $token = bin2hex(random_bytes(32));
            $expiresAt = (new DateTimeImmutable('+7 days'))->format('Y-m-d H:i:s');

            $stmt = $this->pdo->prepare(
                'INSERT INTO admin_tokens (admin_id, token, expires_at) VALUES (?, ?, ?)'
            );
            $stmt->execute([$adminId, $token, $expiresAt]);

            $this->pdo->commit();
            return ['admin_id' => $adminId, 'token' => $token, 'expires_at' => $expiresAt];
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    // Logs in by email/password and returns a fresh token on success
    public function loginByEmailAndPassword(string $email, string $password): array
    {
        // Fetch admin by email
        $stmt = $this->pdo->prepare('SELECT id, firstName, lastName, email, password FROM admin WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || !password_verify($password, $row['password'])) {
            throw new RuntimeException('Invalid credentials');
        }

        // Issue a new token (optionally revoke old ones if desired)
        $token = bin2hex(random_bytes(32));
        $expiresAt = (new DateTimeImmutable('+7 days'))->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare(
            'INSERT INTO admin_tokens (admin_id, token, expires_at) VALUES (?, ?, ?)'
        );
        $stmt->execute([(int)$row['id'], $token, $expiresAt]);

        return [
            'admin_id'   => (int)$row['id'],
            'token'      => $token,
            'expires_at' => $expiresAt,
            'firstName'  => $row['firstName'],
            'lastName'   => $row['lastName'],
            'email'      => $row['email']
        ];
    }

    // Returns admin data for a valid, unexpired token (or null if not found/expired)
    public function getAdminByToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.firstName, a.lastName, a.email
             FROM admin_tokens t
             JOIN admin a ON a.id = t.admin_id
             WHERE t.token = ? AND t.expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([$token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    // Optional: revoke a single token explicitly
    public function revokeToken(string $token): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM admin_tokens WHERE token = ?');
        $stmt->execute([$token]);
    }

    // Optional: revoke all tokens for an admin
    public function revokeAllTokensForAdmin(int $adminId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM admin_tokens WHERE admin_id = ?');
        $stmt->execute([$adminId]);
    }
}
