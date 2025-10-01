<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

use PDO;
use RuntimeException;

class PurposeController
{
    private PDO $conn;
    private string $table = 'purpose';

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
        $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    // ---------- Utilities ----------
    private function respond(array $data, int $status = 200): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code($status);
        }
        if (ob_get_length()) { ob_clean(); }
        echo json_encode($data, JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function uploadsDir(): string
    {
        $dir = dirname(__DIR__) . '/uploads/';
        if (!is_dir($dir)) {
            if (!mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException('Failed to create uploads directory: ' . $dir);
            }
        }
        if (!is_writable($dir)) {
            throw new RuntimeException('Uploads directory is not writable: ' . $dir);
        }
        return $dir;
    }

    private function sanitizeBaseName(string $original): string
    {
        $base = pathinfo($original, PATHINFO_FILENAME);
        $base = preg_replace('/[^A-Za-z0-9_\-]/', '_', $base) ?: 'img';
        return $base;
    }

    private function saveUploadedImage(string $field = 'image', bool $required = true): ?string
    {
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
            if ($required) {
                throw new RuntimeException('No image received (UPLOAD_ERR_NO_FILE)');
            }
            return null;
        }

        $f = $_FILES[$field];

        if ($f['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Upload error code: ' . $f['error']);
        }
        if (!is_uploaded_file($f['tmp_name'])) {
            throw new RuntimeException('Not a valid uploaded file');
        }

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            'image/avif' => 'avif',
        ];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = $finfo ? finfo_file($finfo, $f['tmp_name']) : null;
        if ($finfo) { finfo_close($finfo); }
        if (!isset($allowed[$mime])) {
            throw new RuntimeException('Invalid image type: ' . ($mime ?? 'unknown'));
        }
        if ($f['size'] > 5 * 1024 * 1024) {
            throw new RuntimeException('Image too large');
        }

        $base = $this->sanitizeBaseName($f['name']);
        $ext  = $allowed[$mime];
        $name = time() . '_' . $base . '.' . $ext;

        $destAbs = $this->uploadsDir() . $name;

        // Final safety check and move
        if (!is_uploaded_file($f['tmp_name'])) {
            throw new RuntimeException('Upload tmp no longer valid');
        }
        if (!move_uploaded_file($f['tmp_name'], $destAbs)) {
            throw new RuntimeException('Failed to move uploaded image to ' . $destAbs);
        }

        return 'uploads/' . $name; // relative path stored in DB
    }

    // ---------- CRUD ----------
    public function add(array $post): void
    {
        $title = trim($post['title'] ?? '');

        try {
            $imagePath = $this->saveUploadedImage('image', true);
        } catch (RuntimeException $e) {
            $this->respond(['ok' => false, 'message' => $e->getMessage()], 400);
        }

        $stmt = $this->conn->prepare(
            "INSERT INTO {$this->table} (title, image) VALUES (:title, :image)"
        );
        $stmt->bindValue(':title', $title);
        $stmt->bindValue(':image', $imagePath);
        $stmt->execute();

        $this->respond(['ok' => true, 'message' => 'Purpose added', 'image' => $imagePath], 200);
    }

    public function update(int $id, array $post): void
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table} WHERE id = :id");
        $stmt->bindValue(':id', $id);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $this->respond(['ok' => false, 'message' => 'Purpose not found'], 404);
        }

        $newTitle = isset($post['title']) ? trim($post['title']) : $row['title'];
        $newImage = $row['image'];

        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            try {
                $maybe = $this->saveUploadedImage('image', false);
                if ($maybe !== null) $newImage = $maybe;
            } catch (RuntimeException $e) {
                $this->respond(['ok' => false, 'message' => $e->getMessage()], 400);
            }
        }

        $upd = $this->conn->prepare(
            "UPDATE {$this->table} SET title = :title, image = :image WHERE id = :id"
        );
        $upd->bindValue(':title', $newTitle);
        $upd->bindValue(':image', $newImage);
        $upd->bindValue(':id', $id);
        $upd->execute();

        $this->respond(['ok' => true, 'message' => 'Purpose updated', 'image' => $newImage], 200);
    }

    public function all(): void
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table} ORDER BY id DESC");
        $stmt->execute();
        $this->respond($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function delete(int $id): void
    {
        $stmt = $this->conn->prepare("DELETE FROM {$this->table} WHERE id = :id");
        $stmt->bindValue(':id', $id);
        $stmt->execute();
        $this->respond(['ok' => true, 'message' => 'Purpose deleted'], 200);
    }
}
