<?php
// POST {application_id, decision}: a teacher accepts, declines or waitlists an application (FR5, FR6, FR7).
require "db.php";
require "auth.php";
require "audit.php";
require "notify.php";
$me = require_login(["teacher"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_out(["error" => "Use POST."], 405);
$in = json_decode(file_get_contents("php://input"), true) ?? [];
$appId = (int)($in["application_id"] ?? 0);
$decision = $in["decision"] ?? "";
if (!in_array($decision, ["Accepted", "Declined", "Waitlisted"], true)) json_out(["error" => "Invalid decision."], 400);

// A transaction means all the steps below succeed together or none of them happen.
$pdo->beginTransaction();
try {
  // FOR UPDATE locks the rows so two clicks at the same moment can't both squeeze past the capacity limit.
  $cap = $pdo->prepare("SELECT mentee_capacity FROM users WHERE id = ? FOR UPDATE");
  $cap->execute([$me["id"]]);
  $capacity = (int)$cap->fetchColumn();

  // The application must belong to THIS teacher, so one teacher can't decide another's applications.
  $a = $pdo->prepare("SELECT id, student_id, status FROM applications WHERE id = ? AND mentor_id = ? FOR UPDATE");
  $a->execute([$appId, $me["id"]]);
  $app = $a->fetch(PDO::FETCH_ASSOC);
  if (!$app) { $pdo->rollBack(); json_out(["error" => "Application not found."], 404); }
  if (!in_array($app["status"], ["Pending", "Waitlisted"], true)) {
    $pdo->rollBack(); json_out(["error" => "This application has already been decided."], 409);
  }

  if ($decision === "Accepted") {
    $n = $pdo->prepare("SELECT COUNT(*) FROM allocations WHERE mentor_id = ? AND status = 'Active'");
    $n->execute([$me["id"]]);
    if ((int)$n->fetchColumn() >= $capacity) {
      $pdo->rollBack();
      json_out(["error" => "You’re at your mentee limit for the term. Waitlist this student instead."], 409);
    }
    $pdo->prepare("INSERT INTO allocations (application_id, student_id, mentor_id, allocated_by) VALUES (?, ?, ?, ?)")
        ->execute([$appId, $app["student_id"], $me["id"], $me["id"]]);
  }

  $pdo->prepare("UPDATE applications SET status = ?, decided_at = NOW() WHERE id = ?")->execute([$decision, $appId]);
  audit_log($pdo, $me["id"], "Application $decision", "application_id=$appId");
  $sn = $pdo->prepare("SELECT name FROM users WHERE id = ?");
  $sn->execute([$app["student_id"]]);
  $studentName = $sn->fetchColumn();
  if ($decision === "Accepted") {   // FR7: tell BOTH people
    notify($pdo, $app["student_id"], "{$me['name']} accepted your application. You can now book sessions.");
    notify($pdo, $me["id"], "You accepted $studentName. They can now book sessions with you.");
  } else {
    notify($pdo, $app["student_id"], "Your application to {$me['name']} was " . strtolower($decision) . ".");
  }
  $pdo->commit();
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  json_out(["error" => "Something went wrong. Please try again."], 500);
}
json_out(["id" => $appId, "status" => $decision]);