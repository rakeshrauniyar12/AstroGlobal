<?php
require_once __DIR__ . "/config/db.php";

$database = new Database();
$db = $database->getConnection();

echo "✅ Database and tables initialized!";
