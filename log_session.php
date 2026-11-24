<?php
// POST {session_id, attendance, outcome, private_notes}: a mentor records what happened in a session (FR12, FR13).
require "db.php";
require "auth.php";
require "audit.php";
$me = require_login(["teacher"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);
$in = json_decode(file_get_contents("php://input"), true) ?? [];
$sessionId  = (int)($in["session_id"] ?? 0);
$attendance = $in["attendance"] ?? "";
$outcome    = trim($in["outcome"] ?? "");
$notes      = trim($in["private_notes"] ?? "");

if (!in_array($attendance, ["Present", "Late", "Absent"], true)) json_out(["error" => "Choose an attendance status."], 400);
if ($outcome === "") json_out(["error" => "Add the session outcome."], 400);

// mentor_id = ? means a teacher can only log their OWN sessions; status = 'Confirmed' stops logging twice.
$u = $pdo->prepare("UPDATE session_logs SET status = 'Completed', attendance = ?, outcome = ?, private_notes = ?
                    WHERE id = ? AND mentor_id = ? AND status = 'Confirmed'");
$u->execute([$attendance, $outcome, $notes === "" ? null : $notes, $sessionId, $me["id"]]);
if ($u->rowCount() === 0) json_out(["error" => "Session not found, or it is already logged."], 404);

audit_log($pdo, $me["id"], "Session logged", "session_id=$sessionId");
json_out(["id" => $sessionId, "status" => "Completed"]);