<?php
// Run ONCE in the browser to create demo users. All demo passwords are: password123
require "db.php";
header("Content-Type: text/plain");

if ($pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() > 0) exit("Users already exist. Nothing to do.");

$hash = password_hash("password123", PASSWORD_DEFAULT);   // scrambles the password before storing
$people = [
  // name, email, role, subjects, bio, mentee_capacity
  ["Mrs. Mwangi",   "admin@strathmore.edu",   "admin",   null, null, 0],
  ["Mr. Otieno",    "otieno@strathmore.edu",  "teacher", "Mathematics, Physics", "Runs the robotics club. Happy to help with exam prep and STEM pathways.", 3],
  ["Mrs. Wambui",   "wambui@strathmore.edu",  "teacher", "Biology, Chemistry", "Former lab researcher. Guides students toward medicine and agriculture careers.", 3],
  ["Wanjiru Kamau", "wanjiru@strathmore.edu", "student", null, null, 0],
  ["Brian Mutua",   "brian@strathmore.edu",   "student", null, null, 0],
  ["Faith Njeri",   "faith@strathmore.edu",   "student", null, null, 0],
];
$ins = $pdo->prepare("INSERT INTO users (name, email, role, subjects, bio, mentee_capacity, password_hash) VALUES (?,?,?,?,?,?,?)");
foreach ($people as $p) { $ins->execute([...$p, $hash]); echo "Created {$p[2]}: {$p[1]}\n"; }
echo "\nDone. Password for everyone: password123\nNow delete seed.php.";