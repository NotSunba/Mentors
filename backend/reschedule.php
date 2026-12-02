<?php
// POST {session_id, new_slot_id}: the student or the mentor moves a confirmed session to another free slot of the same mentor (FR9).
require "db.php";
require "auth.php";
require "audit.php";
require "notify.php";
$me = require_login(["student", "teacher"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);
$in = json_decode(file_get_contents("php://input"), true) ?? [];
$sessionId = (int)($in["session_id"] ?? 0);
$newSlotId = (int)($in["new_slot_id"] ?? 0);

$pdo->beginTransaction();
try {
  $q = $pdo->prepare("SELECT sl.id, sl.slot_id, sl.student_id, sl.mentor_id, st.name AS student_name, m.name AS mentor_name
                      FROM session_logs sl
                      JOIN users st ON st.id = sl.student_id
                      JOIN users m ON m.id = sl.mentor_id
                      WHERE sl.id = ? AND sl.status = 'Confirmed' AND (sl.student_id = ? OR sl.mentor_id = ?) FOR UPDATE");
  $q->execute([$sessionId, $me["id"], $me["id"]]);
  $sess = $q->fetch(PDO::FETCH_ASSOC);
  if (!$sess) { $pdo->rollBack(); json_out(["error" => "Session not found, or it can’t be moved."], 404); }

  $n = $pdo->prepare("SELECT id, starts_at, is_booked FROM time_slots WHERE id = ? AND mentor_id = ? AND starts_at > NOW() FOR UPDATE");
  $n->execute([$newSlotId, $sess["mentor_id"]]);
  $slot = $n->fetch(PDO::FETCH_ASSOC);
  if (!$slot) { $pdo->rollBack(); json_out(["error" => "That time isn’t available."], 404); }
  if ((int)$slot["is_booked"] === 1) { $pdo->rollBack(); json_out(["error" => "That time was just taken. Please pick another slot."], 409); }

  $pdo->prepare("UPDATE time_slots SET is_booked = 0 WHERE id = ?")->execute([$sess["slot_id"]]);
  $pdo->prepare("UPDATE time_slots SET is_booked = 1 WHERE id = ?")->execute([$newSlotId]);
  $pdo->prepare("UPDATE session_logs SET slot_id = ? WHERE id = ?")->execute([$newSlotId, $sessionId]);

  $w = when_text($slot["starts_at"]);
  audit_log($pdo, $me["id"], "Session rescheduled", "session_id=$sessionId new_time=$w");
  $iAmStudent = (int)$sess["student_id"] === (int)$me["id"];
  $otherId = $iAmStudent ? $sess["mentor_id"] : $sess["student_id"];
  notify($pdo, $otherId, "{$me['name']} moved your session to $w.");
  notify($pdo, $me["id"], "Your session with " . ($iAmStudent ? $sess["mentor_name"] : $sess["student_name"]) . " is now on $w.");
  $pdo->commit();
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  if ($e->getCode() === "23000") json_out(["error" => "That time was just taken. Please pick another slot."], 409);
  json_out(["error" => "Something went wrong. Please try again."], 500);
}
json_out(["ok" => true]);