<?php
// GET (admin only): the latest 200 audit log entries, newest first (FR17). Read-only by design.
require "db.php";
require "auth.php";
require_login(["admin"]);

$rows = $pdo->query("SELECT a.id, a.action, a.details, a.created_at, u.name AS user_name
                     FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
                     ORDER BY a.id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
json_out($rows);