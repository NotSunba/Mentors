<?php
// Helpers for in-app notifications (FR7, FR9, FR11).
function notify(PDO $pdo, $userId, $message, $ref = null) {
  // INSERT IGNORE + the UNIQUE (user_id, ref) rule means a reminder with the same ref is only ever created once.
  $pdo->prepare("INSERT IGNORE INTO notifications (user_id, message, ref) VALUES (?, ?, ?)")->execute([$userId, $message, $ref]);
}
function when_text($s) { return date("D j M, g:i a", strtotime($s)); }

// Creates a reminder for both people for every confirmed session starting within the next 24 hours.
function send_due_reminders(PDO $pdo) {
  $rows = $pdo->query("SELECT sl.id, sl.student_id, sl.mentor_id, s.starts_at, st.name AS student_name, m.name AS mentor_name
                       FROM session_logs sl
                       JOIN time_slots s ON s.id = sl.slot_id
                       JOIN users st ON st.id = sl.student_id
                       JOIN users m ON m.id = sl.mentor_id
                       WHERE sl.status = 'Confirmed' AND s.starts_at > NOW() AND s.starts_at <= DATE_ADD(NOW(), INTERVAL 24 HOUR)")
               ->fetchAll(PDO::FETCH_ASSOC);
  foreach ($rows as $r) {
    $w = when_text($r["starts_at"]);
    $ref = "reminder:{$r['id']}:{$r['starts_at']}";
    notify($pdo, $r["student_id"], "Reminder: your session with {$r['mentor_name']} is on $w.", $ref);
    notify($pdo, $r["mentor_id"], "Reminder: your session with {$r['student_name']} is on $w.", $ref);
  }
}