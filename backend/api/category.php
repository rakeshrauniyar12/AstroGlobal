<?php

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
if ($_SERVER['REQUEST_METHOD'] == "OPTIONS") {
    http_response_code(200);
    exit;
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../controllers/categoryController.php';
$db = (new Database())->getConnection();
$categoryController = new ProductCategoryController($db);

$method = $_SERVER['REQUEST_METHOD'];
$path = $_GET['path'] ?? '';

if ($method === "POST" && $path === "add-category") {
    // Add new category
    echo json_encode($categoryController->addCategoryController($_POST, $_FILES));
}
elseif ($method === "PUT" && $path === "update-category") {
    // Update existing category
    parse_str(file_get_contents("php://input"), $_PUT);
    echo json_encode($categoryController->updateCategoryController($_PUT['id'], $_PUT, $_FILES));
}
elseif ($method === "DELETE" && $path === "delete-category") {
    // Delete category
    parse_str(file_get_contents("php://input"), $_DELETE);
    echo json_encode($categoryController->deleteCategoryController($_DELETE['id']));
}
elseif ($method === "GET" && $path === "get-category") {
    // Get single category by ID
    $id = $_GET['id'] ?? null;
    if ($id) {
        echo json_encode($categoryController->getCategoryByIdController($id));
    } else {
        // Get all categories if no ID provided
        echo json_encode($categoryController->getAllCategoriesController());
    }
}
else {
    echo json_encode(["message" => "Invalid route"]);
}
