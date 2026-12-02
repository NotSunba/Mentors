<?php
// Connects PHP to your MySQL database
if (!headers_sent()) {
  header("Content-Type: application/json");
}
try {
  $pdo = new PDO(
    "mysql:host=127.0.0.1;dbname=mentorship_portal;charset=utf8mb4",
    "root",   // XAMPP default username
    "",       // XAMPP default password is empty
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
  );
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(["error" => "Database connection failed. Check backend/db.php settings and ensure MySQL is running with the mentorship_portal database."]);
  exit;
}