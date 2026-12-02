<?php
// GET: your notifications (also creates any reminders that are due). POST: mark all as read.
require "db.php";
require "auth.php";
require "notify.php";
$me = require_login();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$me["id"]]);
  json_out(["ok" => true]);
}

send_due_reminders($pdo);
$q = $pdo->prepare("SELECT id, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 50");
$q->execute([$me["id"]]);
$items = $q->fetchAll(PDO::FETCH_ASSOC);
$unread = 0;
foreach ($items as &$i) { $i["is_read"] = (int)$i["is_read"]; if (!$i["is_read"]) $unread++; }
json_out(["unread" => $unread, "items" => $items]);