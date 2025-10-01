<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/Product.php'; // model class that implements add/update/etc.

use PDO;

class ProductsApiController
{
    private ProductsController $products;

    public function __construct(PDO $db)
    {
        // The model class name below should match your Products model file
        // If your model class is named Products instead of ProductsController, adjust accordingly.
        $this->products = new ProductsController($db);
    }

    // Create product
    // Expects:
    //  - fields in $request (title, price, slug?, discount, rating, reviews, productCategory, purpose, bead, mukhi, plating, description)
    //  - files in $files with keys:
    //      thumbnail => single File
    //      additionalImages => array (input name="additionalImages[]")
    public function addProductController(array $request, ?array $files = null)
    {
        $thumbnail        = $files['thumbnail']         ?? null;   // single
        $additionalImages = $files['additionalImages']  ?? null;   // multiple array
        // Delegate to model; model should read these and call move_uploaded_file appropriately
        return $this->products->add($request, $thumbnail, $additionalImages);
    }

    // Update product (by id)
    // Same file shape as add; pass only what is provided to replace thumbnail/gallery
    public function updateProductController(int $id, array $request, ?array $files = null)
    {
        $thumbnail        = $files['thumbnail']         ?? null;
        $additionalImages = $files['additionalImages']  ?? null;
        return $this->products->update($id, $request, $thumbnail, $additionalImages);
    }

    // Delete product
    public function deleteProductController(int $id)
    {
        return $this->products->delete($id);
    }

    // Get all products
    public function getAllProductsController()
    {
        return $this->products->getAll();
    }

    // Get by ID
    public function getProductByIdController(int $id)
    {
        return $this->products->getById($id);
    }
 public function getProductByCategoryController(string $category)
    {
        return $this->products->getByCategory($category);
    }
    // Get by slug
    public function getProductBySlugController(string $slug)
    {
        return $this->products->getBySlug($slug);
    }

     public function getProductAllSlugController()
    {
        return $this->products->getAllSlugs();
    }
}
