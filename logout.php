<?php
require_once __DIR__ . '/init.php';
start_secure_session();

require_csrf();

$_SESSION = [];
session_destroy();
redirect('login.php');
