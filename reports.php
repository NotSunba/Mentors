<?php
// GET (admin only): programme statistics (FR15). Add ?format=csv to download the session data as a spreadsheet.
require "db.php";
require "auth.php";
require_login(["admin"]);

if (($_GET["format"] ?? "") === "csv") {
  header("Content-Type: text/csv; charset=utf-8");
  header("Content-Disposition: attachment; filename=sessions_report.csv");
  $out = fopen("php://output", "w");
  fputcsv($out, ["Student", "Mentor", "Date and time", "Status", "Attendance"]);
  $rows = $pdo->query("SELECT st.name, m.name, s.starts_at, sl.status, sl.attendance
                       FROM session_logs sl
                       JOIN users st ON st.id = sl.student_id
                       JOIN users m ON m.id = sl.mentor_id
                       JOIN time_slots s ON s.id = sl.slot_id
                       ORDER BY s.starts_at");
  foreach ($rows as $r) fputcsv($out, array_values($r));
  fclose($out);
  exit;
}

$one = fn($sql) => (int)$pdo->query($sql)->fetchColumn();
$completed = $one("SELECT COUNT(*) FROM session_logs WHERE status = 'Completed'");
$attended  = $one("SELECT COUNT(*) FROM session_logs WHERE status = 'Completed' AND attendance IN ('Present','Late')");

$mentors = $pdo->query("SELECT u.id, u.name, u.mentee_capacity AS capacity,
    (SELECT COUNT(*) FROM allocations a WHERE a.mentor_id = u.id AND a.status = 'Active') AS mentees,
    (SELECT COUNT(*) FROM session_logs s WHERE s.mentor_id = u.id AND s.status = 'Completed') AS sessions_completed
  FROM users u WHERE u.role = 'teacher' ORDER BY u.name")->fetchAll(PDO::FETCH_ASSOC);

json_out([
  "active_mentorships"   => $one("SELECT COUNT(*) FROM allocations WHERE status = 'Active'"),
  "pending_applications" => $one("SELECT COUNT(*) FROM applications WHERE status = 'Pending'"),
  "sessions_upcoming"    => $one("SELECT COUNT(*) FROM session_logs WHERE status = 'Confirmed'"),
  "sessions_completed"   => $completed,
  "sessions_cancelled"   => $one("SELECT COUNT(*) FROM session_logs WHERE status = 'Cancelled'"),
  "attendance_rate_pct"  => $completed ? round($attended / $completed * 100) : 0,
  "mentors"              => $mentors,
]);