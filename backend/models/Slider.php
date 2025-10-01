<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

use PDO;
use RuntimeException;

class SlidersController
{
    private PDO $conn;
    private string $table = 'sliders';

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
        // Store under project/uploads/sliders/
        $dir = dirname(__DIR__) . '/uploads/sliders/';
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

    private function saveOneImage(string $field = 'image', bool $required = true): ?string
    {
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
            if ($required) throw new RuntimeException("Missing required image: {$field}");
            return null;
        }

        $f = $_FILES[$field];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Upload error code: ' . $f['error']);
        }
        if (!is_uploaded_file($f['tmp_name'])) {
            throw new RuntimeException('Not a valid uploaded file');
        }

        // MIME validation via fileinfo
        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            'image/avif' => 'avif',
        ];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = $finfo ? finfo_file($finfo, $f['tmp_name']) : null;
        if ($finfo) finfo_close($finfo);

        if (!isset($allowed[$mime])) {
            throw new RuntimeException('Invalid image type: ' . ($mime ?? 'unknown'));
        }
        if ($f['size'] > 5 * 1024 * 1024) {
            throw new RuntimeException('Image too large');
        }

        $base = $this->sanitizeBaseName($f['name']);
        $ext  = $allowed[$mime];
        $name = time() . '_' . $base . '.' . $ext;
        $dest = $this->uploadsDir() . $name;

        if (!move_uploaded_file($f['tmp_name'], $dest)) {
            throw new RuntimeException('Failed to move uploaded image to ' . $dest);
        }
        // Return web-servable relative path without leading slash, consistent with products
        return 'uploads/sliders/' . $name;
    }

    // ---------- CRUD ----------
    // add: image required, title/description/btn optional
    public function add(array $post): void
    {
        $title = isset($post['title']) ? trim((string)$post['title']) : null;
        $desc  = isset($post['description']) ? trim((string)$post['description']) : null;
        $btn   = isset($post['btn']) ? trim((string)$post['btn']) : null;

        try {
            $imagePath = $this->saveOneImage('image', true);
        } catch (RuntimeException $e) {
            $this->respond(['ok'=>false,'message'=>$e->getMessage()], 400);
        }

        $sql = "INSERT INTO {$this->table} (image, title, description, btn)
                VALUES (:image, :title, :description, :btn)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':image', $imagePath);
        $stmt->bindValue(':title', $title);
        $stmt->bindValue(':description', $desc);
        $stmt->bindValue(':btn', $btn);
        $stmt->execute();

        $id = (int)$this->conn->lastInsertId();
        $this->respond([
            'ok'=>true,
            'message'=>'Slider added',
            'id'=>$id,
            'image'=>$imagePath,
            'title'=>$title,
            'description'=>$desc,
            'btn'=>$btn
        ], 200);
    }

    public function getAll(): void
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table} ORDER BY id DESC");
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $this->respond(['ok'=>true,'data'=>$rows], 200);
    }

    // update: partial update of one or more fields, image optional replacement
    public function update(int $id, array $post): void
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table} WHERE id = :id");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $this->respond(['ok'=>false,'message'=>'Slider not found'], 404);
        }

        $title = array_key_exists('title', $post) ? trim((string)$post['title']) : $row['title'];
        $desc  = array_key_exists('description', $post) ? trim((string)$post['description']) : $row['description'];
        $btn   = array_key_exists('btn', $post) ? trim((string)$post['btn']) : $row['btn'];

        $image = $row['image'];
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            try {
                $maybe = $this->saveOneImage('image', false);
                if ($maybe) $image = $maybe;
            } catch (RuntimeException $e) {
                $this->respond(['ok'=>false,'message'=>$e->getMessage()], 400);
            }
        }

        $upd = $this->conn->prepare(
            "UPDATE {$this->table}
             SET image = :image,
                 title = :title,
                 description = :description,
                 btn = :btn
             WHERE id = :id"
        );
        $upd->bindValue(':image', $image);
        $upd->bindValue(':title', $title);
        $upd->bindValue(':description', $desc);
        $upd->bindValue(':btn', $btn);
        $upd->bindValue(':id', $id, PDO::PARAM_INT);
        $upd->execute();

        $this->respond([
            'ok'=>true,
            'message'=>'Slider updated',
            'id'=>$id,
            'image'=>$image,
            'title'=>$title,
            'description'=>$desc,
            'btn'=>$btn
        ], 200);
    }

    public function delete(int $id): void
    {
        $stmt = $this->conn->prepare("DELETE FROM {$this->table} WHERE id = :id");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $ok = $stmt->execute();
        $this->respond(['ok'=>$ok,'message'=>$ok ? 'Deleted' : 'Delete failed'], $ok ? 200 : 400);
    }
}
