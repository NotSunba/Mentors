<?php
// GET: a student sees their own sessions; a teacher sees theirs, including private notes (FR14, NFR9).
require "db.php";
require "auth.php";
$me = require_login(["student", "teacher"]);

if ($me["role"] === "student") {
  // Note: private_notes is NOT selected here, so a student can never receive it.
  $stmt = $pdo->prepare("SELECT sl.id, sl.status, sl.attendance, sl.outcome, s.starts_at, u.name AS mentor_name
                         FROM session_logs sl
                         JOIN time_slots s ON s.id = sl.slot_id
                         JOIN users u ON u.id = sl.mentor_id
                         WHERE sl.student_id = ?
                         ORDER BY s.starts_at DESC");
} else {
  $stmt = $pdo->prepare("SELECT sl.id, sl.status, sl.attendance, sl.outcome, sl.private_notes, s.starts_at, u.name AS student_name
                         FROM session_logs sl
                         JOIN time_slots s ON s.id = sl.slot_id
                         JOIN users u ON u.id = sl.student_id
                         WHERE sl.mentor_id = ?
                         ORDER BY s.starts_at DESC");
}
$stmt->execute([$me["id"]]);
json_out($stmt->fetchAll(PDO::FETCH_ASSOC));