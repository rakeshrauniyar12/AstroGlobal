<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

// use PDO;
// use RuntimeException;

class ProductCategory
{
    private PDO $conn;
    private string $productTable  = 'products';
    private string $categoryTable = 'product_category';

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
        $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    private function uploadsDir(): string
    {
        // Always BACKEND/uploads relative to this file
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

    // Read directly from $_FILES to avoid call-site mismatch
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

        // Double-check right before moving
        if (!is_uploaded_file($f['tmp_name'])) {
            throw new RuntimeException('Upload tmp no longer valid');
        }
        if (!move_uploaded_file($f['tmp_name'], $destAbs)) {
            throw new RuntimeException('Failed to move uploaded image to ' . $destAbs);
        }

        // Store relative path in DB
        return 'uploads/' . $name;
    }

    public function addCategory(array $post, array $files): array
    {
        // PHP has the truth; files param may be empty in some call paths
        // error_log('FILES=' . json_encode($_FILES));

        $category    = trim($post['category'] ?? '');
        $subcategory = trim($post['subcategory'] ?? '');

        try {
            $imagePath = $this->saveUploadedImage('image', true);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        $stmt = $this->conn->prepare(
            "INSERT INTO {$this->categoryTable} (category, subcategory, image)
             VALUES (:category, :subcategory, :image)"
        );
        $stmt->bindValue(':category', $category);
        $stmt->bindValue(':subcategory', $subcategory !== '' ? $subcategory : null);
        $stmt->bindValue(':image', $imagePath);
        $stmt->execute();

        // return ['ok' => true, 'message' => 'Category added successfully', 'image' => $imagePath];
        $result = ['ok' => true, 'message' => 'Category added successfully', 'image' => $imagePath];

// ensure JSON response only
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($result['ok'] ? 200 : 400);
}
if (ob_get_length()) { ob_clean(); }

echo json_encode($result, JSON_UNESCAPED_SLASHES);
exit;
    }

    public function updateCategory(int $id, array $data, array $files): array
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->categoryTable} WHERE id = :id");
        $stmt->bindValue(':id', $id);
        $stmt->execute();
        $category = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$category) {
            return ['ok' => false, 'message' => 'Category not found'];
        }

        $newCategory    = isset($data['category']) ? trim($data['category']) : $category['category'];
        $newSubcategory = isset($data['subcategory']) ? trim($data['subcategory']) : $category['subcategory'];
        $imagePath      = $category['image'];

        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            try {
                $imagePath = $this->saveUploadedImage('image', false) ?? $imagePath;
            } catch (RuntimeException $e) {
                return ['ok' => false, 'message' => $e->getMessage()];
            }
        }

        $stmtProducts = $this->conn->prepare(
            "UPDATE {$this->productTable}
             SET category = :newCategory
             WHERE category = :oldCategory"
        );
        $stmtProducts->bindValue(':newCategory', $newCategory);
        $stmtProducts->bindValue(':oldCategory', $category['category']);
        $stmtProducts->execute();

        $stmtUpdate = $this->conn->prepare(
            "UPDATE {$this->categoryTable}
             SET category = :category, subcategory = :subcategory, image = :image
             WHERE id = :id"
        );
        $stmtUpdate->bindValue(':category', $newCategory);
        $stmtUpdate->bindValue(':subcategory', $newSubcategory);
        $stmtUpdate->bindValue(':image', $imagePath);
        $stmtUpdate->bindValue(':id', $id);
        $stmtUpdate->execute();

        return ['ok' => true, 'message' => 'Category updated successfully', 'image' => $imagePath];
    }

    public function getAllCategories(): array
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->categoryTable}");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function deleteCategory(int $id): bool
    {
        $stmt = $this->conn->prepare("DELETE FROM {$this->categoryTable} WHERE id = :id");
        $stmt->bindValue(':id', $id);
        return $stmt->execute();
    }
}
