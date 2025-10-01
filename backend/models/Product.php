<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

use PDO;
use RuntimeException;

class ProductsController
{
     private PDO $conn;
    private string $table = 'products';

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

    private function slugify(string $text): string
    {
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/i', '-', $text);
        $text = trim($text, '-');
        return $text ?: 'item';
    }

    private function ensureUniqueSlug(string $slug, ?int $ignoreId = null): string
    {
        $base = $slug;
        $i = 1;
        while (true) {
            $sql = "SELECT id FROM {$this->table} WHERE slug = :slug" . ($ignoreId ? " AND id <> :id" : "");
            $stmt = $this->conn->prepare($sql);
            $stmt->bindValue(':slug', $slug);
            if ($ignoreId) $stmt->bindValue(':id', $ignoreId, PDO::PARAM_INT);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) break;
            $slug = $base . '-' . (++$i);
        }
        return $slug;
    }

    private function saveOneImage(string $field, bool $required = true): ?string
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
        return 'uploads/' . $name;
    }

    // Restructure $_FILES['additionalImages'] into flat list
    private function reArrayFiles(array $filePost): array
    {
        $fileAry  = [];
        $fileCount = is_array($filePost['name']) ? count(array_filter($filePost['name'])) : 0;
        $fileKeys  = array_keys($filePost);
        for ($i = 0; $i < $fileCount; $i++) {
            foreach ($fileKeys as $key) {
                $fileAry[$i][$key] = $filePost[$key][$i] ?? null;
            }
        }
        return $fileAry;
    }

    private function saveManyImages(string $field): array
    {
        if (!isset($_FILES[$field])) return [];
        $bucket = $_FILES[$field];
        if (!is_array($bucket['name'])) return [];

        $files = $this->reArrayFiles($bucket);
        $paths = [];

        foreach ($files as $f) {
            if (!$f['name'] || $f['error'] === UPLOAD_ERR_NO_FILE) continue;
            if ($f['error'] !== UPLOAD_ERR_OK) continue;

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
            if (!isset($allowed[$mime])) continue;
            if ($f['size'] > 5 * 1024 * 1024) continue;

            $base = $this->sanitizeBaseName($f['name']);
            $ext  = $allowed[$mime];
            $name = time() . '_' . $base . '.' . $ext;
            $dest = $this->uploadsDir() . $name;

            if (move_uploaded_file($f['tmp_name'], $dest)) {
                $paths[] = 'uploads/' . $name;
            }
        }
        return $paths;
    }

    private function parseJsonField(array $post, string $key)
    {
        if (!array_key_exists($key, $post)) return null;
        $val = $post[$key];
        if (is_array($val)) return $val;
        $trim = trim((string)$val);
        if ($trim === '') return null;
        if ($trim[0] === '{' || $trim[0] === '[') {
            $decoded = json_decode($trim, true);
            return $decoded === null ? $trim : $decoded;
        }
        if (strpos($trim, ',') !== false) {
            return array_values(array_filter(array_map('trim', explode(',', $trim)), fn($x) => $x !== ''));
        }
        return $trim;
    }

    private function jsonOrNull($val): ?string
    {
        if ($val === null || $val === '') return null;
        return json_encode($val, JSON_UNESCAPED_SLASHES);
    }

    // ----------------- ADD -----------------
    public function add(array $post): void
    {
        $title    = trim($post['title'] ?? '');
        $slugIn   = trim($post['slug'] ?? '');
        $discount = isset($post['discount']) ? (float)$post['discount'] : 0.0;
        $price    = isset($post['price']) ? (float)$post['price'] : 0.0;
        $rating   = isset($post['rating']) ? (float)$post['rating'] : 0.0;
        $reviews  = isset($post['reviews']) ? (int)$post['reviews'] : 0;

        if ($title === '' || $price <= 0) {
            $this->respond(['ok'=>false,'message'=>'Title and positive price are required'], 400);
        }

        $slug = $this->ensureUniqueSlug($slugIn !== '' ? $this->slugify($slugIn) : $this->slugify($title));

        try {
            $thumbnailPath = $this->saveOneImage('thumbnail', true);
            $galleryPaths  = $this->saveManyImages('additionalImages');
        } catch (RuntimeException $e) {
            $this->respond(['ok'=>false,'message'=>$e->getMessage()], 400);
        }

        // JSON fields
        $productCategory = $this->parseJsonField($post, 'category');
        $purpose         = $this->parseJsonField($post, 'purpose');
        $bead            = $this->parseJsonField($post, 'bead');
        $mukhi           = $this->parseJsonField($post, 'mukhi');
        $plating         = $this->parseJsonField($post, 'plating');
        $description     = $this->parseJsonField($post, 'description');

        // Save uploaded description images
        $descImagePathsByIndex = $this->saveIndexedImages('descriptionImages', __DIR__ . '/../../public/uploads/description');

        if (is_array($description)) {
            foreach ($description as $i => &$desc) {
                if (isset($descImagePathsByIndex[$i])) {
                    $desc['image'] = $descImagePathsByIndex[$i];
                } elseif (!empty($desc['image'])) {
                    // normalize plain filename to uploads/description
                    $desc['image'] = '/uploads/description/' . basename($desc['image']);
                } else {
                    $desc['image'] = null;
                }
            }
            unset($desc);
        }

        $stmt = $this->conn->prepare(
            "INSERT INTO {$this->table}
             (thumbnail, additionalImages, slug, title, discount, price, rating, reviews,
              productCategory, purpose, bead, mukhi, plating, description)
              VALUES
             (:thumbnail, :additionalImages, :slug, :title, :discount, :price, :rating, :reviews,
              :productCategory, :purpose, :bead, :mukhi, :plating, :description)"
        );
        $stmt->bindValue(':thumbnail', $thumbnailPath);
        $stmt->bindValue(':additionalImages', json_encode($galleryPaths, JSON_UNESCAPED_SLASHES));
        $stmt->bindValue(':slug', $slug);
        $stmt->bindValue(':title', $title);
        $stmt->bindValue(':discount', $discount);
        $stmt->bindValue(':price', $price);
        $stmt->bindValue(':rating', $rating);
        $stmt->bindValue(':reviews', $reviews);
        $stmt->bindValue(':productCategory', $this->jsonOrNull($productCategory));
        $stmt->bindValue(':purpose', $this->jsonOrNull($purpose));
        $stmt->bindValue(':bead', $this->jsonOrNull($bead));
        $stmt->bindValue(':mukhi', $this->jsonOrNull($mukhi));
        $stmt->bindValue(':plating', $this->jsonOrNull($plating));
        $stmt->bindValue(':description', $this->jsonOrNull($description));
        $stmt->execute();

        $id = (int)$this->conn->lastInsertId();
        $this->respond([
            'ok'=>true,
            'message'=>'Product added',
            'id'=>$id,
            'slug'=>$slug,
            'thumbnail'=>$thumbnailPath,
            'additionalImages'=>$galleryPaths
        ], 200);
    }

    // Save description images: returns [index => path]
    private function saveIndexedImages(string $fieldName, string $destDir): array
    {
        $result = [];
        if (!isset($_FILES[$fieldName])) return $result;

        if (!is_dir($destDir)) {
            mkdir($destDir, 0775, true);
        }

        $files = $this->normalizeFilesArray($_FILES[$fieldName]);

        foreach ($files as $i => $file) {
            if ($file['error'] === UPLOAD_ERR_NO_FILE || $file['name'] === '') continue;
            if ($file['error'] !== UPLOAD_ERR_OK) continue;

            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $base = pathinfo($file['name'], PATHINFO_FILENAME);
            $safeBase = preg_replace('/[^A-Za-z0-9_\-]/', '_', $base) ?: 'img';
            $unique = $safeBase . '_' . bin2hex(random_bytes(6)) . ($ext ? ".{$ext}" : '');
            $target = rtrim($destDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $unique;

            if (move_uploaded_file($file['tmp_name'], $target)) {
                $result[$i] = '/uploads/description/' . $unique;
            }
        }
        return $result;
    }

    private function normalizeFilesArray(array $filePost): array
    {
        $files = [];
        $keys = array_keys($filePost);
        $count = is_array($filePost['name'] ?? null) ? count($filePost['name']) : 0;

        for ($i = 0; $i < $count; $i++) {
            $files[$i] = [];
            foreach ($keys as $k) {
                $files[$i][$k] = $filePost[$k][$i] ?? null;
            }
        }
        return $files;
    }


    public function update(int $id, array $post): void
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table} WHERE id = :id");
        $stmt->bindValue(':id', $id);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $this->respond(['ok'=>false,'message'=>'Product not found'], 404);
        }

        $title    = isset($post['title']) ? trim($post['title']) : $row['title'];
        $discount = isset($post['discount']) ? (float)$post['discount'] : (float)$row['discount'];
        $price    = isset($post['price']) ? (float)$post['price'] : (float)$row['price'];
        $rating   = isset($post['rating']) ? (float)$post['rating'] : (float)$row['rating'];
        $reviews  = isset($post['reviews']) ? (int)$post['reviews'] : (int)$row['reviews'];

        $slugIn = isset($post['slug']) ? trim($post['slug']) : $row['slug'];
        $slug   = $this->ensureUniqueSlug($this->slugify($slugIn !== '' ? $slugIn : $title), $id);

        // Images: replace only if new uploads are present; otherwise keep old
        $thumbnail = $row['thumbnail'];
        if (isset($_FILES['thumbnail']) && $_FILES['thumbnail']['error'] !== UPLOAD_ERR_NO_FILE) {
            try {
                $maybe = $this->saveOneImage('thumbnail', false);
                if ($maybe) $thumbnail = $maybe;
            } catch (RuntimeException $e) {
                $this->respond(['ok'=>false,'message'=>$e->getMessage()], 400);
            }
        }

        $additional = $row['additionalImages'] ? json_decode($row['additionalImages'], true) : [];
        if (isset($_FILES['additionalImages']) && is_array($_FILES['additionalImages']['name'])) {
            // Replace gallery if new files provided
            $newGallery = $this->saveManyImages('additionalImages');
            if (!empty($newGallery)) $additional = $newGallery;
        }

        // JSON-ish fields (update only if provided)
        $pc   = array_key_exists('productCategory', $post) ? $this->parseJsonField($post, 'productCategory') : json_decode($row['productCategory'] ?? 'null', true);
        $purp = array_key_exists('purpose', $post)         ? $this->parseJsonField($post, 'purpose')         : json_decode($row['purpose'] ?? 'null', true);
        $bead = array_key_exists('bead', $post)            ? $this->parseJsonField($post, 'bead')            : json_decode($row['bead'] ?? 'null', true);
        $mukh = array_key_exists('mukhi', $post)           ? $this->parseJsonField($post, 'mukhi')           : json_decode($row['mukhi'] ?? 'null', true);
        $plat = array_key_exists('plating', $post)         ? $this->parseJsonField($post, 'plating')         : json_decode($row['plating'] ?? 'null', true);
        $desc = array_key_exists('description', $post)     ? $this->parseJsonField($post, 'description')     : json_decode($row['description'] ?? 'null', true);

        $upd = $this->conn->prepare(
            "UPDATE {$this->table}
             SET thumbnail = :thumbnail,
                 additionalImages = :additionalImages,
                 slug = :slug,
                 title = :title,
                 discount = :discount,
                 price = :price,
                 rating = :rating,
                 reviews = :reviews,
                 productCategory = :productCategory,
                 purpose = :purpose,
                 bead = :bead,
                 mukhi = :mukhi,
                 plating = :plating,
                 description = :description
             WHERE id = :id"
        );
        $upd->bindValue(':thumbnail', $thumbnail);
        $upd->bindValue(':additionalImages', json_encode($additional, JSON_UNESCAPED_SLASHES));
        $upd->bindValue(':slug', $slug);
        $upd->bindValue(':title', $title);
        $upd->bindValue(':discount', $discount);
        $upd->bindValue(':price', $price);
        $upd->bindValue(':rating', $rating);
        $upd->bindValue(':reviews', $reviews);
        $upd->bindValue(':productCategory', $this->jsonOrNull($pc));
        $upd->bindValue(':purpose', $this->jsonOrNull($purp));
        $upd->bindValue(':bead', $this->jsonOrNull($bead));
        $upd->bindValue(':mukhi', $this->jsonOrNull($mukh));
        $upd->bindValue(':plating', $this->jsonOrNull($plat));
        $upd->bindValue(':description', $this->jsonOrNull($desc));
        $upd->bindValue(':id', $id);
        $upd->execute();

        $this->respond(['ok'=>true,'message'=>'Product updated','id'=>$id,'slug'=>$slug,'thumbnail'=>$thumbnail,'additionalImages'=>$additional], 200);
    }

    public function delete(int $id): void
    {
        $stmt = $this->conn->prepare("DELETE FROM {$this->table} WHERE id = :id");
        $stmt->bindValue(':id', $id);
        $ok = $stmt->execute();
        $this->respond(['ok'=>$ok,'message'=>$ok ? 'Deleted' : 'Delete failed'], $ok ? 200 : 400);
    }

    public function getAll(): void
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table} ORDER BY id DESC");
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            foreach (['additionalImages','productCategory','purpose','bead','mukhi','plating','description'] as $j) {
                $r[$j] = $r[$j] !== null ? json_decode($r[$j], true) : null;
            }
        }
        $this->respond(['ok'=>true,'data'=>$rows], 200);
    }

    public function getById(int $id): void
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table} WHERE id = :id");
        $stmt->bindValue(':id', $id);
        $stmt->execute();
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$r) $this->respond(['ok'=>false,'message'=>'Not found'], 404);
        foreach (['additionalImages','productCategory','purpose','bead','mukhi','plating','description'] as $j) {
            $r[$j] = $r[$j] !== null ? json_decode($r[$j], true) : null;
        }
        $this->respond(['ok'=>true,'data'=>$r], 200);
    }
