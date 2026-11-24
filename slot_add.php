<?php
// POST {starts_at: "2026-12-01T14:00"}: a teacher publishes an available time (FR8).
require "db.php";
require "auth.php";
require "audit.php";
$me = require_login(["teacher"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);
$in = json_decode(file_get_contents("php://input"), true) ?? [];
$raw = trim($in["starts_at"] ?? "");

$d = DateTime::createFromFormat("Y-m-d\TH:i", $raw);
if (!$d || $d->format("Y-m-d\TH:i") !== $raw) json_out(["error" => "Choose a valid date and time."], 400);
$when = $d->format("Y-m-d H:i:00");

$f = $pdo->prepare("SELECT ? > NOW()");
$f->execute([$when]);
if (!$f->fetchColumn()) json_out(["error" => "Pick a time in the future."], 400);

try {
  $pdo->prepare("INSERT INTO time_slots (mentor_id, starts_at) VALUES (?, ?)")->execute([$me["id"], $when]);
  $newId = (int)$pdo->lastInsertId();
} catch (PDOException $e) {
  if ($e->getCode() === "23000") json_out(["error" => "You already published that time."], 409);
  throw $e;
}
audit_log($pdo, $me["id"], "Slot published", $when);
json_out(["id" => $newId, "starts_at" => $when], 201);