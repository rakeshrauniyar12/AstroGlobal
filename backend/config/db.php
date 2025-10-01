<?php
class Database {
    private $host = "localhost";
    private $db_name = "astrologydb";
    private $username = "root";
    private $password = "12345";

    public $conn;

    public function getConnection() {
        $this->conn = null;

        try {
            // First connect without selecting DB
            $this->conn = new PDO("mysql:host=" . $this->host, $this->username, $this->password);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            // Create DB if not exists
            $this->conn->exec("CREATE DATABASE IF NOT EXISTS " . $this->db_name . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            // Select DB
            $this->conn->exec("USE " . $this->db_name);

            // Auto-create tables
            $this->initializeTables();

        } catch (PDOException $exception) {
            echo "Database error: " . $exception->getMessage();
        }

        return $this->conn;
    }

    private function initializeTables() {
        try {
            // ---------------- SLIDERS ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS sliders (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    image VARCHAR(255),
                    title VARCHAR(255),
                    description TEXT,
                    btn VARCHAR(255)
                )
            ");

            // ---------------- PRODUCT CATEGORY ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS product_category (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    category VARCHAR(255) NOT NULL,
                    subcategory VARCHAR(255) DEFAULT NULL,
                    image VARCHAR(255)
                )
            ");

            // ---------------- PRODUCTS ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS products (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    thumbnail VARCHAR(255),
                    additionalImages JSON,
                    slug VARCHAR(255) UNIQUE,
                    title VARCHAR(255) NOT NULL,
                    discount DECIMAL(10,2) DEFAULT 0,
                    price DECIMAL(10,2) NOT NULL,
                    rating FLOAT DEFAULT 0,
                    reviews INT DEFAULT 0,
                    productCategory JSON,
                    purpose JSON,
                    bead JSON,
                    mukhi JSON,
                    plating JSON,
                    description JSON
                )
            ");

            // ---------------- PURPOSE ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS purpose (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    title VARCHAR(255),
                    image VARCHAR(255)
                )
            ");

            // ---------------- BEAD ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS bead (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    title VARCHAR(255),
                    image VARCHAR(255)
                )
            ");

            // ---------------- MUKHI ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS mukhi (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    title VARCHAR(255),
                    image VARCHAR(255)
                )
            ");

            // ---------------- PLATING ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS plating (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    title VARCHAR(255),
                    image VARCHAR(255)
                )
            ");

            // ---------------- TESTIMONIAL ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS testimonial (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    image VARCHAR(255),
                    name VARCHAR(255),
                    title VARCHAR(255),
                    ratings FLOAT,
                    description TEXT
                )
            ");

            // ---------------- USER ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS users (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    firstName VARCHAR(255),
                    lastName VARCHAR(255),
                    email VARCHAR(255) UNIQUE,
                    phoneNumber VARCHAR(20),
                    password VARCHAR(255)
                )
            ");
  $this->conn->exec("
                CREATE TABLE IF NOT EXISTS admin (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    firstName VARCHAR(255),
                    lastName VARCHAR(255),
                    email VARCHAR(255) UNIQUE,
                    password VARCHAR(255)
                )
            ");
          $this->conn->exec("
    CREATE TABLE IF NOT EXISTS user_tokens (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        token CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_token (token)
    )
");
          $this->conn->exec("
    CREATE TABLE IF NOT EXISTS admin_tokens (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        admin_id INT UNSIGNED NOT NULL,
        token CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_token (token)
    )
");

            // ---------------- ADDRESS ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS address (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT,
                    landmark VARCHAR(255),
                    street VARCHAR(255),
                    city VARCHAR(255),
                    pincode VARCHAR(20),
                    state VARCHAR(255),
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                )
            ");

            // ---------------- ORDERS ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS orders (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT,
                    status VARCHAR(50),
                    paymentStatus VARCHAR(50),
                    paymentType VARCHAR(50),
                    transactionId VARCHAR(255),
                    coupon VARCHAR(255),
                    discountPrice DECIMAL(10,2),
                    totalPrice DECIMAL(10,2),
                    createdAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                )
            ");

            // ---------------- ORDER ITEMS ----------------
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS order_items (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    order_id INT,
                    productId INT,
                    image VARCHAR(255),
                    title VARCHAR(255),
                    mrp DECIMAL(10,2),
                    quantity INT,
                    rating FLOAT,
                    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
                )
            ");

        } catch (PDOException $e) {
            echo "Table creation error: " . $e->getMessage();
        }
    }
}
