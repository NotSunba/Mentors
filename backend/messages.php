<?php
// Students and mentors contact the administrator, and the administrator replies.
// GET: admin sees all messages; everyone else sees their own.
// POST {subject, body}: student or mentor sends a message.  POST {id, reply} (admin): answers one.
require "db.php";
require "auth.php";
require "audit.php";
require "notify.php";
$me = require_login();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $in = json_decode(file_get_contents("php://input"), true) ?? [];

  if ($me["role"] === "admin") {
    $id = (int)($in["id"] ?? 0);
    $reply = trim($in["reply"] ?? "");
    if (mb_strlen($reply) < 2) json_out(["error" => "Write a reply first."], 400);
    $q = $pdo->prepare("SELECT user_id, subject FROM messages WHERE id = ?");
    $q->execute([$id]);
    $m = $q->fetch(PDO::FETCH_ASSOC);
    if (!$m) json_out(["error" => "Message not found."], 404);
    $pdo->prepare("UPDATE messages SET reply = ?, status = 'Resolved', replied_at = NOW() WHERE id = ?")->execute([$reply, $id]);
    notify($pdo, $m["user_id"], mb_substr("The administrator replied to your message: " . $m["subject"], 0, 250));
    audit_log($pdo, $me["id"], "Message answered", "message_id=$id");
    json_out(["ok" => true]);
  }

  $subject = mb_substr(trim($in["subject"] ?? ""), 0, 150);
  $body = trim($in["body"] ?? "");
  if ($subject === "" || mb_strlen($body) < 5) json_out(["error" => "Add a subject and a message."], 400);
  $pdo->prepare("INSERT INTO messages (user_id, subject, body) VALUES (?, ?, ?)")->execute([$me["id"], $subject, $body]);
  foreach ($pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN) as $adminId) {
    notify($pdo, $adminId, mb_substr("New message from {$me['name']}: $subject", 0, 250));
  }
  audit_log($pdo, $me["id"], "Message sent to admin", $subject);
  json_out(["ok" => true], 201);
}

if ($me["role"] === "admin") {
  $rows = $pdo->query("SELECT m.id, m.subject, m.body, m.status, m.reply, m.created_at, u.name AS user_name, u.role AS user_role
                       FROM messages m JOIN users u ON u.id = m.user_id
                       ORDER BY FIELD(m.status, 'Open', 'Resolved'), m.id DESC")->fetchAll(PDO::FETCH_ASSOC);
} else {
  $q = $pdo->prepare("SELECT id, subject, body, status, reply, created_at FROM messages WHERE user_id = ? ORDER BY id DESC");
  $q->execute([$me["id"]]);
  $rows = $q->fetchAll(PDO::FETCH_ASSOC);
}
json_out($rows);