<?php
// Connects PHP to your MySQL database
$pdo = new PDO(
  "mysql:host=localhost;dbname=mentorship_portal;charset=utf8mb4",
  "root",   // XAMPP default username
  "",       // XAMPP default password is empty
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);