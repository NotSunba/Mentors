<?php
// POST {session_id}: the student or the mentor of a session cancels it. The time becomes free again (FR9).
require "db.php";
require "auth.php";
require "audit.php";
require "notify.php";
$me = require_login(["student", "teacher"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);
$in = json_decode(file_get_contents("php://input"), true) ?? [];
$sessionId = (int)($in["session_id"] ?? 0);

$pdo->beginTransaction();
try {
  // Only people who belong to this session can cancel it.
  $q = $pdo->prepare("SELECT sl.id, sl.slot_id, sl.student_id, sl.mentor_id, s.starts_at
                      FROM session_logs sl JOIN time_slots s ON s.id = sl.slot_id
                      WHERE sl.id = ? AND sl.status = 'Confirmed' AND (sl.student_id = ? OR sl.mentor_id = ?) FOR UPDATE");
  $q->execute([$sessionId, $me["id"], $me["id"]]);
  $sess = $q->fetch(PDO::FETCH_ASSOC);
  if (!$sess) { $pdo->rollBack(); json_out(["error" => "Session not found, or it can’t be cancelled."], 404); }

  $pdo->prepare("UPDATE session_logs SET status = 'Cancelled' WHERE id = ?")->execute([$sessionId]);
  $pdo->prepare("UPDATE time_slots SET is_booked = 0 WHERE id = ?")->execute([$sess["slot_id"]]);
  audit_log($pdo, $me["id"], "Session cancelled", "session_id=$sessionId");
  $otherId = (int)$sess["student_id"] === (int)$me["id"] ? $sess["mentor_id"] : $sess["student_id"];
  notify($pdo, $otherId, "{$me['name']} cancelled the session on " . when_text($sess["starts_at"]) . ".");
  $pdo->commit();
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  json_out(["error" => "Something went wrong. Please try again."], 500);
}
json_out(["ok" => true]);