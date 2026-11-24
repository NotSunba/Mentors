<?php
// GET (admin only): all current mentor-student pairings. Used to pick one to reassign.
require "db.php";
require "auth.php";
require_login(["admin"]);

$rows = $pdo->query("SELECT al.id, st.name AS student_name, m.id AS mentor_id, m.name AS mentor_name, al.started_at
                     FROM allocations al
                     JOIN users st ON st.id = al.student_id
                     JOIN users m ON m.id = al.mentor_id
                     WHERE al.status = 'Active'
                     ORDER BY st.name")->fetchAll(PDO::FETCH_ASSOC);
json_out($rows);