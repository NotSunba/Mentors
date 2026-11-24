<?php
// Writes one row to the audit log (FR17). Call it after every important action.
function audit_log(PDO $pdo, $userId, $action, $details = null) {
  $pdo->prepare("INSERT INTO audit_log (user_id, action, details) VALUES (?, ?, ?)")
      ->execute([$userId, $action, $details]);
}