<?php
// Tells the front end who is signed in (or replies 401 if nobody is).
require "auth.php";
json_out(require_login());