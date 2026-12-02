<?php
// POST {slot_id}: a student books a mentor's free slot (FR9, FR10, BR2).
require "db.php";
require "auth.php";
require "audit.php";
require "notify.php";
$me = require_login(["student"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);
$in = json_decode(file_get_contents("php://input"), true) ?? [];
$slotId = (int)($in["slot_id"] ?? 0);

$pdo->beginTransaction();
try {
  // Lock this slot's row so two students clicking at the same moment are handled one after the other.
  $s = $pdo->prepare("SELECT id, mentor_id, is_booked FROM time_slots WHERE id = ? AND starts_at > NOW() FOR UPDATE");
  $s->execute([$slotId]);
  $slot = $s->fetch(PDO::FETCH_ASSOC);
  if (!$slot) { $pdo->rollBack(); json_out(["error" => "That time isn’t available."], 404); }
  if ((int)$slot["is_booked"] === 1) { $pdo->rollBack(); json_out(["error" => "That time was just taken. Please pick another slot."], 409); }

  // Students can only book mentors who accepted them.
  $al = $pdo->prepare("SELECT id FROM allocations WHERE student_id = ? AND mentor_id = ? AND status = 'Active'");
  $al->execute([$me["id"], $slot["mentor_id"]]);
  $allocationId = $al->fetchColumn();
  if (!$allocationId) { $pdo->rollBack(); json_out(["error" => "You can only book a mentor who has accepted you."], 403); }

  $pdo->prepare("INSERT INTO session_logs (slot_id, allocation_id, student_id, mentor_id) VALUES (?, ?, ?, ?)")
      ->execute([$slotId, $allocationId, $me["id"], $slot["mentor_id"]]);
  $sessionId = (int)$pdo->lastInsertId();
  $pdo->prepare("UPDATE time_slots SET is_booked = 1 WHERE id = ?")->execute([$slotId]);
  audit_log($pdo, $me["id"], "Session booked", "slot_id=$slotId");
  $info = $pdo->prepare("SELECT u.name, s.starts_at FROM time_slots s JOIN users u ON u.id = s.mentor_id WHERE s.id = ?");
  $info->execute([$slotId]);
  $i = $info->fetch(PDO::FETCH_ASSOC);
  $w = when_text($i["starts_at"]);
  notify($pdo, $me["id"], "Session confirmed with {$i['name']} on $w.");
  notify($pdo, $slot["mentor_id"], "{$me['name']} booked a session with you on $w.");
  $pdo->commit();
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  // The database's own double-booking lock caught it.
  if ($e->getCode() === "23000") json_out(["error" => "That time was just taken. Please pick another slot."], 409);
  json_out(["error" => "Something went wrong. Please try again."], 500);
}
json_out(["session_id" => $sessionId, "status" => "Confirmed"], 201);