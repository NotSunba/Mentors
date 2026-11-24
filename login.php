<?php
// POST email + password (as JSON). Replies with the user's name and role if correct. (FR1, FR2)
require "db.php";
require "auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);

$in = json_decode(file_get_contents("php://input"), true) ?? [];
$email = trim($in["email"] ?? "");
$password = $in["password"] ?? "";
if ($email === "" || $password === "") json_out(["error" => "Enter your email and password."], 400);

// The ? is a placeholder: it stops people from sneaking SQL into the form (SQL injection).
$stmt = $pdo->prepare("SELECT id, name, role, password_hash FROM users WHERE email = ?");
$stmt->execute([$email]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// password_verify compares the typed password with the stored hash. We never store the real password (NFR3).
// The same message is used for "no such email" and "wrong password" so attackers learn nothing.
if (!$user || !$user["password_hash"] || !password_verify($password, $user["password_hash"])) {
  json_out(["error" => "Email or password is incorrect."], 401);
}

session_regenerate_id(true);
$_SESSION["user"] = ["id" => (int)$user["id"], "name" => $user["name"], "role" => $user["role"]];

$pdo->prepare("INSERT INTO audit_log (user_id, action) VALUES (?, 'Signed in')")->execute([$user["id"]]);
json_out($_SESSION["user"]);