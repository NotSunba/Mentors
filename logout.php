<?php
require "db.php";
require "auth.php";
if (!empty($_SESSION["user"])) {
  $pdo->prepare("INSERT INTO audit_log (user_id, action) VALUES (?, 'Signed out')")->execute([$_SESSION["user"]["id"]]);
}
session_destroy();
json_out(["ok" => true]);