// public function getByCategory(string $category): void
// {
//     $stmt = $this->conn->prepare("SELECT * FROM {$this->table} WHERE productCategory LIKE :category");
//     $stmt->bindValue(':category', '%"'.$category.'"%'); // match JSON encoded values
//     $stmt->execute();
//     $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

//     if (!$rows) {
//         $this->respond(['ok' => false, 'message' => 'No products found for this category'], 404);
//     }

//     foreach ($rows as &$r) {
//         foreach (['additionalImages','productCategory','purpose','bead','mukhi','plating','description'] as $j) {
//             $r[$j] = $r[$j] !== null ? json_decode($r[$j], true) : null;
//         }
//     }

//     $this->respond(['ok' => true, 'data' => $rows], 200);
// }

public function getByCategory(string $category): void
{
    $stmt = $this->conn->prepare(
        "SELECT * FROM {$this->table} 
         WHERE JSON_CONTAINS(productCategory, :category_json, '$')"
    );

    // Encode as JSON object to match
    $category_json = json_encode(['category' => $category]);
    $stmt->bindValue(':category_json', $category_json);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$rows) {
        $this->respond(['ok' => false, 'message' => 'No products found for this category'], 404);
    }

    foreach ($rows as &$r) {
        foreach (['additionalImages','productCategory','purpose','bead','mukhi','plating','description'] as $j) {
            $r[$j] = $r[$j] !== null ? json_decode($r[$j], true) : null;
        }
    }

    $this->respond(['ok' => true, 'data' => $rows], 200);
}

    public function getBySlug(string $slug): void
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table} WHERE slug = :slug");
        $stmt->bindValue(':slug', $slug);
        $stmt->execute();
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$r) $this->respond(['ok'=>false,'message'=>'Not found'], 404);
        foreach (['additionalImages','productCategory','purpose','bead','mukhi','plating','description'] as $j) {
            $r[$j] = $r[$j] !== null ? json_decode($r[$j], true) : null;
        }
        $this->respond(['ok'=>true,'data'=>$r], 200);
    }

    public function getAllSlugs(): void {
    $stmt = $this->conn->query("SELECT slug FROM {$this->table}");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $this->respond(['ok' => true, 'data' => $rows], 200);
}
}
