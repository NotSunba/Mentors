<?php
// POST {name, email, role, password} (ADMIN ONLY): creates a student or teacher account (FR1).
// Nobody can sign themselves up. The administrator registers every student and mentor.
require "db.php";
require "auth.php";
require "audit.php";

const SCHOOL_DOMAIN = "@strathmore.edu";
$me = require_login(["admin"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);
$in = json_decode(file_get_contents("php://input"), true) ?? [];
$name  = trim($in["name"] ?? "");
$email = strtolower(trim($in["email"] ?? ""));
$pw    = $in["password"] ?? "";
$role  = $in["role"] ?? "";

if (!in_array($role, ["student", "teacher"], true)) json_out(["error" => "Choose student or mentor."], 400);
if (mb_strlen($name) < 2) json_out(["error" => "Enter the full name."], 400);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, SCHOOL_DOMAIN)) {
  json_out(["error" => "Use a Strathmore email address (ending in " . SCHOOL_DOMAIN . ")."], 400);
}
if (strlen($pw) < 8) json_out(["error" => "The temporary password must be at least 8 characters."], 400);

try {
  $pdo->prepare("INSERT INTO users (name, email, role, password_hash) VALUES (?, ?, ?, ?)")
      ->execute([$name, $email, $role, password_hash($pw, PASSWORD_DEFAULT)]);
  $id = (int)$pdo->lastInsertId();
} catch (PDOException $e) {
  if ($e->getCode() === "23000") json_out(["error" => "An account with this email already exists."], 409);
  throw $e;
}
audit_log($pdo, $me["id"], "User account created", "email=$email role=$role");
json_out(["id" => $id, "name" => $name, "role" => $role], 201);