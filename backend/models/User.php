<?php
class UserAuth
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        // Recommended error mode for catching DB issues
        $this->pdo = $pdo;
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    // Registers a user and returns an array with user_id and a fresh token
    public function register(string $firstName, string $lastName, string $email, string $phoneNumber, string $password): array
    {
        // Hash password with bcrypt
        $hash = password_hash($password, PASSWORD_BCRYPT);

        $this->pdo->beginTransaction();
        try {
            // Ensure email uniqueness at application level (DB has UNIQUE too)
            $stmt = $this->pdo->prepare('SELECT id FROM users WHERE email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetchColumn()) {
                throw new RuntimeException('Email already registered');
            }

            // Insert user
            $stmt = $this->pdo->prepare(
                'INSERT INTO users (firstName, lastName, email, phoneNumber, password)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$firstName, $lastName, $email, $phoneNumber, $hash]);
            $userId = (int)$this->pdo->lastInsertId();

            // Issue token
            $token = bin2hex(random_bytes(32)); // 64 chars
            $expiresAt = (new DateTimeImmutable('+7 days'))->format('Y-m-d H:i:s');

            $stmt = $this->pdo->prepare(
                'INSERT INTO user_tokens (user_id, token, expires_at) VALUES (?, ?, ?)'
            );
            $stmt->execute([$userId, $token, $expiresAt]);

            $this->pdo->commit();
            return ['user_id' => $userId, 'token' => $token];
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    // Logs in by email/password and returns a fresh token on success
    public function loginByEmailPassword(string $email, string $password): array
    {
        // Fetch user by email
        $stmt = $this->pdo->prepare('SELECT id, password FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, $user['password'])) {
            throw new RuntimeException('Invalid credentials');
        }

        // Issue a new token (optionally revoke old ones if desired)
        $token = bin2hex(random_bytes(32));
        $expiresAt = (new DateTimeImmutable('+7 days'))->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare(
            'INSERT INTO user_tokens (user_id, token, expires_at) VALUES (?, ?, ?)'
        );
        $stmt->execute([(int)$user['id'], $token, $expiresAt]);

        return ['user_id' => (int)$user['id'], 'token' => $token, 'expires_at' => $expiresAt];
    }

    // Returns user data for a valid, unexpired token (or null if not found/expired)
    public function getUserByToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.firstName, u.lastName, u.email, u.phoneNumber
             FROM user_tokens t
             JOIN users u ON u.id = t.user_id
             WHERE t.token = ? AND t.expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([$token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    // Optional: revoke a token explicitly
    public function revokeToken(string $token): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM user_tokens WHERE token = ?');
        $stmt->execute([$token]);
    }

    // Optional: revoke all tokens for a user
    public function revokeAllTokensForUser(int $userId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM user_tokens WHERE user_id = ?');
        $stmt->execute([$userId]);
    }
}
