<?php
// GET: your profile. POST {subjects, bio, availability}: update it (FR3).
require "db.php";
require "auth.php";
require "audit.php";
$me = require_login();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $in = json_decode(file_get_contents("php://input"), true) ?? [];
  $subjects = mb_substr(trim($in["subjects"] ?? ""), 0, 255);
  $bio = mb_substr(trim($in["bio"] ?? ""), 0, 1000);
  $avail = mb_substr(trim($in["availability"] ?? ""), 0, 255);
  $pdo->prepare("UPDATE users SET subjects = ?, bio = ?, availability = ? WHERE id = ?")
      ->execute([$subjects, $bio, $avail, $me["id"]]);
  audit_log($pdo, $me["id"], "Profile updated");
}

$q = $pdo->prepare("SELECT name, email, role, subjects, bio, availability FROM users WHERE id = ?");
$q->execute([$me["id"]]);
json_out($q->fetch(PDO::FETCH_ASSOC));