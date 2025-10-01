<?php
require_once __DIR__ . '/../models/Category.php';

class ProductCategoryController {
    private $category;

    public function __construct($db) {
        $this->category = new ProductCategory($db);
    }

    // Add new category
    public function addCategoryController($request, $files = null) {
        $images = $files ? $files['image'] : null;
        return $this->category->addCategory($request, $images);
    }

    // Update existing category
    public function updateCategoryController($id, $request, $files = null) {
        $images = $files ? $files['image'] : null;
        return $this->category->updateCategory($id, $request, $images);
    }

    // Get all categories
    public function getAllCategoriesController() {
        return $this->category->getAllCategories();
    }


    // Optional: Delete category
    public function deleteCategoryController($id) {
        return $this->category->deleteCategory($id);
    }
}
