<?php
require "db.php";
header("Content-Type: application/json");
echo json_encode(["tables" => $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN)]);