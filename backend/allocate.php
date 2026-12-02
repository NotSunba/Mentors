<?php
// POST {student_id, mentor_id, reason} (admin only): admin-assisted allocation for a student with no mentor (FR6).
require "db.php";
require "auth.php";
require "audit.php";
require "notify.php";
$me = require_login(["admin"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);
$in = json_decode(file_get_contents("php://input"), true) ?? [];
$studentId = (int)($in["student_id"] ?? 0);
$mentorId  = (int)($in["mentor_id"] ?? 0);
$reason    = trim($in["reason"] ?? "");
if (mb_strlen($reason) < 5) json_out(["error" => "Give a short reason for the allocation."], 400);

$s = $pdo->prepare("SELECT name FROM users WHERE id = ? AND role = 'student'");
$s->execute([$studentId]);
$studentName = $s->fetchColumn();
$m = $pdo->prepare("SELECT name FROM users WHERE id = ? AND role = 'teacher'");
$m->execute([$mentorId]);
$mentorName = $m->fetchColumn();
if (!$studentName || !$mentorName) json_out(["error" => "Student or mentor not found."], 404);

$has = $pdo->prepare("SELECT COUNT(*) FROM allocations WHERE student_id = ? AND status = 'Active'");
$has->execute([$studentId]);
if ((int)$has->fetchColumn() > 0) json_out(["error" => "This student already has a mentor. Use Reassign instead."], 409);

$pdo->beginTransaction();
try {
  $pdo->prepare("INSERT INTO allocations (student_id, mentor_id, allocated_by) VALUES (?, ?, ?)")->execute([$studentId, $mentorId, $me["id"]]);
  // If the student had applied to this mentor, mark that application accepted too.
  $pdo->prepare("UPDATE applications SET status = 'Accepted', decided_at = NOW() WHERE student_id = ? AND mentor_id = ? AND status IN ('Pending','Waitlisted')")->execute([$studentId, $mentorId]);
  audit_log($pdo, $me["id"], "Mentor allocated by admin", "student_id=$studentId mentor_id=$mentorId. Reason: $reason");
  notify($pdo, $studentId, "An administrator matched you with $mentorName. You can now book sessions.");
  notify($pdo, $mentorId, "An administrator matched $studentName to you as a mentee.");
  $pdo->commit();
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  json_out(["error" => "Something went wrong. Please try again."], 500);
}
json_out(["ok" => true], 201);