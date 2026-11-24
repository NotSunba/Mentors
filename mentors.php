<?php
// GET: list of mentors with how many places are left, plus this student's own application status (FR4).
require "db.php";
require "auth.php";
$me = require_login(["student", "admin"]);

$sql = "SELECT u.id, u.name, u.subjects, u.bio, u.mentee_capacity AS capacity,
          (SELECT COUNT(*) FROM allocations a WHERE a.mentor_id = u.id AND a.status = 'Active') AS accepted,
          (SELECT ap.status FROM applications ap WHERE ap.mentor_id = u.id AND ap.student_id = ?) AS my_application
        FROM users u
        WHERE u.role = 'teacher'
        ORDER BY u.name";
$stmt = $pdo->prepare($sql);
$stmt->execute([$me["id"]]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as &$r) {                       // turn the numbers from text into real numbers
  $r["id"] = (int)$r["id"];
  $r["capacity"] = (int)$r["capacity"];
  $r["accepted"] = (int)$r["accepted"];
}
json_out($rows);