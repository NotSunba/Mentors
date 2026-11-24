<?php
// POST {slot_id}: a teacher removes one of their own FREE slots.
require "db.php";
require "auth.php";
require "audit.php";
$me = require_login(["teacher"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);
$in = json_decode(file_get_contents("php://input"), true) ?? [];
$slotId = (int)($in["slot_id"] ?? 0);

try {
  $del = $pdo->prepare("DELETE FROM time_slots WHERE id = ? AND mentor_id = ? AND is_booked = 0");
  $del->execute([$slotId, $me["id"]]);
} catch (PDOException $e) {
  // A slot that once had a (now cancelled) booking is kept so the history stays complete.
  json_out(["error" => "This slot has booking history and can’t be removed."], 409);
}
if ($del->rowCount() === 0) json_out(["error" => "Slot not found, or it is already booked."], 404);
audit_log($pdo, $me["id"], "Slot removed", "slot_id=$slotId");
json_out(["ok" => true]);