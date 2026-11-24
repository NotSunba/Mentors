<?php
// GET: a student sees their own applications; a teacher sees the applications sent to them (FR5).
require "db.php";
require "auth.php";
$me = require_login(["student", "teacher"]);

if ($me["role"] === "student") {
  $stmt = $pdo->prepare("SELECT ap.id, ap.status, ap.statement, ap.created_at, u.name AS mentor_name
                         FROM applications ap JOIN users u ON u.id = ap.mentor_id
                         WHERE ap.student_id = ?
                         ORDER BY ap.created_at DESC");
} else {
  $stmt = $pdo->prepare("SELECT ap.id, ap.status, ap.statement, ap.created_at, u.name AS student_name
                         FROM applications ap JOIN users u ON u.id = ap.student_id
                         WHERE ap.mentor_id = ?
                         ORDER BY FIELD(ap.status, 'Pending', 'Waitlisted', 'Accepted', 'Declined'), ap.created_at");
}
$stmt->execute([$me["id"]]);
json_out($stmt->fetchAll(PDO::FETCH_ASSOC));