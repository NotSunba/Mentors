<?php
// GET (admin only): every user account.
require "db.php";
require "auth.php";
require_login(["admin"]);

json_out($pdo->query("SELECT id, name, email, role, created_at FROM users
                      ORDER BY FIELD(role, 'admin', 'teacher', 'student'), name")->fetchAll(PDO::FETCH_ASSOC));