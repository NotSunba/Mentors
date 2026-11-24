<?php
// POST {mentor_id, statement}: a student applies to a mentor (FR4).
require "db.php";
require "auth.php";
require "audit.php";
$me = require_login(["student"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);
$in = json_decode(file_get_contents("php://input"), true) ?? [];
$mentorId = (int)($in["mentor_id"] ?? 0);
$statement = trim($in["statement"] ?? "");

if (mb_strlen($statement) < 10) json_out(["error" => "Add a short reason (at least 10 characters)."], 400);

// The mentor must exist and really be a teacher.
$chk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher'");
$chk->execute([$mentorId]);
if (!$chk->fetch()) json_out(["error" => "Mentor not found."], 404);

try {
  $pdo->prepare("INSERT INTO applications (student_id, mentor_id, statement) VALUES (?, ?, ?)")
      ->execute([$me["id"], $mentorId, $statement]);
  $newId = (int)$pdo->lastInsertId();
} catch (PDOException $e) {
  // The UNIQUE rule in the database (one application per student per mentor) rejected it.
  if ($e->getCode() === "23000") json_out(["error" => "You’ve already applied to this mentor."], 409);
  throw $e;
}

audit_log($pdo, $me["id"], "Application sent", "mentor_id=$mentorId");
json_out(["id" => $newId, "status" => "Pending"], 201);