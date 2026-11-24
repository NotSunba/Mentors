<?php
// GET: a teacher sees their own slots; a student sees free future slots of mentors who accepted them (FR8, FR9).
require "db.php";
require "auth.php";
$me = require_login(["student", "teacher"]);

if ($me["role"] === "teacher") {
  $stmt = $pdo->prepare("SELECT s.id, s.starts_at, s.is_booked, st.name AS booked_by
                         FROM time_slots s
                         LEFT JOIN session_logs sl ON sl.slot_id = s.id AND sl.status <> 'Cancelled'
                         LEFT JOIN users st ON st.id = sl.student_id
                         WHERE s.mentor_id = ?
                         ORDER BY s.starts_at");
} else {
  $stmt = $pdo->prepare("SELECT s.id, s.mentor_id, u.name AS mentor_name, s.starts_at
                         FROM time_slots s
                         JOIN users u ON u.id = s.mentor_id
                         JOIN allocations al ON al.mentor_id = s.mentor_id AND al.student_id = ? AND al.status = 'Active'
                         WHERE s.is_booked = 0 AND s.starts_at > NOW()
                         ORDER BY s.starts_at");
}
$stmt->execute([$me["id"]]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as &$r) { if (isset($r["is_booked"])) $r["is_booked"] = (int)$r["is_booked"]; }
json_out($rows);