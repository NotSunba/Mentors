<?php
// Shared helpers used by every API file: starts the session and checks who is logged in.
session_start();
header("Content-Type: application/json");

// Sends a JSON reply and stops.
function json_out($data, $code = 200) {
  http_response_code($code);
  echo json_encode($data);
  exit;
}

// Stops the request unless someone is signed in (and, optionally, has one of the allowed roles).
// This is how role-based access (FR2) is enforced on the server.
function require_login(array $roles = []) {
  if (empty($_SESSION["user"])) json_out(["error" => "Please sign in."], 401);
  if ($roles && !in_array($_SESSION["user"]["role"], $roles, true)) {
    json_out(["error" => "You don’t have access to this."], 403);
  }
  return $_SESSION["user"];
}