<?php
// POST {allocation_id, new_mentor_id, reason} (admin only): move a student to another mentor (FR16).
// The old pairing is marked 'Ended' (not deleted), so the history is kept.
require "db.php";
require "auth.php";
require "audit.php";
require "notify.php";
$me = require_login(["admin"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);
$in = json_decode(file_get_contents("php://input"), true) ?? [];
$allocId   = (int)($in["allocation_id"] ?? 0);
$newMentor = (int)($in["new_mentor_id"] ?? 0);
$reason    = trim($in["reason"] ?? "");
if (mb_strlen($reason) < 5) json_out(["error" => "Give a short reason for the change."], 400);

$pdo->beginTransaction();
try {
  $a = $pdo->prepare("SELECT id, student_id, mentor_id FROM allocations WHERE id = ? AND status = 'Active' FOR UPDATE");
  $a->execute([$allocId]);
  $old = $a->fetch(PDO::FETCH_ASSOC);
  if (!$old) { $pdo->rollBack(); json_out(["error" => "Pairing not found."], 404); }
  if ((int)$old["mentor_id"] === $newMentor) { $pdo->rollBack(); json_out(["error" => "Choose a different mentor."], 400); }

  $t = $pdo->prepare("SELECT id, name FROM users WHERE id = ? AND role = 'teacher'");
  $t->execute([$newMentor]);
  $newM = $t->fetch(PDO::FETCH_ASSOC);
  if (!$newM) { $pdo->rollBack(); json_out(["error" => "Mentor not found."], 404); }

  // Upcoming sessions with the old mentor no longer make sense: cancel them and free those times.
  $ss = $pdo->prepare("SELECT id, slot_id FROM session_logs WHERE student_id = ? AND mentor_id = ? AND status = 'Confirmed' FOR UPDATE");
  $ss->execute([$old["student_id"], $old["mentor_id"]]);
  foreach ($ss->fetchAll(PDO::FETCH_ASSOC) as $s) {
    $pdo->prepare("UPDATE session_logs SET status = 'Cancelled' WHERE id = ?")->execute([$s["id"]]);
    $pdo->prepare("UPDATE time_slots SET is_booked = 0 WHERE id = ?")->execute([$s["slot_id"]]);
  }

  $pdo->prepare("UPDATE allocations SET status = 'Ended', ended_at = NOW() WHERE id = ?")->execute([$allocId]);
  $pdo->prepare("INSERT INTO allocations (student_id, mentor_id, allocated_by) VALUES (?, ?, ?)")
      ->execute([$old["student_id"], $newMentor, $me["id"]]);   // admin override: no capacity check
  audit_log($pdo, $me["id"], "Mentor reassigned",
            "student_id={$old['student_id']} from mentor {$old['mentor_id']} to mentor $newMentor. Reason: $reason");
  $nm = $pdo->prepare("SELECT name FROM users WHERE id = ?");
  $nm->execute([$old["student_id"]]); $studentName = $nm->fetchColumn();
  notify($pdo, $old["student_id"], "An administrator moved you to {$newM['name']}. Reason: $reason");
  notify($pdo, $newMentor, "$studentName is now your mentee.");
  notify($pdo, $old["mentor_id"], "$studentName has been reassigned to another mentor.");
  $pdo->commit();
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  json_out(["error" => "Something went wrong. Please try again."], 500);
}
json_out(["ok" => true]);